<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * Copyright (c) 2021-2026 Frank Hoppe
 *
 * @license LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes;

use Contao\BackendUser;
use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Database;
use Contao\DataContainer;
use Contao\Email;
use Contao\Environment;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Contao\Validator;

/**
 * Anträge auf Mitgliedschaft: Status, Protokoll, Morgen-E-Mail und Hinweis im Backend.
 *
 * Etappe 1 des Mitgliederablaufs: Ein Antrag soll nicht mehr liegen bleiben,
 * weil niemand nachschaut. Jeder Antrag bekommt deshalb einen Status. Solange
 * er „eingegangen“ ist, gilt er als offen. Offene Anträge erscheinen
 *
 * - jeden Morgen in einer E-Mail an Präsident und Turnierdirektor, aber nur,
 *   wenn überhaupt etwas offen ist (@see \Schachbulle\ContaoFernschachBundle\Cron\Morgenmail),
 * - nach dem Anmelden auf der Startseite des Backends als Systemnachricht.
 *
 * Aus Datenschutzgründen stehen in beiden nur Name, Anlass und Link, keine
 * Bank- oder Geburtsdaten.
 *
 * Jeder Statuswechsel und jede E-Mail zum Antrag wird mit Datum im Feld
 * antragProtokoll festgehalten. Das Feld wird im Backend nur angezeigt, nicht
 * als Eingabefeld: Ein Eingabefeld schickte Contao beim Speichern mit dem
 * alten Inhalt zurück und überschriebe so die Zeile, die der save_callback
 * des Status gerade angehängt hat.
 *
 * Seit Etappe 3 gibt es die Stufe „Vorstand hat zugestimmt“ (@see Aufnahme):
 * Die Mitgliedsnummer ist vergeben, es fehlt das SEPA-Mandat. Auch sie gilt
 * als offen. Deshalb steht der Status als Text in der Datenbank und nicht als
 * Häkchen.
 *
 * @phpstan-type Antrag array{id: int, name: string, datum: int, tage: int, neu: bool, lange: bool, aufgabe: string}
 */
class Antraege
{
	/**
	 * Wert des Parameters `key`, unter dem die Morgen-E-Mail von Hand ausgelöst wird.
	 */
	public const AKTION = 'morgenmail';

	/**
	 * Der Antrag ist eingegangen und noch nicht entschieden, gilt also als offen.
	 */
	public const EINGEGANGEN = 'eingegangen';

	/**
	 * Zwei Vorstandsmitglieder haben zugestimmt, die Mitgliedsnummer ist vergeben; es fehlt das SEPA-Mandat. Gilt als offen.
	 */
	public const ZUGESTIMMT = 'zugestimmt';

	/**
	 * Der Antragsteller ist aufgenommen; der Vorgang ist abgeschlossen.
	 */
	public const AUFGENOMMEN = 'aufgenommen';

	/**
	 * Der Vorstand hat abgelehnt; Contao verschickt dann nichts, der Präsident schreibt persönlich.
	 */
	public const ABGELEHNT = 'abgelehnt';

	/**
	 * Antrag eines Rückkehrers, der in dessen früheren Datensatz übernommen wurde; dieser Datensatz ist archiviert.
	 */
	public const UEBERNOMMEN = 'uebernommen';

	/**
	 * Die Stufen, in denen ein Antrag als offen gilt.
	 */
	public const OFFEN = array(self::EINGEGANGEN, self::ZUGESTIMMT);

	/**
	 * Alle Stufen mit ihren Bezeichnungen, in der Reihenfolge der Auswahlliste.
	 *
	 * Die Liste dient zugleich als `reference` der Auswahl im Backend, damit
	 * Bezeichnung und Protokoll nicht auseinanderlaufen.
	 */
	public const STATUS = array
	(
		self::EINGEGANGEN => 'Antrag eingegangen',
		self::ZUGESTIMMT  => 'Vorstand hat zugestimmt (Mandat fehlt)',
		self::AUFGENOMMEN => 'Aufgenommen',
		self::ABGELEHNT   => 'Abgelehnt',
		self::UEBERNOMMEN => 'In früheren Datensatz übernommen',
	);

