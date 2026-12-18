<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Contao\Config;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Database;
use Contao\Email;
use Contao\FilesModel;
use Contao\StringUtil;
use Contao\System;
use Schachbulle\ContaoFernschachBundle\Classes\Einstellungen;
use Schachbulle\ContaoFernschachBundle\Classes\Scope;

/**
 * Verschickt die Serienschreiben und führt das Protokoll.
 *
 * Jedes Schreiben geht als eigene E-Mail an genau einen Empfänger — niemand
 * sieht andere Adressen. Jedes verschickte (und jedes gescheiterte) Schreiben
 * landet als Eintrag in den E-Mails des Spielers (tl_fernschach_spieler_mails,
 * Spalte schreiben = ID der Vorlage). Daraus liest Empfaenger, wer schon
 * bedient ist: Ein zweiter Klick oder ein abgebrochener und neu gestarteter
 * Versand schickt niemandem etwas doppelt.
 *
 * Contao 4.13 verschickt synchron. Damit ein Versand an mehrere hundert
 * Mitglieder nicht an der Laufzeitgrenze von PHP scheitert, geht er in
 * Paketen hinaus (@see paket()); die Backend-Seite ruft sie nacheinander auf.
 */
final class Versand
{
	/**
	 * Höchstens so viele Schreiben je Paket.
	 */
	public const PAKET = 20;

	/**
	 * Nach so vielen Sekunden endet ein Paket, auch wenn es noch nicht voll ist.
	 * Weit unter den üblichen 30 Sekunden Laufzeitgrenze, weil ein einzelner
	 * Versand über SMTP mit Anhang auch einmal mehrere Sekunden dauern kann.
	 */
	public const SEKUNDEN = 15;

	/**
	 * Liest die Angaben aus den Einstellungen, die in die Schreiben einfließen.
	 *
	 * @return array{glaeubigerId: string, absenderblock: string} Gläubiger-ID
	 *         (aus der SEPA-Lastschrift) und Absenderblock, beide getrimmt
	 */
	public static function einstellungen(): array
	{
		return array
		(
			'glaeubigerId'  => Einstellungen::sepaAuftraggeber()['glaeubigerId'],
			'absenderblock' => trim(StringUtil::decodeEntities((string) Config::get('fernschach_absenderblock'))),
		);
	}

	/**
	 * Baut das fertige Schreiben für einen Empfänger.
	 *
	 * @param array<string, mixed>  $arrVorlage       Die Vorlage mit betreff und text
	 * @param array<string, mixed>  $arrEmpfaenger    Ein Eintrag aus Empfaenger::einordnen()
	 * @param array<string, string> $arrEinstellungen Aus einstellungen()
	 *
	 * @return array{betreff: string, html: string, text: string} Betreff, HTML- und Textfassung
	 */
	public static function nachricht(array $arrVorlage, array $arrEmpfaenger, array $arrEinstellungen): array
	{
		$arrWerte = Platzhalter::werte($arrEmpfaenger, $arrVorlage, $arrEinstellungen);
		$strHtml = Platzhalter::ersetze((string) $arrVorlage['text'], $arrWerte, true);

		return array
		(
			'betreff' => Platzhalter::ersetze((string) $arrVorlage['betreff'], $arrWerte, false),
			'html'    => $strHtml,
			'text'    => Platzhalter::alsText($strHtml),
		);
	}

	/**
	 * Verschickt eine E-Mail mit Absender, Antwortadresse und Anhang der Vorlage.
	 *
	 * @param array<string, mixed>                          $arrVorlage   Die Vorlage (anhang, antwortAn)
	 * @param array{betreff: string, html: string, text: string} $arrNachricht Das fertige Schreiben
	 * @param string                                        $strAn        Die Empfängeradresse
	 *
	 * @return string Leer bei Erfolg, sonst der Grund des Fehlschlags
	 */
	public static function sende(array $arrVorlage, array $arrNachricht, string $strAn): string
	{
		try
		{
			$objEmail = new Email();
			$objEmail->charset = 'utf-8';
			$objEmail->from = Config::get('fernschach_emailAdresse');
			$objEmail->fromName = Config::get('fernschach_emailVon');
			$objEmail->subject = $arrNachricht['betreff'];
			$objEmail->html = $arrNachricht['html'];
			$objEmail->text = $arrNachricht['text'];

			if ('' !== trim((string) ($arrVorlage['antwortAn'] ?? '')))
			{
				$objEmail->replyTo(trim((string) $arrVorlage['antwortAn']));
			}

			$strAnhang = self::anhang($arrVorlage);

			if ('' !== $strAnhang)
			{
				$objEmail->attachFile($strAnhang);
			}

			return $objEmail->sendTo($strAn) ? '' : 'Der Mailer hat den Versand abgelehnt.';
		}
		catch (\Throwable $objFehler)
		{
			return $objFehler->getMessage();
		}
	}