	/**
	 * So lange nach dem Eingang gilt ein Antrag in der Morgen-E-Mail als „neu“ (24 Stunden).
	 */
	public const NEU_SEKUNDEN = 86400;

	/**
	 * Ab so vielen Tagen wird ein offener Antrag hervorgehoben.
	 */
	public const LANGE_TAGE = 3;

	/**
	 * Liest alle offenen Anträge aus der Datenbank.
	 *
	 * Offen ist ein Antrag mit dem Status „eingegangen“ oder „Vorstand hat
	 * zugestimmt“, unabhängig davon, ob der Datensatz veröffentlicht ist.
	 * Sortiert wird nach Eingang, der älteste zuerst.
	 *
	 * @return list<Antrag> Liste wie bei einordnen(); leer, wenn nichts offen ist
	 */
	public static function offene(): array
	{
		$objZeilen = Database::getInstance()->prepare('SELECT id, nachname, vorname, antragDatum, antragStatus, antragZustimmungen FROM tl_fernschach_spieler WHERE antragStatus IN (?, ?) ORDER BY antragDatum, nachname, vorname')
		                                    ->execute(...self::OFFEN);

		return self::einordnen($objZeilen->fetchAllAssoc(), time());
	}

	/**
	 * Bewertet offene Anträge nach ihrem Alter.
	 *
	 * Ohne Datenbank, damit sich die Regeln prüfen lassen. Ein Antrag ohne
	 * Eingangsdatum gilt weder als neu noch als lange offen: Sein Alter ist
	 * schlicht unbekannt. Er erscheint trotzdem in der Liste.
	 *
	 * @param array<int, array<string, mixed>> $arrZeilen Zeilen mit den Schlüsseln id, nachname, vorname,
	 *                         antragDatum (Zeitstempel, 0 wenn unbekannt) und
	 *                         wahlweise antragStatus und antragZustimmungen
	 * @param int   $intJetzt  Zeitstempel, auf den sich das Alter bezieht
	 *
	 * @return list<Antrag> Je Antrag: id (int), name („Nachname, Vorname“), datum
	 *               (Zeitstempel), tage (volle Tage seit Eingang), neu (bool,
	 *               jünger als 24 Stunden), lange (bool, länger als
	 *               LANGE_TAGE Tage offen) und aufgabe (was als Nächstes zu
	 *               tun ist, etwa „Zustimmung fehlt (1 von 2)“)
	 */
	public static function einordnen(array $arrZeilen, int $intJetzt): array
	{
		$arrOffen = array();

		foreach ($arrZeilen as $arrZeile)
		{
			$intDatum = (int) ($arrZeile['antragDatum'] ?? 0);
			$intAlter = $intDatum > 0 ? max(0, $intJetzt - $intDatum) : 0;

			$arrOffen[] = array
			(
				'id'    => (int) $arrZeile['id'],
				'name'  => trim(trim((string) ($arrZeile['nachname'] ?? '')).', '.trim((string) ($arrZeile['vorname'] ?? '')), ', '),
				'datum' => $intDatum,
				'tage'  => intdiv($intAlter, 86400),
				'neu'   => $intDatum > 0 && $intAlter < self::NEU_SEKUNDEN,
				'lange' => $intDatum > 0 && $intAlter > self::LANGE_TAGE * 86400,
				'aufgabe' => self::ZUGESTIMMT === ($arrZeile['antragStatus'] ?? '')
					? 'SEPA-Mandat fehlt'
					: 'Zustimmung fehlt ('.\count(Aufnahme::zustimmungen($arrZeile['antragZustimmungen'] ?? null)).' von '.Aufnahme::ZUSTIMMUNGEN.')',
			);
		}

		return $arrOffen;
	}

	/**
	 * Fasst die offenen Anträge in einem Satz zusammen.
	 *
	 * Beispiele: „1 offener Antrag auf Mitgliedschaft (neu)“ oder „3 offene
	 * Anträge auf Mitgliedschaft, davon 1 neu und 2 länger als 3 Tage offen“.
	 * Der Satz steht im Betreff der Morgen-E-Mail und im Hinweis im Backend.
	 *
	 * @param list<Antrag> $arrOffen Liste aus einordnen()
	 *
	 * @return string Der Satz; leer, wenn die Liste leer ist
	 */
	public static function zusammenfassung(array $arrOffen): string
	{
		$intAnzahl = \count($arrOffen);

		if (0 === $intAnzahl)
		{
			return '';
		}

		$intNeu = \count(array_filter(array_column($arrOffen, 'neu')));
		$intLange = \count(array_filter(array_column($arrOffen, 'lange')));

		$arrDavon = array();

		if ($intNeu > 0)
		{
			$arrDavon[] = (1 === $intAnzahl ? '' : $intNeu.' ').'neu';
		}

		if ($intLange > 0)
		{
			$arrDavon[] = (1 === $intAnzahl ? '' : $intLange.' ').'länger als '.self::LANGE_TAGE.' Tage offen';
		}

		if (1 === $intAnzahl)
		{
			return '1 offener Antrag auf Mitgliedschaft'.($arrDavon ? ' ('.implode(', ', $arrDavon).')' : '');
		}

		return $intAnzahl.' offene Anträge auf Mitgliedschaft'.($arrDavon ? ', davon '.implode(' und ', $arrDavon) : '');
	}

	/**
	 * Baut Betreff und Text der Morgen-E-Mail.
	 *
	 * Ohne Datenbank und ohne Versand, damit sich der Inhalt prüfen lässt. Je
	 * Antrag stehen nur Name, Eingangsdatum, Alter und der Link ins Backend
	 * darin. Lange offene Anträge sind rot hervorgehoben.
	 *
	 * @param list<Antrag> $arrOffen Liste aus einordnen(); darf nicht leer sein
	 * @param callable $fnAdresse  Liefert zu einer Datensatz-ID die vollständige
	 *                             Adresse des Bearbeitungsformulars im Backend
	 *
	 * @return array{betreff: string, html: string, text: string} Betreff, HTML- und Textfassung
	 */
	public static function morgenmail(array $arrOffen, callable $fnAdresse): array
	{
		$strHtml = '<html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">';
		$strHtml .= '<p>Guten Morgen,</p>';
		$strHtml .= '<p>in der Fernschach-Verwaltung ist Folgendes offen:</p>';
		$strHtml .= '<p><b>Anträge auf Mitgliedschaft</b></p><ul>';

		$strText = "Guten Morgen,\n\nin der Fernschach-Verwaltung ist Folgendes offen:\n\nAnträge auf Mitgliedschaft\n";

		foreach ($arrOffen as $arrAntrag)
		{
			$strAdresse = (string) $fnAdresse($arrAntrag['id']);
			$strAngabe = ($arrAntrag['datum'] > 0 ? 'eingegangen am '.date('d.m.Y', $arrAntrag['datum']) : 'Eingangsdatum unbekannt').', '.$arrAntrag['aufgabe'];

			if ($arrAntrag['neu'])
			{
				$strAngabe .= ', neu';
			}

			if ($arrAntrag['lange'])
			{
				$strAngabe .= ', seit '.$arrAntrag['tage'].' Tagen offen';
			}

			$strHtml .= '<li'.($arrAntrag['lange'] ? ' style="color:#b00000"' : '').'><b>'.StringUtil::specialchars($arrAntrag['name']).'</b>, '
				.($arrAntrag['lange'] ? '<b>'.$strAngabe.'</b>' : $strAngabe)
				.' – <a href="'.StringUtil::specialchars($strAdresse).'">in Contao öffnen</a></li>';

			$strText .= '- '.$arrAntrag['name'].', '.$strAngabe."\n  ".$strAdresse."\n";
		}

		$strHtml .= '</ul>';
		$strHtml .= '<p>Bearbeitet wird nur in Contao. Auf diese E-Mail muss niemand antworten.</p>';
		$strHtml .= '<p style="color:#666"><i>Diese E-Mail kommt automatisch jeden Morgen, aber nur, wenn etwas offen ist.</i></p>';
		$strHtml .= '</body></html>';

		$strText .= "\nBearbeitet wird nur in Contao. Auf diese E-Mail muss niemand antworten.\n\nDiese E-Mail kommt automatisch jeden Morgen, aber nur, wenn etwas offen ist.\n";

		return array
		(
			'betreff' => 'BdF-Verwaltung: '.self::zusammenfassung($arrOffen),
			'html'    => $strHtml,
			'text'    => $strText,
		);
	}