	/**
	 * Ermittelt den Anhang der Vorlage im Dateisystem.
	 *
	 * @param array<string, mixed> $arrVorlage Die Vorlage mit der Spalte anhang (binäre UUID oder leer)
	 *
	 * @return string Der absolute Pfad; leer ohne Anhang oder wenn die Datei fehlt
	 */
	public static function anhang(array $arrVorlage): string
	{
		$strUuid = (string) ($arrVorlage['anhang'] ?? '');

		if ('' === $strUuid)
		{
			return '';
		}

		$objDatei = FilesModel::findByUuid($strUuid);

		if (null === $objDatei)
		{
			return '';
		}

		$strPfad = System::getContainer()->getParameter('kernel.project_dir').'/'.$objDatei->path;

		return is_file($strPfad) ? $strPfad : '';
	}

	/**
	 * Verschickt das nächste Paket an die offenen Empfänger.
	 *
	 * Jedes Schreiben wird gleich danach protokolliert. Bricht die Anfrage
	 * mitten im Paket ab, sind alle bis dahin verschickten erfasst und werden
	 * beim nächsten Paket übersprungen.
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage
	 * @param array<int, array<string, mixed>> $arrListe   Ergebnis von Empfaenger::lies()
	 *
	 * @return array{gesendet: int, fehler: int, offen: int} Was dieses Paket
	 *         verschickt hat, was dabei scheiterte und wie viele danach noch offen sind
	 */
	public static function paket(array $arrVorlage, array $arrListe): array
	{
		$arrEinstellungen = self::einstellungen();
		$fltStart = microtime(true);
		$intGesendet = 0;
		$intFehler = 0;
		$intOffen = 0;

		foreach ($arrListe as $arrEintrag)
		{
			if (Empfaenger::OFFEN !== $arrEintrag['status'])
			{
				continue;
			}

			if ($intGesendet + $intFehler >= self::PAKET || microtime(true) - $fltStart > self::SEKUNDEN)
			{
				++$intOffen;

				continue;
			}

			$arrNachricht = self::nachricht($arrVorlage, $arrEintrag, $arrEinstellungen);
			$strFehler = self::sende($arrVorlage, $arrNachricht, $arrEintrag['email']);
			self::protokolliere((int) $arrVorlage['id'], (int) $arrEintrag['spieler']['id'], $arrNachricht, $arrEintrag['email'], $strFehler);

			'' === $strFehler ? ++$intGesendet : ++$intFehler;
		}

		return array('gesendet' => $intGesendet, 'fehler' => $intFehler, 'offen' => $intOffen);
	}