	/**
	 * Verschickt die Morgen-E-Mail an alle eingestellten Empfänger.
	 *
	 * Ist nichts offen, wird nichts verschickt. Jeder Empfänger bekommt eine
	 * eigene E-Mail, damit keiner die Adresse des anderen sieht. Das Ergebnis
	 * steht im Systemprotokoll von Contao, Fehler als Fehler.
	 *
	 * @return string Ein Satz über das Ergebnis, für die Meldung im Backend
	 */
	public static function versende(): string
	{
		$arrOffen = self::offene();

		if (!$arrOffen)
		{
			return 'Es ist kein Antrag offen; eine Morgen-E-Mail war nicht nötig.';
		}

		$arrEmpfaenger = self::empfaenger();

		if (!$arrEmpfaenger)
		{
			$strMeldung = 'Die Morgen-E-Mail ließ sich nicht verschicken: In den Einstellungen ist kein Empfänger eingetragen.';
			Scope::log('[Fernschach-Verwaltung] '.$strMeldung, __METHOD__, ContaoContext::ERROR);

			return $strMeldung;
		}

		$arrMail = self::morgenmail($arrOffen, static function (int $intId): string
		{
			return self::adresse($intId, true);
		});

		$intGesendet = 0;
		$arrFehler = array();

		foreach ($arrEmpfaenger as $strAdresse)
		{
			try
			{
				$objEmail = new Email();
				$objEmail->charset = 'utf-8';
				$objEmail->from = Config::get('fernschach_emailAdresse');
				$objEmail->fromName = Config::get('fernschach_emailVon');
				$objEmail->subject = $arrMail['betreff'];
				$objEmail->html = $arrMail['html'];
				$objEmail->text = $arrMail['text'];

				if ($objEmail->sendTo($strAdresse))
				{
					++$intGesendet;
				}
				else
				{
					$arrFehler[] = $strAdresse;
				}
			}
			catch (\Throwable $objFehler)
			{
				$arrFehler[] = $strAdresse.' ('.$objFehler->getMessage().')';
			}
		}

		$strMeldung = 'Morgen-E-Mail an '.$intGesendet.' von '.\count($arrEmpfaenger).' Empfängern verschickt: '.self::zusammenfassung($arrOffen).'.';

		if ($arrFehler)
		{
			$strMeldung .= ' Nicht verschickt an: '.implode(', ', $arrFehler).'.';
		}

		Scope::log('[Fernschach-Verwaltung] '.$strMeldung, __METHOD__, $arrFehler ? ContaoContext::ERROR : ContaoContext::GENERAL);

		return $strMeldung;
	}

	/**
	 * Liest die Empfänger der Morgen-E-Mail aus den Einstellungen.
	 *
	 * Erlaubt sind mehrere Adressen, getrennt durch Komma, Semikolon oder
	 * Leerzeichen. Ungültige Adressen werden übergangen.
	 *
	 * @return list<string> Die gültigen Adressen, ohne Doppelte; leer, wenn keine
	 *               eingetragen ist
	 */
	public static function empfaenger(): array
	{
		$strWert = StringUtil::decodeEntities((string) Config::get('fernschach_morgenmailEmpfaenger'));
		$arrAdressen = preg_split('/[\s,;]+/', $strWert, -1, PREG_SPLIT_NO_EMPTY) ?: array();

		return array_values(array_unique(array_filter($arrAdressen, static function (string $strAdresse): bool
		{
			// Contao 4.13 liefert das Ergebnis von preg_match (0 oder 1), nicht true/false
			return (bool) Validator::isEmail($strAdresse);
		})));
	}

	/**
	 * Liefert die Adresse, unter der ein Spieler im Backend bearbeitet wird.
	 *
	 * Der Pfad kommt vom Router, damit er in Contao 4.13 und 5 stimmt. Für die
	 * E-Mail braucht es zusätzlich Schema und Host, siehe basis().
	 *
	 * @param int  $intId      ID des Spielerdatensatzes
	 * @param bool $blnAbsolut True für eine vollständige Adresse mit Host
	 *
	 * @return string Etwa „/contao?do=fernschach-spieler&act=edit&id=5“
	 */
	public static function adresse(int $intId, bool $blnAbsolut = false): string
	{
		$strPfad = System::getContainer()->get('router')->generate('contao_backend', array('do' => 'fernschach-spieler', 'act' => 'edit', 'id' => $intId));

		return $blnAbsolut ? self::basis().$strPfad : $strPfad;
	}

	/**
	 * Ermittelt Schema und Host der Webseite für Links in E-Mails.
	 *
	 * Läuft der Cronjob über einen Seitenaufruf, kommt beides aus dieser
	 * Anfrage. Über die Kommandozeile (contao:cron) gibt es keine Anfrage;
	 * dann gilt die Domain des Startpunkts der Webseite, bevorzugt des
	 * Sprachen-Fallbacks. Hat kein Startpunkt eine Domain, bleibt der
	 * Router-Kontext, sofern dort mehr als „localhost“ steht (in Contao 5 etwa
	 * über DEFAULT_URI).
	 *
	 * @return string Etwa „https://www.bdf-fernschachbund.de“; leer, wenn
	 *                nichts davon eine Domain liefert. Die Links in der
	 *                E-Mail sind dann nur Pfade
	 */
	public static function basis(): string
	{
		$objRequest = System::getContainer()->get('request_stack')->getCurrentRequest();

		if (null !== $objRequest && '' !== $objRequest->getHost())
		{
			return $objRequest->getSchemeAndHttpHost();
		}

		$objRoot = Database::getInstance()->prepare("SELECT dns, useSSL FROM tl_page WHERE type = 'root' AND dns != '' AND published = '1' ORDER BY fallback DESC, sorting")
		                                  ->limit(1)
		                                  ->execute();

		if ($objRoot->numRows)
		{
			return ($objRoot->useSSL ? 'https://' : 'http://').$objRoot->dns;
		}

		$objKontext = System::getContainer()->get('router')->getContext();

		if ('' !== $objKontext->getHost() && 'localhost' !== $objKontext->getHost())
		{
			return $objKontext->getScheme().'://'.$objKontext->getHost();
		}

		return '';
	}

	/**
	 * Hängt eine Zeile mit Datum und Uhrzeit an das Protokoll eines Antrags.
	 *
	 * Geschrieben wird direkt in die Datenbank, ohne den Datensatz vorher zu
	 * lesen; zwei gleichzeitige Einträge verdrängen sich deshalb nicht.
	 *
	 * @param int    $intId   ID des Spielerdatensatzes
	 * @param string $strText Der Vorgang, etwa „Eingangsbestätigung verschickt“
	 *
	 * @return void
	 */
	public static function protokolliere(int $intId, string $strText): void
	{
		if ($intId <= 0)
		{
			return;
		}

		Database::getInstance()->prepare("UPDATE tl_fernschach_spieler SET antragProtokoll = CONCAT(IFNULL(antragProtokoll, ''), ?) WHERE id = ?")
		                       ->execute(self::protokollzeile($strText), $intId);
	}

	/**
	 * Formt eine Zeile für das Protokoll.
	 *
	 * @param string   $strText  Der Vorgang
	 * @param int|null $intZeit  Zeitstempel; null für jetzt
	 *
	 * @return string „TT.MM.JJJJ HH:MM Vorgang“ mit Zeilenumbruch am Ende
	 */
	public static function protokollzeile(string $strText, ?int $intZeit = null): string
	{
		return date('d.m.Y H:i', $intZeit ?? time()).' '.$strText."\n";
	}

	/**
	 * Bezeichnung einer Stufe für Protokoll und Anzeige.
	 *
	 * @param string $strStatus Schlüssel aus STATUS oder leer
	 *
	 * @return string Die Bezeichnung; „kein Antrag“ für leer, sonst der
	 *                Schlüssel selbst, falls er unbekannt ist
	 */
	public static function statusname(string $strStatus): string
	{
		if ('' === $strStatus)
		{
			return 'kein Antrag';
		}

		return self::STATUS[$strStatus] ?? $strStatus;
	}