	/**
	 * Trägt ein Schreiben in die E-Mails des Spielers ein.
	 *
	 * Ein gescheitertes Schreiben steht dort als „nicht versendet“ mit dem
	 * Fehler im Protokolltext. Von dort lässt es sich auch einzeln von Hand
	 * noch einmal verschicken.
	 *
	 * @param int                                           $intVorlage   ID der Vorlage
	 * @param int                                           $intSpieler   ID des Spielers
	 * @param array{betreff: string, html: string, text: string} $arrNachricht Das Schreiben
	 * @param string                                        $strAn        Die Empfängeradresse
	 * @param string                                        $strFehler    Leer bei Erfolg, sonst der Fehler
	 */
	public static function protokolliere(int $intVorlage, int $intSpieler, array $arrNachricht, string $strAn, string $strFehler): void
	{
		$intZeit = time();
		$strKopf = '<b>From: '.StringUtil::specialchars(Config::get('fernschach_emailVon').' <'.Config::get('fernschach_emailAdresse').'>')."\n"
			.'To: '.StringUtil::specialchars($strAn)."\n"
			.'Subject: '.StringUtil::specialchars($arrNachricht['betreff'])."\n"
			.'Date: '.date('d.m.Y H:i:s', $intZeit)."</b>\n\n";

		if ('' !== $strFehler)
		{
			$strKopf .= '<b>Nicht verschickt: '.StringUtil::specialchars($strFehler)."</b>\n\n";
		}

		Database::getInstance()->prepare("INSERT INTO tl_fernschach_spieler_mails %s")->set(array
		(
			'pid'        => $intSpieler,
			'tstamp'     => $intZeit,
			'subject'    => mb_substr($arrNachricht['betreff'], 0, 255),
			'content'    => $arrNachricht['html'],
			'signatur'   => '',
			'sent_state' => '' === $strFehler ? '1' : '',
			'sent_date'  => '' === $strFehler ? $intZeit : 0,
			'sent_text'  => $strKopf.$arrNachricht['html'],
			'schreiben'  => $intVorlage,
		))->execute();
	}

	/**
	 * Schickt die Test-E-Mail mit Anzahl und Summe an den Präsidenten.
	 *
	 * Sie enthält das Schreiben, wie es an den ersten offenen Empfänger ginge,
	 * darüber einen Kasten mit dem Stand: Anzahl und Summe der Schreiben, mit
	 * und ohne E-Mail-Adresse. So kann der Präsident die Zahlen mit der
	 * Lastschriftdatei für die Bank vergleichen, bevor er freigibt. Automatische
	 * Schreiben (Text 7, Wegbeschreibung ICCF) haben keine Empfängerliste; sie
	 * zeigt die Test-E-Mail an einem erfundenen Mitglied (@see Empfaenger::muster()).
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage
	 * @param array<int, array<string, mixed>> $arrListe   Ergebnis von Empfaenger::lies()
	 * @param string                           $strAn      Adresse des Präsidenten
	 *
	 * @return string Leer bei Erfolg, sonst der Grund des Fehlschlags
	 */
	public static function test(array $arrVorlage, array $arrListe, string $strAn): string
	{
		$arrBeispiel = self::beispiel($arrListe) ?? Empfaenger::muster($arrVorlage);

		if (null === $arrBeispiel)
		{
			return 'Es gibt keinen Empfänger, an dem sich das Schreiben zeigen ließe.';
		}

		$arrNachricht = self::nachricht($arrVorlage, $arrBeispiel, self::einstellungen());
		$strKasten = Empfaenger::automatisch((string) $arrVorlage['regel'])
			? '<div style="border:2px solid #b00000;padding:8px 12px;margin:0 0 16px 0;font-family:Arial,sans-serif;font-size:14px"><strong>Test-E-Mail – „'.htmlspecialchars(StringUtil::decodeEntities((string) $arrVorlage['name']), \ENT_QUOTES, 'UTF-8').'“</strong><br>Contao verschickt dieses Schreiben bei der Aufnahme automatisch. Darunter das Schreiben an einem erfundenen Mitglied.</div>'
			: self::standKasten($arrVorlage, $arrListe, 'Test-E-Mail', 'Darunter das Schreiben, wie es an '.$arrBeispiel['name'].' ginge.');

		return self::sende($arrVorlage, array
		(
			'betreff' => 'TEST: '.$arrNachricht['betreff'],
			'html'    => $strKasten.$arrNachricht['html'],
			'text'    => Platzhalter::alsText($strKasten)."\n\n".$arrNachricht['text'],
		), $strAn);
	}