	/**
	 * Hält einen Wechsel des Status im Protokoll fest (save_callback am Feld antragStatus).
	 *
	 * Contao ruft den Callback, bevor der neue Wert gespeichert wird; die
	 * Datenbank liefert hier also noch den alten Stand. Geschrieben wird nur,
	 * wenn sich der Status tatsächlich ändert, mit Namen des Benutzers.
	 *
	 * @param mixed         $varValue Der neue Status
	 * @param DataContainer $dc       Der Datensatz, an dem gespeichert wird
	 *
	 * @return mixed Der unveränderte Wert
	 */
	public function statusSpeichern($varValue, DataContainer $dc)
	{
		if (!$dc->id)
		{
			return $varValue;
		}

		$objAlt = Database::getInstance()->prepare('SELECT antragStatus FROM tl_fernschach_spieler WHERE id = ?')
		                                 ->execute($dc->id);

		$strAlt = $objAlt->numRows ? (string) $objAlt->antragStatus : '';
		$strNeu = (string) $varValue;

		if ($strAlt !== $strNeu)
		{
			$objUser = BackendUser::getInstance();
			$strBenutzer = trim((string) ($objUser->name ?: $objUser->username));

			self::protokolliere((int) $dc->id, 'Status: '.self::statusname($strAlt).' → '.self::statusname($strNeu).($strBenutzer ? ' ('.$strBenutzer.')' : ''));
		}

		return $varValue;
	}

	/**
	 * Setzt das Eingangsdatum, wenn ein Antrag von Hand als eingegangen markiert wird (save_callback am Feld antragDatum).
	 *
	 * Gedacht für Anträge, die vor Etappe 1 eingegangen sind und keinen Status
	 * haben: Wer sie auf „Antrag eingegangen“ setzt und kein Datum einträgt,
	 * bekommt den heutigen Tag. Ein eingetragenes Datum bleibt unberührt.
	 *
	 * @param mixed         $varValue Das Datum als Zeitstempel, leer oder 0
	 * @param DataContainer $dc       Der Datensatz, an dem gespeichert wird
	 *
	 * @return mixed Der Zeitstempel
	 */
	public function datumVorgeben($varValue, DataContainer $dc)
	{
		if (!$varValue && self::EINGEGANGEN === Input::post('antragStatus'))
		{
			return time();
		}

		return $varValue;
	}

	/**
	 * Zeigt das Protokoll im Bearbeitungsformular an (input_field_callback am Feld antragProtokoll).
	 *
	 * Nur Anzeige, kein Eingabefeld; warum, steht im Kommentar der Klasse.
	 *
	 * @param DataContainer $dc Der Datensatz, der bearbeitet wird
	 *
	 * @return string Das HTML des Feldes
	 */
	public function protokollAnzeigen(DataContainer $dc): string
	{
		$objSpieler = Database::getInstance()->prepare('SELECT antragProtokoll FROM tl_fernschach_spieler WHERE id = ?')
		                                     ->execute($dc->id);

		$strProtokoll = $objSpieler->numRows ? trim((string) $objSpieler->antragProtokoll) : '';
		$arrLabel = $GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragProtokoll'] ?? array('Protokoll', '');

		return '<div class="widget clr">'
			.'<h3><label>'.$arrLabel[0].'</label></h3>'
			.'<div class="tl_text" style="height:auto;min-height:2em;white-space:pre-line">'.('' !== $strProtokoll ? StringUtil::specialchars($strProtokoll) : '<em>noch keine Einträge</em>').'</div>'
			.(!empty($arrLabel[1]) ? '<p class="tl_help tl_tip">'.$arrLabel[1].'</p>' : '')
			.'</div>';
	}

	/**
	 * Klappt den Abschnitt „Antrag auf Mitgliedschaft“ bei offenen Anträgen auf (onload_callback).
	 *
	 * Bei Bestandsmitgliedern bleibt der Abschnitt zugeklappt, damit er nicht
	 * stört. Wer aus der Morgen-E-Mail kommt, sieht Status und Protokoll
	 * dagegen sofort. Fehlt nur noch das Mandat, gehen auch die Abschnitte
	 * Bankverbindung und SEPA-Mandat Beitrag auf.
	 *
	 * @param DataContainer|null $dc Der Datensatz; ohne ID passiert nichts
	 *
	 * @return void
	 */
	public function abschnittOeffnen(?DataContainer $dc = null): void
	{
		if (null === $dc || !$dc->id || 'edit' !== Input::get('act'))
		{
			return;
		}

		$objSpieler = Database::getInstance()->prepare('SELECT antragStatus FROM tl_fernschach_spieler WHERE id = ?')
		                                     ->execute($dc->id);

		if (!$objSpieler->numRows || !\in_array($objSpieler->antragStatus, self::OFFEN, true))
		{
			return;
		}

		$arrAuf = array('{antrag_legend:hide}' => '{antrag_legend}');

		// Wer auf das Mandat wartet, trägt als Nächstes Bankverbindung und Datum der Unterschrift ein
		if (self::ZUGESTIMMT === $objSpieler->antragStatus)
		{
			$arrAuf['{bank_legend:hide}'] = '{bank_legend}';
			$arrAuf['{sepaBeitrag_legend:hide}'] = '{sepaBeitrag_legend}';
		}

		$GLOBALS['TL_DCA']['tl_fernschach_spieler']['palettes']['default'] = strtr($GLOBALS['TL_DCA']['tl_fernschach_spieler']['palettes']['default'], $arrAuf);
	}

	/**
	 * Liefert den Hinweis für die Startseite des Backends (Hook getSystemMessages).
	 *
	 * Erscheint nur bei Benutzern, die das Modul Spieler sehen dürfen, und nur,
	 * wenn etwas offen ist. Sind Anträge länger als LANGE_TAGE Tage offen, ist
	 * der Hinweis als Fehler gesetzt: Dann zählt Contao 5 ihn auch im Glocken-
	 * Symbol der Kopfzeile mit.
	 *
	 * @return string Der Hinweis als HTML-Absatz; leer, wenn nichts offen ist
	 */
	public function systemnachricht(): string
	{
		$objUser = BackendUser::getInstance();

		// Außerhalb des Backends gibt es keinen Backend-Benutzer und damit nichts zu zeigen
		if (!$objUser instanceof BackendUser || (!$objUser->isAdmin && !$objUser->hasAccess('fernschach-spieler', 'modules')))
		{
			return '';
		}

		$arrOffen = self::offene();

		if (!$arrOffen)
		{
			return '';
		}

		$arrNamen = array();

		foreach ($arrOffen as $arrAntrag)
		{
			$arrNamen[] = '<a href="'.StringUtil::specialchars(self::adresse($arrAntrag['id'])).'">'.StringUtil::specialchars($arrAntrag['name']).'</a>';
		}

		$blnLange = (bool) array_filter(array_column($arrOffen, 'lange'));

		return '<p class="'.($blnLange ? 'tl_error' : 'tl_info').'">Fernschach-Verwaltung: '.self::zusammenfassung($arrOffen).' – '.implode(', ', $arrNamen).'</p>';
	}

	/**
	 * Löst die Morgen-E-Mail von Hand aus (Backend-Routine `key=morgenmail`).
	 *
	 * Verschickt sofort, unabhängig davon, ob die automatische Morgen-E-Mail
	 * eingeschaltet ist, und kehrt mit einer Meldung zur Spielerliste zurück.
	 *
	 * @return string Leer, wenn die Routine nicht angesprochen wurde; sonst
	 *                endet sie mit einer Weiterleitung (Contao wirft dafür eine
	 *                Ausnahme, es kommt also nichts zurück)
	 */
	public function vonHand(): string
	{
		if (Input::get('key') !== self::AKTION)
		{
			return '';
		}

		Message::addInfo(self::versende());
		Controller::redirect(preg_replace('/&(amp;)?key=[^&]*/', '', Environment::get('request')));
	}
}