	/**
	 * Schickt nach dem Versand den Bericht an den Präsidenten.
	 *
	 * Darin: Versanddatum, Anzahl und Summe, die gescheiterten Schreiben und
	 * die Liste der Mitglieder ohne E-Mail-Adresse für den Postversand (Name,
	 * Anschrift, Mitgliedsnummer, Beitrag, Mandat ja/nein). Der Anhang der
	 * Vorlage geht nicht mit.
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage
	 * @param array<int, array<string, mixed>> $arrListe   Ergebnis von Empfaenger::lies() nach dem Versand
	 * @param string                           $strAn      Adresse des Präsidenten
	 *
	 * @return string Leer bei Erfolg, sonst der Grund des Fehlschlags
	 */
	public static function bericht(array $arrVorlage, array $arrListe, string $strAn): string
	{
		$strHtml = self::standKasten($arrVorlage, $arrListe, 'Versand abgeschlossen am '.date('d.m.Y \u\m H:i \U\h\r'), '');
		$fnM = static function ($varWert): string { return htmlspecialchars((string) $varWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'); };

		$arrFehler = array_filter($arrListe, static function (array $arrEintrag): bool { return Empfaenger::FEHLER === $arrEintrag['status']; });

		if ($arrFehler)
		{
			$strHtml .= '<h3>Nicht verschickt</h3><p>Der Grund steht in den E-Mails des Spielers. Nach dem Prüfen der Adresse lässt sich das Schreiben dort oder über „Fehlgeschlagene erneut senden“ noch einmal verschicken.</p><ul>';

			foreach ($arrFehler as $arrEintrag)
			{
				$strHtml .= '<li>'.$fnM($arrEintrag['name']).' ('.$fnM($arrEintrag['spieler']['memberId']).'), '.$fnM($arrEintrag['email']).'</li>';
			}

			$strHtml .= '</ul>';
		}

		$strHtml .= self::postliste($arrListe);
		$strHtml .= '<p>Unzustellbare E-Mails kommen als Rückläufer an '.$fnM(Config::get('fernschach_emailAdresse')).' zurück; Contao bekommt davon nichts mit. Diese Mitglieder bitte per Post anschreiben.</p>';

		$strBetreff = 'Serienschreiben verschickt: '.StringUtil::decodeEntities((string) $arrVorlage['name']);

		return self::sende(array(), array('betreff' => $strBetreff, 'html' => $strHtml, 'text' => Platzhalter::alsText($strHtml)), $strAn);
	}

	/**
	 * Baut die Tabelle der Mitglieder ohne E-Mail-Adresse.
	 *
	 * @param array<int, array<string, mixed>> $arrListe Ergebnis von Empfaenger::lies()
	 *
	 * @return string HTML mit Überschrift und Tabelle; leer, wenn alle eine Adresse haben
	 */
	public static function postliste(array $arrListe): string
	{
		$arrOhne = array_filter($arrListe, static function (array $arrEintrag): bool { return Empfaenger::OHNE_EMAIL === $arrEintrag['status']; });

		if (!$arrOhne)
		{
			return '';
		}

		$fnM = static function ($varWert): string { return htmlspecialchars((string) $varWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'); };
		$strHtml = '<h3>Ohne E-Mail-Adresse ('.\count($arrOhne).'): bitte per Post</h3>'
			.'<table cellpadding="4" cellspacing="0" border="1" style="border-collapse:collapse"><tr><th align="left">Name</th><th align="left">Anschrift</th><th align="left">Mitgliedsnummer</th><th align="right">Beitrag</th><th align="left">Mandat</th></tr>';

		foreach ($arrOhne as $arrEintrag)
		{
			$strHtml .= '<tr><td>'.$fnM($arrEintrag['name']).'</td><td>'.$fnM(self::anschrift($arrEintrag['spieler'])).'</td><td>'.$fnM($arrEintrag['spieler']['memberId']).'</td><td align="right">'.Platzhalter::euro((int) $arrEintrag['beitragCent']).' Euro</td><td>'.($arrEintrag['sepa'] ? 'ja' : 'nein').'</td></tr>';
		}

		return $strHtml.'</table>';
	}

	/**
	 * Schreibt die Postanschrift eines Spielers in eine Zeile.
	 *
	 * @param array<string, mixed> $arrSpieler Mit strasse, adresszusatz, plz und ort
	 *
	 * @return string Etwa „Musterweg 1, c/o Muster, 12345 Musterstadt“
	 */
	public static function anschrift(array $arrSpieler): string
	{
		$arrTeile = array
		(
			trim((string) ($arrSpieler['strasse'] ?? '')),
			trim((string) ($arrSpieler['adresszusatz'] ?? '')),
			trim(trim((string) ($arrSpieler['plz'] ?? '')).' '.trim((string) ($arrSpieler['ort'] ?? ''))),
		);

		return implode(', ', array_filter($arrTeile, static function (string $strTeil): bool { return '' !== $strTeil; }));
	}

	/**
	 * Wählt den Empfänger, an dem Vorschau und Test-E-Mail das Schreiben zeigen.
	 *
	 * @param array<int, array<string, mixed>> $arrListe Ergebnis von Empfaenger::lies()
	 *
	 * @return array<string, mixed>|null Der erste offene, sonst der erste nicht
	 *                                   übersprungene; null, wenn es keinen gibt
	 */
	public static function beispiel(array $arrListe): ?array
	{
		$arrErsatz = null;

		foreach ($arrListe as $arrEintrag)
		{
			if (Empfaenger::OFFEN === $arrEintrag['status'])
			{
				return $arrEintrag;
			}

			if (null === $arrErsatz && Empfaenger::UEBERSPRUNGEN !== $arrEintrag['status'])
			{
				$arrErsatz = $arrEintrag;
			}
		}

		return $arrErsatz;
	}

	/**
	 * Baut den Kasten mit dem Stand für Test-E-Mail und Bericht.
	 *
	 * @param array<string, mixed>             $arrVorlage   Die Vorlage (name, beitragsjahr)
	 * @param array<int, array<string, mixed>> $arrListe     Ergebnis von Empfaenger::lies()
	 * @param string                           $strTitel     Überschrift des Kastens
	 * @param string                           $strNachsatz  Letzte Zeile; leer = keine
	 *
	 * @return string Der Kasten als HTML
	 */
	private static function standKasten(array $arrVorlage, array $arrListe, string $strTitel, string $strNachsatz): string
	{
		$arrZahlen = Empfaenger::zaehle($arrListe);
		$fnZeile = static function (string $strText, array $arrZahl): string
		{
			return $strText.': '.$arrZahl['anzahl'].' (Summe '.Platzhalter::euro($arrZahl['cent']).' Euro)<br>';
		};
		$intHinweise = \count(array_filter($arrListe, static function (array $arrEintrag): bool { return array() !== $arrEintrag['hinweise']; }));

		return '<div style="border:2px solid #b00000;padding:8px 12px;margin:0 0 16px 0;font-family:Arial,sans-serif;font-size:14px">'
			.'<strong>'.htmlspecialchars($strTitel, \ENT_QUOTES, 'UTF-8').' – „'.htmlspecialchars(StringUtil::decodeEntities((string) $arrVorlage['name']), \ENT_QUOTES, 'UTF-8').'“, Beitragsjahr '.(int) $arrVorlage['beitragsjahr'].'</strong><br>'
			.$fnZeile('Schreiben insgesamt', $arrZahlen['gesamt'])
			.$fnZeile('davon per E-Mail verschickt', $arrZahlen[Empfaenger::VERSENDET])
			.$fnZeile('davon per E-Mail noch offen', $arrZahlen[Empfaenger::OFFEN])
			.$fnZeile('davon gescheitert', $arrZahlen[Empfaenger::FEHLER])
			.$fnZeile('davon ohne E-Mail-Adresse (Post)', $arrZahlen[Empfaenger::OHNE_EMAIL])
			.'Übersprungen (verstorben, beitragsfrei …): '.$arrZahlen[Empfaenger::UEBERSPRUNGEN]['anzahl'].'<br>'
			.'Mitglieder mit Hinweisen (siehe Backend): '.$intHinweise
			.('' !== $strNachsatz ? '<br><em>'.htmlspecialchars($strNachsatz, \ENT_QUOTES, 'UTF-8').'</em>' : '')
			.'</div>';
	}

	/**
	 * Schreibt einen Eintrag ins Contao-Systemprotokoll.
	 *
	 * @param string $strText   Die Meldung ohne Präfix
	 * @param bool   $blnFehler true für einen Fehler-Eintrag
	 */
	public static function log(string $strText, bool $blnFehler = false): void
	{
		Scope::log('[Fernschach-Verwaltung] '.$strText, __METHOD__, $blnFehler ? ContaoContext::ERROR : ContaoContext::GENERAL);
	}
}
