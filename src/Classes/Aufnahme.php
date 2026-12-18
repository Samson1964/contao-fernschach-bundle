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
use Contao\Input;
use Contao\Message;
use Contao\PageModel;
use Contao\StringUtil;
use Contao\System;
use Contao\Validator;
use Doctrine\DBAL\Connection;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Beitragsrechnung;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Empfaenger;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Platzhalter;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Versand;
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen;

/**
 * Vom Antrag zum Mitglied: Zustimmung, Mitgliedsnummer und Aufnahme (Etappe 3 des Mitgliederablaufs).
 *
 * Der Antrag ist schon ein Spielerdatensatz (@see Beitritt::speichere()).
 * Aus ihm wird in zwei Klicks das Mitgliedskonto:
 *
 * 1. **Zustimmen** — je ein Klick von zwei verschiedenen Vorstandsmitgliedern
 *    (Satzung § 8). Mit der zweiten Zustimmung bekommt der Antrag die nächste
 *    freie Mitgliedsnummer, bei einem Rückkehrer wird er in den früheren
 *    Datensatz übernommen. Mitglied ist er damit noch nicht: Es fehlt der
 *    Zeitraum der Mitgliedschaft, und einen Zugang gibt es auch noch nicht.
 * 2. **Mandat liegt vor – aufnehmen** — der Präsident hat IBAN, Kontoinhaber
 *    und Datum des Mandats eingetragen. In einem Schritt entstehen dann
 *    Mitgliedschaft, SEPA-Mandat und erste Beitragsrechnung; danach gehen die
 *    E-Mails hinaus: erste Rechnung (Text 7), Wegbeschreibung ICCF, Zugang und
 *    Nachricht an den Turnierdirektor.
 *
 * Beide Knöpfe stehen im Abschnitt „Antrag auf Mitgliedschaft“ des Spielers.
 * Sie schicken das Bearbeitungsformular ab, Contao speichert also zuerst, was
 * gerade eingetragen wurde (etwa die IBAN), und ruft danach ausfuehren() auf.
 *
 * Alles, was in die Datenbank geht, geschieht ganz oder gar nicht in einer
 * Transaktion; der Datensatz ist dabei gesperrt, damit ein zweiter Klick nichts
 * doppelt anlegt. E-Mails gehen erst nach dem Speichern hinaus. Scheitert eine,
 * steht das im Protokoll, und sie lässt sich über einen eigenen Knopf
 * nachholen.
 */
final class Aufnahme
{
	/**
	 * Name des versteckten Feldes, über das die Knöpfe die gewünschte Aktion melden.
	 */
	public const FELD = 'fernschachAntrag';

	/**
	 * So viele verschiedene Vorstandsmitglieder müssen zustimmen (Satzung § 8).
	 */
	public const ZUSTIMMUNGEN = 2;

	/**
	 * Höchste Mitgliedsnummer eines BdF-Mitglieds.
	 *
	 * Nummern darüber gehören nicht zum Nummernkreis der Mitglieder
	 * (@see Helper::checkMembership()); der Zähler überspringt sie ebenso wie
	 * Nummern mit Buchstaben.
	 */
	public const HOECHSTE_NUMMER = 89999;

	/**
	 * Name der Datenbanksperre, unter der eine Mitgliedsnummer vergeben wird.
	 */
	private const SPERRE = 'fernschach_mitgliedsnummer';

	/**
	 * Die Beitragsarten des Antrags mit ihrer Bezeichnung.
	 */
	public const BEITRAG = array
	(
		'erwachsen'  => 'Erwachsene',
		'ermaessigt' => 'Jugendliche und Auszubildende',
	);

	/**
	 * Die E-Mails, die sich nach der Aufnahme einzeln nachholen lassen.
	 */
	public const NACHHOLEN = array
	(
		'text7'  => 'Erste Beitragsrechnung (Text 7) senden',
		'iccf'   => 'Wegbeschreibung ICCF senden',
		'zugang' => 'Link für den Zugang senden',
		'td'     => 'Turnierdirektor informieren',
	);

	/**
	 * Ermittelt die nächste freie Mitgliedsnummer.
	 *
	 * Gezählt werden nur Nummern, die ausschließlich aus Ziffern bestehen und im
	 * Nummernkreis der Mitglieder liegen (1 bis HOECHSTE_NUMMER). Der Zähler aus
	 * den Einstellungen hält die zuletzt vergebene Nummer fest: Wird der
	 * Datensatz mit der höchsten Nummer gelöscht, etwa nach einem
	 * zurückgezogenen Antrag, käme die Nummer sonst ein zweites Mal heraus.
	 *
	 * Reine Funktion ohne Datenbank, damit sich die Regel prüfen lässt.
	 *
	 * @param iterable<mixed> $arrNummern Alle Mitgliedsnummern im Bestand, wie sie in memberId stehen
	 * @param int             $intZaehler Zuletzt vergebene Nummer aus den Einstellungen; 0 = keine
	 *
	 * @return int Die nächste Nummer
	 *
	 * @throws \RuntimeException Wenn der Nummernkreis erschöpft ist
	 */
	public static function nummerAus(iterable $arrNummern, int $intZaehler): int
	{
		$intHoechste = $intZaehler > self::HOECHSTE_NUMMER ? 0 : max(0, $intZaehler);

		foreach ($arrNummern as $varNummer)
		{
			$strNummer = trim((string) $varNummer);

			if ('' === $strNummer || !ctype_digit($strNummer))
			{
				continue;
			}

			$intNummer = (int) $strNummer;

			if ($intNummer <= self::HOECHSTE_NUMMER && $intNummer > $intHoechste)
			{
				$intHoechste = $intNummer;
			}
		}

		if ($intHoechste >= self::HOECHSTE_NUMMER)
		{
			throw new \RuntimeException('Der Nummernkreis der Mitglieder (1 bis '.self::HOECHSTE_NUMMER.') ist erschöpft.');
		}

		return $intHoechste + 1;
	}

	/**
	 * Berechnet den Betrag der ersten Beitragsrechnung.
	 *
	 * Beitragsordnung, Ziffer 3: Wer bis zum 30. Juni beitritt, zahlt im
	 * ersten Jahr den vollen Beitrag, wer danach beitritt, den halben.
	 * Jugendliche und Auszubildende zahlen den ermäßigten Beitrag, auch er
	 * halbiert sich im zweiten Halbjahr.
	 *
	 * @param int    $intBeitritt   Beitrittsdatum als JJJJMMTT
	 * @param string $strArt        Schlüssel aus BEITRAG; unbekannt zählt als Erwachsene
	 * @param int    $intVoll       Jahresbeitrag Erwachsene in Cent
	 * @param int    $intErmaessigt Jahresbeitrag Jugendliche und Auszubildende in Cent
	 *
	 * @return int Der Betrag in Cent
	 */
	public static function ersterBeitrag(int $intBeitritt, string $strArt, int $intVoll, int $intErmaessigt): int
	{
		$intJahresbeitrag = 'ermaessigt' === $strArt ? $intErmaessigt : $intVoll;
		$intMonat = intdiv($intBeitritt % 10000, 100);

		return $intMonat > 6 ? (int) round($intJahresbeitrag / 2) : $intJahresbeitrag;
	}

	/**
	 * Prüft, ob jemand an einem Tag noch minderjährig ist.
	 *
	 * @param int $intGeburtstag Geburtsdatum als JJJJMMTT; 0 = unbekannt
	 * @param int $intStichtag   Stichtag als JJJJMMTT
	 *
	 * @return bool true, wenn die Person am Stichtag jünger als 18 Jahre ist;
	 *              false auch bei unbekanntem Geburtsdatum
	 */
	public static function minderjaehrig(int $intGeburtstag, int $intStichtag): bool
	{
		return $intGeburtstag > 0 && $intStichtag - $intGeburtstag < 180000;
	}

	/**
	 * Liest die Jahresbeiträge aus den Einstellungen.
	 *
	 * Eingetragen werden sie wie im Brief, also „25,00“. Fehlt eine Angabe,
	 * gilt die Beitragsordnung von 2027: 25,00 und 12,50 Euro.
	 *
	 * @return array{erwachsen: int, ermaessigt: int} Beide Beträge in Cent
	 */
	public static function jahresbeitraege(): array
	{
		$fnCent = static function ($varWert, int $intVorgabe): int
		{
			$strWert = str_replace(array('.', ','), array('', '.'), trim((string) $varWert));

			return is_numeric($strWert) && (float) $strWert > 0 ? (int) round((float) $strWert * 100) : $intVorgabe;
		};

		return array
		(
			'erwachsen'  => $fnCent(Config::get('fernschach_beitragErwachsene'), 2500),
			'ermaessigt' => $fnCent(Config::get('fernschach_beitragErmaessigt'), 1250),
		);
	}

	/**
	 * Wandelt einen Zeitstempel in die Datumsform JJJJMMTT der Mitgliedschaften.
	 *
	 * @param int $intZeit Zeitstempel; 0 ergibt 0
	 *
	 * @return int Das Datum als JJJJMMTT
	 */
	public static function tag(int $intZeit): int
	{
		return $intZeit > 0 ? (int) date('Ymd', $intZeit) : 0;
	}

	/**
	 * Zeigt Stand und Knöpfe des Antrags im Bearbeitungsformular (input_field_callback am Feld antragAktionen).
	 *
	 * Wer welchen Knopf sieht, hängt am Status und am Recht „Anträge auf
	 * Mitgliedschaft entscheiden“. Die Knöpfe schicken das Formular über den
	 * Speichern-Knopf ab und setzen dabei das versteckte Feld FELD; sie sind
	 * vom Typ „button“, damit ein Druck auf die Eingabetaste in einem
	 * Textfeld nicht aus Versehen zustimmt.
	 *
	 * @param DataContainer $dc Der Datensatz, der bearbeitet wird
	 *
	 * @return string Das HTML des Abschnitts; leer bei Spielern ohne Antrag
	 */
	public function anzeigen(DataContainer $dc): string
	{
		$arrSpieler = Database::getInstance()->prepare('SELECT * FROM tl_fernschach_spieler WHERE id = ?')->execute($dc->id)->fetchAssoc();

		if (!$arrSpieler || '' === (string) $arrSpieler['antragStatus'])
		{
			return '';
		}

		$fnM = static function ($varWert): string { return StringUtil::specialchars((string) $varWert); };
		$objBenutzer = BackendUser::getInstance();
		$blnRecht = self::darfEntscheiden();
		$arrZustimmungen = self::zustimmungen($arrSpieler['antragZustimmungen']);
		$strStatus = (string) $arrSpieler['antragStatus'];
		$arrZeilen = array();
		$arrKnoepfe = array();

		$arrZeilen[] = '<strong>Zustimmungen ('.\count($arrZustimmungen).' von '.self::ZUSTIMMUNGEN.'):</strong> '
			.($arrZustimmungen ? implode(', ', array_map(static function (array $arrZ) use ($fnM): string { return $fnM($arrZ['name']).' am '.date('d.m.Y H:i', (int) $arrZ['zeit']); }, $arrZustimmungen)) : 'noch keine');

		if (Antraege::EINGEGANGEN === $strStatus)
		{
			$intFrueher = (int) $arrSpieler['antragFrueher'];

			if ($intFrueher > 0)
			{
				$arrZeilen[] = self::frueheresMitglied($intFrueher);
			}

			if ($blnRecht && !isset($arrZustimmungen[(int) $objBenutzer->id]))
			{
				$arrKnoepfe['zustimmen'] = array('Antrag zustimmen', '');
			}
			elseif (isset($arrZustimmungen[(int) $objBenutzer->id]))
			{
				$arrZeilen[] = 'Sie haben zugestimmt. Es fehlt die Zustimmung eines zweiten Vorstandsmitglieds.';
			}
		}

		if (Antraege::ZUGESTIMMT === $strStatus)
		{
			$arrBeitraege = self::jahresbeitraege();
			$intBeitritt = self::tag((int) $arrSpieler['antragBeitritt']);
			$intCent = self::ersterBeitrag($intBeitritt, (string) $arrSpieler['antragBeitrag'], $arrBeitraege['erwachsen'], $arrBeitraege['ermaessigt']);

			$arrZeilen[] = '<strong>Mitgliedsnummer:</strong> '.$fnM($arrSpieler['memberId']);
			$arrZeilen[] = '<strong>Es fehlt das SEPA-Mandat.</strong> Liegt es unterschrieben vor: unten unter <em>Bankverbindung</em> Kontoinhaber und IBAN eintragen, unter <em>SEPA-Mandat Beitrag</em> das Häkchen setzen und das Datum der Unterschrift eintragen, dann hier aufnehmen.';
			$arrZeilen[] = $intBeitritt > 0
				? 'Bei der Aufnahme entsteht die erste Beitragsrechnung über <strong>'.Platzhalter::euro($intCent).' Euro</strong> für '.intdiv($intBeitritt, 10000).' (Beitritt '.date('d.m.Y', (int) $arrSpieler['antragBeitritt']).', '.$fnM(self::BEITRAG[(string) $arrSpieler['antragBeitrag']] ?? self::BEITRAG['erwachsen']).').'
				: '<span class="tl_red">Im Antrag fehlt das Beitrittsdatum.</span>';

			if ($blnRecht)
			{
				$arrKnoepfe['aufnehmen'] = array('Mandat liegt vor – aufnehmen', 'Jetzt aufnehmen? Dabei entstehen Mitgliedschaft und erste Beitragsrechnung, und die E-Mails gehen hinaus.');
			}
		}

		if (Antraege::AUFGENOMMEN === $strStatus)
		{
			$arrZeilen[] = '<strong>Mitgliedsnummer:</strong> '.$fnM($arrSpieler['memberId'])
				.((int) $arrSpieler['antragAufnahme'] > 0 ? ', aufgenommen am '.date('d.m.Y', (int) $arrSpieler['antragAufnahme']) : '')
				.((int) $arrSpieler['antragZugang'] > 0 ? ', Zugang erstmals genutzt am '.date('d.m.Y', (int) $arrSpieler['antragZugang']) : '');

			if ($blnRecht && (int) $arrSpieler['antragAufnahme'] > 0)
			{
				foreach (self::NACHHOLEN as $strAktion => $strText)
				{
					$arrKnoepfe[$strAktion] = array($strText, $strText.'?');
				}
			}
		}

		if (!$blnRecht && Antraege::ABGELEHNT !== $strStatus && Antraege::AUFGENOMMEN !== $strStatus)
		{
			$arrZeilen[] = '<em>Zustimmen und aufnehmen darf, wer das Recht „Anträge auf Mitgliedschaft entscheiden“ hat.</em>';
		}

		$strHtml = '<div class="widget clr fernschach-antrag"><h3><label>Stand des Antrags</label></h3>'
			.'<input type="hidden" name="'.self::FELD.'" value="">'
			.'<p>'.implode('<br>', $arrZeilen).'</p>';

		if ($arrKnoepfe)
		{
			$strHtml .= '<p class="fernschach-antrag-knoepfe">';

			foreach ($arrKnoepfe as $strAktion => $arrKnopf)
			{
				// Formular über den Speichern-Knopf abschicken: Contao speichert, dann wirkt ausfuehren()
				$strKlick = ('' !== $arrKnopf[1] ? 'if(!confirm('.$fnM(json_encode($arrKnopf[1], \JSON_UNESCAPED_UNICODE)).'))return false;' : '')
					.'var f=this.form;f.elements[\''.self::FELD.'\'].value=\''.$strAktion.'\';var s=f.querySelector(\'[name=save]\');if(f.requestSubmit){f.requestSubmit(s)}else{s.click()}';
				$strHtml .= '<button type="button" class="tl_submit" onclick="'.$strKlick.'">'.$fnM($arrKnopf[0]).'</button> ';
			}

			$strHtml .= '</p>';
		}

		return $strHtml.'</div>';
	}

	/**
	 * Führt die Aktion eines Knopfes aus, nachdem Contao gespeichert hat (onsubmit_callback).
	 *
	 * Ohne gedrückten Knopf geschieht nichts. Das Ergebnis erscheint als
	 * Meldung über dem Formular. Wird ein Rückkehrer in seinen früheren
	 * Datensatz übernommen, geht es dort weiter.
	 *
	 * @param DataContainer $dc Der gespeicherte Datensatz
	 *
	 * @return void
	 */
	public function ausfuehren(DataContainer $dc): void
	{
		$strAktion = (string) Input::post(self::FELD);

		if ('' === $strAktion || !$dc->id)
		{
			return;
		}

		if (!self::darfEntscheiden())
		{
			Message::addError('Für Anträge auf Mitgliedschaft fehlt das Recht „Anträge auf Mitgliedschaft entscheiden“.');

			return;
		}

		$objBenutzer = BackendUser::getInstance();
		$strName = trim((string) ($objBenutzer->name ?: $objBenutzer->username));

		try
		{
			if ('zustimmen' === $strAktion)
			{
				$arrErgebnis = self::zustimmen((int) $dc->id, (int) $objBenutzer->id, $strName);
			}
			elseif ('aufnehmen' === $strAktion)
			{
				$arrErgebnis = self::aufnehmen((int) $dc->id, $strName);
			}
			elseif (isset(self::NACHHOLEN[$strAktion]))
			{
				$arrErgebnis = self::nachholen((int) $dc->id, $strAktion);
			}
			else
			{
				return;
			}
		}
		catch (\Throwable $objFehler)
		{
			Message::addError('Nichts gespeichert, der Schritt ist gescheitert: '.$objFehler->getMessage());
			Scope::log('[Fernschach-Verwaltung] Antrag ID '.$dc->id.', Aktion '.$strAktion.' gescheitert: '.$objFehler->getMessage(), __METHOD__, ContaoContext::ERROR);

			return;
		}

		foreach ($arrErgebnis['fehler'] as $strText)
		{
			Message::addError($strText);
		}

		foreach ($arrErgebnis['erledigt'] as $strText)
		{
			Message::addConfirmation($strText);
		}

		if (($arrErgebnis['weiter'] ?? 0) > 0 && $arrErgebnis['weiter'] !== (int) $dc->id)
		{
			Controller::redirect(Antraege::adresse($arrErgebnis['weiter']));
		}
	}

	/**
	 * Hält die Zustimmung eines Vorstandsmitglieds fest und vergibt mit der zweiten die Mitgliedsnummer.
	 *
	 * Der Datensatz ist dabei gesperrt (SELECT … FOR UPDATE): Stimmen zwei
	 * gleichzeitig zu, wartet der zweite, bis der erste fertig ist, und sieht
	 * dessen Zustimmung. Wer schon zugestimmt hat, kann nicht ein zweites Mal
	 * zustimmen; zwei Zustimmungen müssen von zwei verschiedenen Benutzern
	 * kommen.
	 *
	 * Ist im Antrag ein früheres Mitglied gewählt, wird der Antrag mit der
	 * zweiten Zustimmung in dessen Datensatz übernommen (@see uebernehmen()).
	 * Sonst bekommt der Antrag die nächste freie Nummer (@see nummerAus()).
	 *
	 * @param int    $intId       ID des Antrags in tl_fernschach_spieler
	 * @param int    $intBenutzer ID des Backend-Benutzers
	 * @param string $strName     Name des Benutzers für Protokoll und Anzeige
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen;
	 *         weiter ist die ID des Datensatzes, an dem es weitergeht
	 *
	 * @throws \Throwable Wenn die Datenbank scheitert; dann ist nichts gespeichert
	 */
	public static function zustimmen(int $intId, int $intBenutzer, string $strName): array
	{
		$objDb = self::verbindung();

		// Die Nummernsperre vor der Transaktion holen: So sieht die Transaktion
		// bereits die Nummer, die eine gleichzeitige Zustimmung gerade vergeben hat
		if ('1' !== (string) $objDb->fetchOne('SELECT GET_LOCK(?, 15)', array(self::SPERRE)))
		{
			return self::ergebnis(array(), array('Die Mitgliedsnummer ist gerade gesperrt, weil eine andere Zustimmung läuft. Bitte gleich noch einmal versuchen.'));
		}

		$objDb->beginTransaction();

		try
		{
			$arrAntrag = $objDb->fetchAssociative('SELECT * FROM tl_fernschach_spieler WHERE id = ? FOR UPDATE', array($intId));

			if (!$arrAntrag || Antraege::EINGEGANGEN !== (string) $arrAntrag['antragStatus'])
			{
				$objDb->rollBack();

				return self::ergebnis(array(), array('Dem Antrag lässt sich nicht (mehr) zustimmen: Er ist nicht im Status „Antrag eingegangen“.'));
			}

			$arrZustimmungen = self::zustimmungen($arrAntrag['antragZustimmungen']);

			if (isset($arrZustimmungen[$intBenutzer]))
			{
				$objDb->rollBack();

				return self::ergebnis(array(), array('Sie haben diesem Antrag schon zugestimmt. Es fehlt die Zustimmung eines zweiten Vorstandsmitglieds.'));
			}

			$arrZustimmungen[$intBenutzer] = array('benutzer' => $intBenutzer, 'name' => $strName, 'zeit' => time());
			$strProtokoll = Antraege::protokollzeile('Zustimmung von '.$strName.' ('.\count($arrZustimmungen).' von '.self::ZUSTIMMUNGEN.')');

			if (\count($arrZustimmungen) < self::ZUSTIMMUNGEN)
			{
				$objDb->executeStatement("UPDATE tl_fernschach_spieler SET antragZustimmungen = ?, antragProtokoll = CONCAT(IFNULL(antragProtokoll, ''), ?), tstamp = ? WHERE id = ?", array(serialize($arrZustimmungen), $strProtokoll, time(), $intId));
				$objDb->commit();

				return self::ergebnis(array('Ihre Zustimmung ist gespeichert. Es fehlt noch die Zustimmung eines zweiten Vorstandsmitglieds.'));
			}

			$intFrueher = (int) $arrAntrag['antragFrueher'];

			if ($intFrueher > 0)
			{
				$arrErgebnis = self::uebernehmen($objDb, $arrAntrag, $intFrueher, $arrZustimmungen, $strProtokoll);
				$objDb->commit();

				return $arrErgebnis;
			}

			$intNummer = self::nummerAus($objDb->fetchFirstColumn("SELECT memberId FROM tl_fernschach_spieler WHERE memberId != ''"), (int) Config::get('fernschach_mitgliedsnummer'));
			$strNamen = implode(' und ', array_column($arrZustimmungen, 'name'));
			$strProtokoll .= Antraege::protokollzeile('Status: '.Antraege::statusname(Antraege::EINGEGANGEN).' → '.Antraege::statusname(Antraege::ZUGESTIMMT).' ('.$strNamen.'); Mitgliedsnummer '.$intNummer.' vergeben');

			$objDb->executeStatement("UPDATE tl_fernschach_spieler SET memberId = ?, antragStatus = ?, antragZustimmungen = ?, antragProtokoll = CONCAT(IFNULL(antragProtokoll, ''), ?), tstamp = ? WHERE id = ?", array((string) $intNummer, Antraege::ZUGESTIMMT, serialize($arrZustimmungen), $strProtokoll, time(), $intId));
			$objDb->commit();

			// Zähler fortschreiben; Contao schreibt die localconfig.php am Ende der Anfrage
			Config::persist('fernschach_mitgliedsnummer', $intNummer);
			Config::set('fernschach_mitgliedsnummer', $intNummer);

			Scope::log('[Fernschach-Verwaltung] Antrag ID '.$intId.': Vorstand hat zugestimmt ('.$strNamen.'), Mitgliedsnummer '.$intNummer.' vergeben', __METHOD__, ContaoContext::GENERAL);

			return self::ergebnis(array('Der Vorstand hat zugestimmt ('.$strNamen.'). Mitgliedsnummer '.$intNummer.' ist vergeben. Jetzt fehlt das unterschriebene SEPA-Mandat.'));
		}
		catch (\Throwable $objFehler)
		{
			if ($objDb->isTransactionActive())
			{
				$objDb->rollBack();
			}

			throw $objFehler;
		}
		finally
		{
			$objDb->fetchOne('SELECT RELEASE_LOCK(?)', array(self::SPERRE));
		}
	}

	/**
	 * Übernimmt den Antrag eines Rückkehrers in seinen früheren Datensatz.
	 *
	 * Rückkehrer behalten Nummer und Konto. Der frühere Datensatz bekommt die
	 * Angaben aus dem Antrag (Anschrift, Telefon, E-Mail, ICCF-ID, Name), den
	 * Stand des Antrags und dessen Protokoll. Das alte SEPA-Mandat erlischt:
	 * Rückkehrer brauchen ein neues, für den Einzug gilt dessen Datum. Der
	 * Antrag selbst wird archiviert und unveröffentlicht und verweist im
	 * Protokoll auf den früheren Datensatz.
	 *
	 * Läuft innerhalb der Transaktion von zustimmen().
	 *
	 * @param Connection                             $objDb           Die Datenbankverbindung mit offener Transaktion
	 * @param array<string, mixed>                   $arrAntrag       Der Antrag, gesperrt
	 * @param int                                    $intFrueher      ID des früheren Datensatzes
	 * @param array<int, array<string, mixed>>       $arrZustimmungen Die Zustimmungen einschließlich der neuen
	 * @param string                                 $strProtokoll    Die neue Protokollzeile der Zustimmung
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen; weiter = ID des früheren Datensatzes
	 *
	 * @throws \RuntimeException Wenn der frühere Datensatz fehlt oder der Antrag selbst ist
	 */
	private static function uebernehmen(Connection $objDb, array $arrAntrag, int $intFrueher, array $arrZustimmungen, string $strProtokoll): array
	{
		$intId = (int) $arrAntrag['id'];
		$arrAlt = $objDb->fetchAssociative('SELECT * FROM tl_fernschach_spieler WHERE id = ? FOR UPDATE', array($intFrueher));

		if (!$arrAlt || $intFrueher === $intId)
		{
			throw new \RuntimeException('Das gewählte frühere Mitglied (ID '.$intFrueher.') gibt es nicht.');
		}

		if ('' === trim((string) $arrAlt['memberId']))
		{
			throw new \RuntimeException('Der frühere Datensatz (ID '.$intFrueher.') hat keine Mitgliedsnummer. Bitte dort zuerst die alte Nummer eintragen oder im Antrag kein früheres Mitglied wählen.');
		}

		$strNamen = implode(' und ', array_column($arrZustimmungen, 'name'));
		$arrNeu = array();

		// Was der Antragsteller angegeben hat, ist der neueste Stand
		foreach (array('nachname', 'vorname', 'strasse', 'plz', 'ort', 'telefon1', 'email1', 'memberInternationalId') as $strFeld)
		{
			if ('' !== trim((string) $arrAntrag[$strFeld]) && $arrAntrag[$strFeld] !== $arrAlt[$strFeld])
			{
				$arrNeu[$strFeld] = $arrAntrag[$strFeld];
			}
		}

		if (!(int) $arrAlt['birthday'] && (int) $arrAntrag['birthday'])
		{
			$arrNeu['birthday'] = $arrAntrag['birthday'];
		}

		$strProtokollAlt = Antraege::protokollzeile('Rückkehrer: Antrag aus Datensatz ID '.$intId.' übernommen, Mitgliedsnummer '.$arrAlt['memberId'].' bleibt'.($arrNeu ? '; aktualisiert: '.implode(', ', array_keys($arrNeu)) : ''));

		if ('1' === (string) $arrAlt['sepaBeitrag'] || '' !== (string) $arrAlt['sepaBeitragDatum'])
		{
			$strDatum = ctype_digit((string) $arrAlt['sepaBeitragDatum']) ? date('d.m.Y', (int) $arrAlt['sepaBeitragDatum']) : 'unbekannt';
			$strProtokollAlt .= Antraege::protokollzeile('Altes SEPA-Mandat Beitrag (Unterschrift vom '.$strDatum.') erloschen; für den Einzug gilt das neue Mandat');
			$arrNeu['sepaBeitrag'] = '';
			$arrNeu['sepaBeitragDatum'] = '';
		}

		$strProtokollAlt .= Antraege::protokollzeile('Status: '.Antraege::statusname((string) $arrAlt['antragStatus']).' → '.Antraege::statusname(Antraege::ZUGESTIMMT).' ('.$strNamen.')');

		$arrNeu += array
		(
			'tstamp'             => time(),
			// Veröffentlicht wird erst bei der Aufnahme; archiviert darf der Datensatz
			// nicht bleiben, sonst fehlt er in der Spielerliste
			'archived'           => '',
			'antragStatus'       => Antraege::ZUGESTIMMT,
			'antragDatum'        => $arrAntrag['antragDatum'],
			'antragZustimmungen' => serialize($arrZustimmungen),
			'antragBeitritt'     => $arrAntrag['antragBeitritt'],
			'antragBeitrag'      => $arrAntrag['antragBeitrag'],
			'antragVertreter'    => $arrAntrag['antragVertreter'],
			'antragFrueher'      => 0,
			'antragAufnahme'     => 0,
			'antragZugang'       => 0,
			'antragProtokoll'    => (string) $arrAlt['antragProtokoll'].(string) $arrAntrag['antragProtokoll'].$strProtokoll.$strProtokollAlt,
			'info_beitritt'      => trim(trim((string) $arrAlt['info_beitritt'])."\n\n".trim((string) $arrAntrag['info_beitritt'])),
		);

		$objDb->update('tl_fernschach_spieler', $arrNeu, array('id' => $intFrueher));

		$objDb->update('tl_fernschach_spieler', array
		(
			'tstamp'          => time(),
			'archived'        => '1',
			'published'       => '',
			'antragStatus'    => Antraege::UEBERNOMMEN,
			'antragProtokoll' => (string) $arrAntrag['antragProtokoll'].$strProtokoll.Antraege::protokollzeile('Übernommen in den früheren Datensatz ID '.$intFrueher.' (Mitgliedsnummer '.$arrAlt['memberId'].'); dieser Datensatz ist archiviert'),
		), array('id' => $intId));

		Scope::log('[Fernschach-Verwaltung] Rückkehrer: Antrag ID '.$intId.' in Datensatz ID '.$intFrueher.' übernommen ('.$strNamen.')', __METHOD__, ContaoContext::GENERAL);

		return self::ergebnis(array('Der Vorstand hat zugestimmt ('.$strNamen.'). Rückkehrer: Der Antrag steht jetzt im früheren Datensatz mit der alten Mitgliedsnummer '.$arrAlt['memberId'].', der Antrag selbst ist archiviert. Das alte SEPA-Mandat ist erloschen; es fehlt das neue.'), array(), $intFrueher);
	}

	/**
	 * Nimmt einen Antrag auf, wenn das SEPA-Mandat vorliegt.
	 *
	 * In einer Transaktion, mit gesperrtem Datensatz:
	 * - Zeitraum der Mitgliedschaft ab dem Beitrittsdatum,
	 * - SEPA-Mandat Beitrag eingeschaltet,
	 * - erste Beitragsrechnung im Beitragskonto, sofern es für das Jahr noch
	 *   keine gibt (je Mitglied und Jahr genau eine),
	 * - Status „Aufgenommen“ mit Datum.
	 * Danach, außerhalb der Transaktion, die E-Mails (@see nachholen()).
	 *
	 * Vorher geprüft: Status „Vorstand hat zugestimmt“, Mitgliedsnummer,
	 * Beitrittsdatum, Kontoinhaber, gültige IBAN und Datum des Mandats.
	 *
	 * @param int    $intId   ID des Spielers
	 * @param string $strName Name des Benutzers für das Protokoll
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen
	 *
	 * @throws \Throwable Wenn die Datenbank scheitert; dann ist nichts gespeichert
	 */
	public static function aufnehmen(int $intId, string $strName): array
	{
		$objDb = self::verbindung();
		$objDb->beginTransaction();

		try
		{
			$arrSpieler = $objDb->fetchAssociative('SELECT * FROM tl_fernschach_spieler WHERE id = ? FOR UPDATE', array($intId));
			$arrMaengel = $arrSpieler ? self::maengelAufnahme($arrSpieler) : array('Den Datensatz gibt es nicht.');

			if ($arrMaengel)
			{
				$objDb->rollBack();

				return self::ergebnis(array(), $arrMaengel);
			}

			$intBeitritt = self::tag((int) $arrSpieler['antragBeitritt']);
			$intJahr = intdiv($intBeitritt, 10000);
			$arrBeitraege = self::jahresbeitraege();
			$intCent = self::ersterBeitrag($intBeitritt, (string) $arrSpieler['antragBeitrag'], $arrBeitraege['erwachsen'], $arrBeitraege['ermaessigt']);
			$strNummer = Beitragsrechnung::nummer($intJahr, (string) $arrSpieler['memberId']);
			$strProtokoll = '';

			// Mitgliedschaft ab dem Beitrittsdatum, sofern sie nicht schon eingetragen ist
			$arrMitgliedschaften = StringUtil::deserialize($arrSpieler['memberships'], true);
			$blnVorhanden = false;

			foreach ($arrMitgliedschaften as $arrZeitraum)
			{
				if (Helper::mitgliedschaftsdatum($arrZeitraum['from'] ?? 0) === $intBeitritt)
				{
					$blnVorhanden = true;
				}
			}

			if (!$blnVorhanden)
			{
				$arrMitgliedschaften[] = array('from' => (string) $intBeitritt, 'to' => '', 'status' => '');
				$strProtokoll .= Antraege::protokollzeile('Mitgliedschaft ab '.date('d.m.Y', (int) $arrSpieler['antragBeitritt']).' eingetragen');
			}

			// Erste Beitragsrechnung: je Mitglied und Jahr genau eine
			$blnRechnung = !self::rechnungVorhanden($objDb, $intId, $intJahr);

			if ($blnRechnung)
			{
				$objDb->insert('tl_fernschach_spieler_konto_beitrag', array
				(
					'pid'              => $intId,
					'tstamp'           => time(),
					'betrag'           => number_format($intCent / 100, 2, '.', ''),
					'typ'              => 's',
					'datum'            => (int) $arrSpieler['antragBeitritt'],
					'kategorie'        => 'b',
					'verwendungszweck' => Beitragsrechnung::zweck($intJahr),
					'comment'          => 'Erste Beitragsrechnung '.$strNummer.' vom '.date('d.m.Y'),
					'published'        => '1',
				));
				$strProtokoll .= Antraege::protokollzeile('Erste Beitragsrechnung '.$strNummer.' über '.Platzhalter::euro($intCent).' Euro gebucht');
			}
			else
			{
				$strProtokoll .= Antraege::protokollzeile('Keine erste Beitragsrechnung gebucht: Für '.$intJahr.' ist schon eine gebucht');
			}

			$strProtokoll .= Antraege::protokollzeile('SEPA-Mandat Beitrag eingeschaltet (Unterschrift vom '.date('d.m.Y', (int) $arrSpieler['sepaBeitragDatum']).')');
			$strProtokoll .= Antraege::protokollzeile('Status: '.Antraege::statusname(Antraege::ZUGESTIMMT).' → '.Antraege::statusname(Antraege::AUFGENOMMEN).' ('.$strName.')');

			$objDb->executeStatement("UPDATE tl_fernschach_spieler SET memberships = ?, sepaBeitrag = '1', published = '1', archived = '', antragStatus = ?, antragAufnahme = ?, antragProtokoll = CONCAT(IFNULL(antragProtokoll, ''), ?), tstamp = ? WHERE id = ?", array(serialize($arrMitgliedschaften), Antraege::AUFGENOMMEN, time(), $strProtokoll, time(), $intId));
			$objDb->commit();
		}
		catch (\Throwable $objFehler)
		{
			if ($objDb->isTransactionActive())
			{
				$objDb->rollBack();
			}

			throw $objFehler;
		}

		Scope::log('[Fernschach-Verwaltung] Antrag ID '.$intId.' aufgenommen (Mitgliedsnummer '.$arrSpieler['memberId'].', '.$strName.')', __METHOD__, ContaoContext::GENERAL);

		$arrErledigt = array('Aufgenommen: Mitgliedsnummer '.$arrSpieler['memberId'].', Mitglied ab '.date('d.m.Y', (int) $arrSpieler['antragBeitritt']).($blnRechnung ? ', erste Beitragsrechnung über '.Platzhalter::euro($intCent).' Euro gebucht.' : '; für '.$intJahr.' war schon eine Beitragsrechnung gebucht, es kam keine zweite dazu.'));
		$arrFehler = array();

		// Die E-Mails gehen erst nach dem Speichern hinaus. Scheitert eine, bleibt die Aufnahme bestehen.
		foreach (array_keys(self::NACHHOLEN) as $strAktion)
		{
			$arrTeil = self::nachholen($intId, $strAktion, true);
			$arrErledigt = array_merge($arrErledigt, $arrTeil['erledigt']);
			$arrFehler = array_merge($arrFehler, $arrTeil['fehler']);
		}

		return self::ergebnis($arrErledigt, $arrFehler);
	}

	/**
	 * Sucht, was für die Aufnahme noch fehlt.
	 *
	 * @param array<string, mixed> $arrSpieler Der Datensatz
	 *
	 * @return list<string> Die Mängel; leer, wenn aufgenommen werden kann
	 */
	public static function maengelAufnahme(array $arrSpieler): array
	{
		if (Antraege::AUFGENOMMEN === (string) $arrSpieler['antragStatus'])
		{
			return array('Der Antrag ist schon aufgenommen; es wird nichts doppelt angelegt.');
		}

		if (Antraege::ZUGESTIMMT !== (string) $arrSpieler['antragStatus'])
		{
			return array('Aufnehmen lässt sich nur ein Antrag, dem der Vorstand zugestimmt hat.');
		}

		$arrMaengel = array();

		if ('' === trim((string) $arrSpieler['memberId']))
		{
			$arrMaengel[] = 'Es fehlt die Mitgliedsnummer.';
		}

		if ((int) $arrSpieler['antragBeitritt'] <= 0)
		{
			$arrMaengel[] = 'Es fehlt das Beitrittsdatum („Beitritt zum“).';
		}

		if ('' === trim((string) $arrSpieler['inhaber']))
		{
			$arrMaengel[] = 'Es fehlt der Kontoinhaber (Abschnitt Bankverbindung).';
		}

		if (!Zeichen::ibanGueltig(Zeichen::iban((string) $arrSpieler['iban'])))
		{
			$arrMaengel[] = '' === trim((string) $arrSpieler['iban']) ? 'Es fehlt die IBAN (Abschnitt Bankverbindung).' : 'Die IBAN ist nicht gültig (Prüfziffer oder Länge stimmen nicht).';
		}

		if (!ctype_digit((string) $arrSpieler['sepaBeitragDatum']) || (int) $arrSpieler['sepaBeitragDatum'] <= 0)
		{
			$arrMaengel[] = 'Es fehlt das Datum der Unterschrift unter dem SEPA-Mandat (Abschnitt SEPA-Mandat Beitrag).';
		}

		return $arrMaengel;
	}

	/**
	 * Verschickt eine der E-Mails nach der Aufnahme, auch von Hand ein zweites Mal.
	 *
	 * - text7:  erste Beitragsrechnung nach der freigegebenen Vorlage Text 7
	 *           des Beitragsjahres
	 * - iccf:   Wegbeschreibung ICCF nach der neuesten freigegebenen Vorlage,
	 *           nur wenn keine ICCF-ID eingetragen ist
	 * - zugang: Zugang zum internen Bereich anlegen oder freischalten und den
	 *           Link zum Festlegen des Passworts schicken
	 * - td:     Nachricht an den Turnierdirektor
	 *
	 * Jeder Versand steht im Protokoll des Antrags.
	 *
	 * @param int    $intId          ID des Spielers
	 * @param string $strAktion      Schlüssel aus NACHHOLEN
	 * @param bool   $blnAutomatisch true beim automatischen Versand nach der Aufnahme:
	 *                               Dann bleibt die Wegbeschreibung ICCF bei
	 *                               eingetragener ICCF-ID stillschweigend aus
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen
	 */
	public static function nachholen(int $intId, string $strAktion, bool $blnAutomatisch = false): array
	{
		$arrSpieler = Database::getInstance()->prepare('SELECT * FROM tl_fernschach_spieler WHERE id = ?')->execute($intId)->fetchAssoc();

		if (!$arrSpieler || Antraege::AUFGENOMMEN !== (string) $arrSpieler['antragStatus'])
		{
			return self::ergebnis(array(), array('Die E-Mails nach der Aufnahme gibt es erst, wenn der Antrag aufgenommen ist.'));
		}

		switch ($strAktion)
		{
			case 'text7':
				return self::schreiben($arrSpieler, Empfaenger::ERSTE, 'erste Beitragsrechnung (Text 7)');

			case 'iccf':
				if ('' !== trim((string) $arrSpieler['memberInternationalId']))
				{
					return $blnAutomatisch ? self::ergebnis() : self::ergebnis(array(), array('Es ist eine ICCF-ID eingetragen; die Wegbeschreibung ICCF ist nicht nötig.'));
				}

				return self::schreiben($arrSpieler, Empfaenger::ICCF, 'Wegbeschreibung ICCF');

			case 'zugang':
				return self::zugang($arrSpieler);

			case 'td':
				return self::meldeTurnierdirektor($arrSpieler, 'aufgenommen');
		}

		return self::ergebnis();
	}

	/**
	 * Verschickt ein automatisches Schreiben nach einer Vorlage der Serienschreiben.
	 *
	 * Genommen wird die neueste Vorlage mit der Regel, bei Text 7 die des
	 * Beitragsjahres. Sie muss freigegeben sein, also seit der letzten
	 * Änderung eine Test-E-Mail bekommen haben. Das Schreiben steht danach in
	 * den E-Mails des Spielers; Text 1 und 2 überspringen später jeden, der die
	 * erste Rechnung für ihr Jahr schon bekommen hat.
	 *
	 * @param array<string, mixed> $arrSpieler Der Spieler
	 * @param string               $strRegel   Empfaenger::ERSTE oder Empfaenger::ICCF
	 * @param string               $strTitel   Bezeichnung für Meldung und Protokoll
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen
	 */
	private static function schreiben(array $arrSpieler, string $strRegel, string $strTitel): array
	{
		$intId = (int) $arrSpieler['id'];
		$intBeitritt = self::tag((int) $arrSpieler['antragBeitritt']);
		$intJahr = intdiv($intBeitritt, 10000);
		$objDb = Database::getInstance();

		$arrVorlage = Empfaenger::ERSTE === $strRegel
			? $objDb->prepare('SELECT * FROM tl_fernschach_schreiben WHERE regel = ? AND beitragsjahr = ? ORDER BY id DESC')->limit(1)->execute($strRegel, $intJahr)->fetchAssoc()
			: $objDb->prepare('SELECT * FROM tl_fernschach_schreiben WHERE regel = ? ORDER BY beitragsjahr DESC, id DESC')->limit(1)->execute($strRegel)->fetchAssoc();

		if (!$arrVorlage)
		{
			return self::nichtVerschickt($intId, $strTitel, 'Es gibt keine Vorlage „'.Empfaenger::REGELN[$strRegel].'“'.(Empfaenger::ERSTE === $strRegel ? ' für '.$intJahr : '').'. Bitte unter Serienschreiben anlegen, Test-E-Mail schicken und hier nachholen.');
		}

		if ((int) $arrVorlage['testversand'] <= 0)
		{
			return self::nichtVerschickt($intId, $strTitel, 'Die Vorlage „'.StringUtil::decodeEntities((string) $arrVorlage['name']).'“ ist nicht freigegeben. Bitte unter Serienschreiben die Test-E-Mail schicken und hier nachholen.');
		}

		$strAn = self::emailAdresse($arrSpieler);

		if ('' === $strAn)
		{
			return self::nichtVerschickt($intId, $strTitel, 'Beim Mitglied ist keine gültige E-Mail-Adresse eingetragen; bitte per Post schicken.');
		}

		$arrBeitraege = self::jahresbeitraege();
		$arrSpieler['beginn'] = $intBeitritt;
		$arrRechnung = Beitragsrechnung::betraege($intJahr)[$intId] ?? array('cent' => self::ersterBeitrag($intBeitritt, (string) $arrSpieler['antragBeitrag'], $arrBeitraege['erwachsen'], $arrBeitraege['ermaessigt']));

		$arrEmpfaenger = array
		(
			'spieler'     => $arrSpieler,
			'beitragCent' => (int) $arrRechnung['cent'],
			'rechnung'    => array
			(
				'nummer'   => Beitragsrechnung::nummer($intJahr, (string) $arrSpieler['memberId']),
				'datum'    => (int) $arrSpieler['antragAufnahme'] ?: time(),
				'beitritt' => (int) $arrSpieler['antragBeitritt'],
			),
		);

		$arrNachricht = Versand::nachricht($arrVorlage, $arrEmpfaenger, Versand::einstellungen());
		$strFehler = Versand::sende($arrVorlage, $arrNachricht, $strAn);
		Versand::protokolliere((int) $arrVorlage['id'], $intId, $arrNachricht, $strAn, $strFehler);

		if ('' !== $strFehler)
		{
			return self::nichtVerschickt($intId, $strTitel, $strFehler);
		}

		Antraege::protokolliere($intId, ucfirst($strTitel).' an '.$strAn.' verschickt');

		return self::ergebnis(array(ucfirst($strTitel).' an '.$strAn.' verschickt.'));
	}

	/**
	 * Legt den Zugang zum internen Bereich an und schickt den Link zum Festlegen des Passworts.
	 *
	 * Gibt es schon ein Frontend-Mitglied zu diesem Spieler oder mit dieser
	 * E-Mail-Adresse (Rückkehrer, frühere Registrierung), wird es freigeschaltet
	 * und weiterverwendet; sonst entsteht eines mit der Mitgliedsnummer als
	 * Benutzername. Beide Male kommt die Gruppe der BdF-Mitglieder dazu
	 * (@see Helper::mitgliedergruppen()).
	 *
	 * Ein Passwort geht nie per E-Mail hinaus. Der Link führt auf die Seite mit
	 * dem Modul „Passwort vergessen“ aus den Einstellungen und trägt ein
	 * Einmal-Token des Contao-Kerns, das 24 Stunden gilt. Ist es abgelaufen,
	 * fordert das Mitglied dort selbst einen neuen Link an, oder der Präsident
	 * schickt ihn über „Link für den Zugang senden“ noch einmal.
	 *
	 * @param array<string, mixed> $arrSpieler Der Spieler
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen
	 */
	private static function zugang(array $arrSpieler): array
	{
		$intId = (int) $arrSpieler['id'];
		$strAn = self::emailAdresse($arrSpieler);
		$objSeite = PageModel::findByPk((int) Config::get('fernschach_zugangSeite'));

		if ('' === $strAn)
		{
			return self::nichtVerschickt($intId, 'Link für den Zugang', 'Beim Mitglied ist keine gültige E-Mail-Adresse eingetragen.');
		}

		if (null === $objSeite)
		{
			return self::nichtVerschickt($intId, 'Link für den Zugang', 'In den Einstellungen (Fernschach-Verwaltung) ist keine Seite zum Festlegen des Passworts gewählt.');
		}

		$objDb = Database::getInstance();
		$arrMitglied = $objDb->prepare('SELECT * FROM tl_member WHERE fernschach_memberId = ? OR email = ? ORDER BY fernschach_memberId = ? DESC, id')->limit(1)->execute($intId, $strAn, $intId)->fetchAssoc();
		$strNummer = trim((string) $arrSpieler['memberId']);

		if ($arrMitglied)
		{
			$intMitglied = (int) $arrMitglied['id'];
			$strBenutzer = (string) $arrMitglied['username'];

			if ('' === $strBenutzer)
			{
				$strBenutzer = self::freierBenutzername($strNummer, $strAn);
			}

			// disable ist in Contao 4.13 char(1) (frei = ''), in Contao 5 tinyint (frei = 0):
			// DEFAULT(disable) setzt in beiden Fassungen den Wert „nicht gesperrt“
			$objDb->prepare('UPDATE tl_member SET disable = DEFAULT(disable) WHERE id = ?')->execute($intMitglied);
			$objDb->prepare('UPDATE tl_member %s WHERE id = ?')->set(array
			(
				'tstamp'              => time(),
				'login'               => '1',
				'username'            => $strBenutzer,
				'email'               => $strAn,
				'groups'              => Helper::mitgliedergruppen($arrMitglied['groups'], true),
				'fernschach_memberId' => $intId,
			))->execute($intMitglied);
		}
		else
		{
			$strBenutzer = self::freierBenutzername($strNummer, $strAn);
			$intMitglied = (int) $objDb->prepare('INSERT INTO tl_member %s')->set(array
			(
				'tstamp'              => time(),
				'dateAdded'           => time(),
				'firstname'           => (string) $arrSpieler['vorname'],
				'lastname'            => (string) $arrSpieler['nachname'],
				'email'               => $strAn,
				'username'            => $strBenutzer,
				'login'               => '1',
				'groups'              => Helper::mitgliedergruppen(null, true),
				'language'            => 'de',
				'fernschach_memberId' => $intId,
			))->execute()->insertId;
		}

		$objToken = System::getContainer()->get('contao.opt_in')->create('pw', $strAn, array('tl_member' => array($intMitglied)));
		$strLink = $objSeite->getAbsoluteUrl().'?token='.$objToken->getIdentifier();
		$strName = trim($arrSpieler['vorname'].' '.$arrSpieler['nachname']);
		$fnM = static function ($varWert): string { return StringUtil::specialchars((string) $varWert); };

		$strHtml = '<html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">'
			.'<p>'.$fnM(Platzhalter::anrede($arrSpieler)).',</p>'
			.'<p>Ihr Zugang zum internen Bereich der BdF-Homepage ist eingerichtet. Dort finden Sie Ihren Kontostand, melden sich zu Turnieren an und lesen die Mitteilungen des Vereins.</p>'
			.'<p><strong>Ihr Benutzername:</strong> '.$fnM($strBenutzer).'</p>'
			.'<p>Legen Sie Ihr Passwort über diesen Link fest; er gilt 24 Stunden:<br><a href="'.$fnM($strLink).'">'.$fnM($strLink).'</a></p>'
			.'<p>Ist der Link abgelaufen, fordern Sie auf derselben Seite mit Ihrem Benutzernamen und Ihrer E-Mail-Adresse einfach einen neuen an. Ein Passwort schicken wir nie per E-Mail.</p>'
			.(($strBlock = Versand::einstellungen()['absenderblock']) ? '<p>Mit freundlichen Grüßen<br>'.nl2br($fnM($strBlock)).'</p>' : '<p>Mit freundlichen Grüßen<br>Deutscher Fernschachbund e. V.</p>')
			.'</body></html>';

		$strFehler = Versand::sende(array(), array('betreff' => 'Ihr Zugang zum internen Bereich des BdF', 'html' => $strHtml, 'text' => Platzhalter::alsText($strHtml)), $strAn);

		if ('' !== $strFehler)
		{
			return self::nichtVerschickt($intId, 'Link für den Zugang', $strFehler);
		}

		Antraege::protokolliere($intId, 'Zugang „'.$strBenutzer.'“ freigeschaltet, Link zum Festlegen des Passworts an '.$strAn.' verschickt (24 Stunden gültig)');

		return self::ergebnis(array('Zugang „'.$strBenutzer.'“ freigeschaltet, Link zum Festlegen des Passworts an '.$strAn.' verschickt.'));
	}

	/**
	 * Sucht einen freien Benutzernamen für ein neues Frontend-Mitglied.
	 *
	 * Bevorzugt die Mitgliedsnummer — kurz und eindeutig —, ersatzweise die
	 * E-Mail-Adresse. Sind beide vergeben, wird eine Ziffer angehängt.
	 *
	 * @param string $strNummer Die Mitgliedsnummer
	 * @param string $strEmail  Die E-Mail-Adresse
	 *
	 * @return string Der freie Benutzername
	 */
	private static function freierBenutzername(string $strNummer, string $strEmail): string
	{
		$objDb = Database::getInstance();

		foreach (array($strNummer, $strEmail) as $strName)
		{
			if ('' !== $strName && !$objDb->prepare('SELECT id FROM tl_member WHERE username = ?')->execute($strName)->numRows)
			{
				return $strName;
			}
		}

		for ($i = 2; ; ++$i)
		{
			if (!$objDb->prepare('SELECT id FROM tl_member WHERE username = ?')->execute($strNummer.'-'.$i)->numRows)
			{
				return $strNummer.'-'.$i;
			}
		}
	}

	/**
	 * Benachrichtigt den Turnierdirektor über ein neues Mitglied oder einen genutzten Zugang.
	 *
	 * Darin stehen nur, was er für den Spielbetrieb braucht: Name,
	 * Mitgliedsnummer, Beginn der Mitgliedschaft, ICCF-ID und der Link ins
	 * Backend. Keine Bank- oder Geburtsdaten.
	 *
	 * @param array<string, mixed> $arrSpieler Der Spieler
	 * @param string               $strAnlass  „aufgenommen“ oder „zugang“ (erste Anmeldung)
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Meldungen
	 */
	public static function meldeTurnierdirektor(array $arrSpieler, string $strAnlass): array
	{
		$intId = (int) $arrSpieler['id'];
		$strAn = trim(StringUtil::decodeEntities((string) Config::get('fernschach_turnierdirektorEmail')));
		$strTitel = 'zugang' === $strAnlass ? 'Meldung „kann jetzt Turniere spielen“ an den Turnierdirektor' : 'Nachricht an den Turnierdirektor';

		if (!Validator::isEmail($strAn))
		{
			return self::nichtVerschickt($intId, $strTitel, 'In den Einstellungen (Fernschach-Verwaltung) ist keine gültige E-Mail-Adresse des Turnierdirektors eingetragen.');
		}

		$fnM = static function ($varWert): string { return StringUtil::specialchars((string) $varWert); };
		$strName = trim($arrSpieler['vorname'].' '.$arrSpieler['nachname']);
		$strTd = trim((string) Config::get('fernschach_turnierdirektorName'));
		$strIccf = trim((string) $arrSpieler['memberInternationalId']);

		if ('zugang' === $strAnlass)
		{
			$strBetreff = 'Kann jetzt Turniere spielen: '.$strName.' ('.$arrSpieler['memberId'].')';
			$strKern = '<p>'.$fnM($strName).' hat sich zum ersten Mal im internen Bereich angemeldet und kann jetzt Turniere spielen.</p>';
		}
		else
		{
			$strBetreff = 'Neues Mitglied: '.$strName.' ('.$arrSpieler['memberId'].')';
			$strKern = '<p>der BdF hat ein neues Mitglied aufgenommen:</p><ul>'
				.'<li>Name: <b>'.$fnM($strName).'</b></li>'
				.'<li>Mitgliedsnummer: <b>'.$fnM($arrSpieler['memberId']).'</b></li>'
				.'<li>Mitglied ab: <b>'.((int) $arrSpieler['antragBeitritt'] > 0 ? date('d.m.Y', (int) $arrSpieler['antragBeitritt']) : 'unbekannt').'</b></li>'
				.'<li>ICCF-ID: <b>'.('' !== $strIccf ? $fnM($strIccf) : 'keine angegeben, Wegbeschreibung ICCF geht an das Mitglied').'</b></li>'
				.'</ul><p>Spielen kann es, sobald es sich zum ersten Mal im internen Bereich angemeldet hat; auch das meldet Contao.</p>';
		}

		$strHtml = '<html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">'
			.'<p>Hallo'.('' !== $strTd ? ' '.$fnM($strTd) : '').',</p>'.$strKern
			.'<p><a href="'.$fnM(Antraege::adresse($intId, true)).'">In Contao öffnen</a></p>'
			.'<p style="color:#666"><i>Diese E-Mail wurde automatisch erstellt.</i></p></body></html>';

		$strFehler = Versand::sende(array(), array('betreff' => $strBetreff, 'html' => $strHtml, 'text' => Platzhalter::alsText($strHtml)), $strAn);

		if ('' !== $strFehler)
		{
			return self::nichtVerschickt($intId, $strTitel, $strFehler);
		}

		Antraege::protokolliere($intId, $strTitel.' ('.$strAn.') verschickt');

		return self::ergebnis(array($strTitel.' verschickt.'));
	}

	/**
	 * Meldet dem Turnierdirektor, wer seinen Zugang zum ersten Mal genutzt hat (Teil des täglichen Cronjobs).
	 *
	 * Gesucht werden aufgenommene Mitglieder, für die noch keine erste
	 * Anmeldung festgehalten ist, deren Frontend-Mitglied sich aber schon
	 * angemeldet hat. Die erste Anmeldung wird festgehalten, damit die Meldung
	 * nur einmal kommt — auch wenn sie scheitert; das steht dann im Protokoll.
	 *
	 * @return int Wie viele Mitglieder gemeldet wurden
	 */
	public static function zugaengePruefen(): int
	{
		$objDb = Database::getInstance();
		$arrZeilen = $objDb->prepare("SELECT s.*, GREATEST(m.lastLogin, m.currentLogin) AS anmeldung FROM tl_fernschach_spieler s JOIN tl_member m ON m.fernschach_memberId = s.id WHERE s.antragStatus = ? AND s.antragZugang = 0 AND (m.lastLogin > 0 OR m.currentLogin > 0)")
		                   ->execute(Antraege::AUFGENOMMEN)
		                   ->fetchAllAssoc();
		$intGemeldet = 0;

		foreach ($arrZeilen as $arrSpieler)
		{
			$objDb->prepare('UPDATE tl_fernschach_spieler SET antragZugang = ? WHERE id = ? AND antragZugang = 0')->execute((int) $arrSpieler['anmeldung'] ?: time(), $arrSpieler['id']);
			Antraege::protokolliere((int) $arrSpieler['id'], 'Zugang erstmals genutzt (Anmeldung am '.date('d.m.Y H:i', (int) $arrSpieler['anmeldung'] ?: time()).')');

			if (!self::meldeTurnierdirektor($arrSpieler, 'zugang')['fehler'])
			{
				++$intGemeldet;
			}
		}

		return $intGemeldet;
	}

	/**
	 * Liefert die Datensätze, die als früheres Mitglied in Frage kommen (options_callback am Feld antragFrueher).
	 *
	 * Gesucht wird wie im Auftrag verlangt über Name und Geburtsdatum, über die
	 * E-Mail-Adresse und über die Mitgliedsnummer, die der Antragsteller selbst
	 * angegeben hat. Treffer müssen eine Mitgliedsnummer haben; der Antrag
	 * selbst und archivierte Anträge zählen nicht.
	 *
	 * @param DataContainer|null $dc Der Antrag
	 *
	 * @return array<int, string> ID => „Nachname, Vorname (Nr. 12345, geb. 01.02.1960)“
	 */
	public function kandidaten(?DataContainer $dc = null): array
	{
		if (null === $dc || !$dc->id)
		{
			return array();
		}

		$arrAntrag = Database::getInstance()->prepare('SELECT * FROM tl_fernschach_spieler WHERE id = ?')->execute($dc->id)->fetchAssoc();

		if (!$arrAntrag)
		{
			return array();
		}

		$arrOptionen = array();

		foreach (self::frueheMitglieder($arrAntrag) as $arrTreffer)
		{
			$arrOptionen[(int) $arrTreffer['id']] = $arrTreffer['nachname'].', '.$arrTreffer['vorname'].' (Nr. '.$arrTreffer['memberId'].((int) $arrTreffer['birthday'] ? ', geb. '.self::datumAus((int) $arrTreffer['birthday']) : '').')';
		}

		// Ein schon gewählter Datensatz bleibt wählbar, auch wenn er nicht mehr passt
		if ((int) $arrAntrag['antragFrueher'] > 0 && !isset($arrOptionen[(int) $arrAntrag['antragFrueher']]))
		{
			$arrAlt = Database::getInstance()->prepare('SELECT id, nachname, vorname, memberId FROM tl_fernschach_spieler WHERE id = ?')->execute($arrAntrag['antragFrueher'])->fetchAssoc();

			if ($arrAlt)
			{
				$arrOptionen[(int) $arrAlt['id']] = $arrAlt['nachname'].', '.$arrAlt['vorname'].' (Nr. '.$arrAlt['memberId'].')';
			}
		}

		return $arrOptionen;
	}

	/**
	 * Sucht frühere Mitglieder, die zu einem Antrag passen.
	 *
	 * @param array<string, mixed> $arrAntrag Der Antrag mit nachname, vorname, birthday, email1 und info_beitritt
	 *
	 * @return list<array<string, mixed>> Die Treffer mit id, memberId, nachname, vorname und birthday
	 */
	public static function frueheMitglieder(array $arrAntrag): array
	{
		$arrBedingungen = array();
		$arrWerte = array();

		if ((int) $arrAntrag['birthday'] > 0)
		{
			$arrBedingungen[] = '(nachname = ? AND vorname = ? AND birthday = ?)';
			array_push($arrWerte, $arrAntrag['nachname'], $arrAntrag['vorname'], $arrAntrag['birthday']);
		}

		if ('' !== trim((string) $arrAntrag['email1']))
		{
			$arrBedingungen[] = '(email1 = ? OR email2 = ?)';
			array_push($arrWerte, $arrAntrag['email1'], $arrAntrag['email1']);
		}

		// Die Nummer, die der Antragsteller selbst angegeben hat, steht im Fließtext
		if (preg_match('/^Frühere Mitgliedsnummer: *(\d+)/mu', (string) $arrAntrag['info_beitritt'], $arrTreffer))
		{
			$arrBedingungen[] = 'memberId = ?';
			$arrWerte[] = $arrTreffer[1];
		}

		if (!$arrBedingungen)
		{
			return array();
		}

		$arrWerte[] = $arrAntrag['id'];

		return Database::getInstance()->prepare("SELECT id, memberId, nachname, vorname, birthday FROM tl_fernschach_spieler WHERE (".implode(' OR ', $arrBedingungen).") AND id != ? AND memberId != '' ORDER BY nachname, vorname, id")
		                                ->execute(...$arrWerte)
		                                ->fetchAllAssoc();
	}

	/**
	 * Zeigt das gewählte frühere Mitglied mit offenen Beträgen.
	 *
	 * Der Auftrag verlangt, dass der Präsident offene Beträge eines Rückkehrers
	 * sieht, bevor er zustimmt.
	 *
	 * @param int $intFrueher ID des früheren Datensatzes
	 *
	 * @return string Eine Zeile HTML
	 */
	private static function frueheresMitglied(int $intFrueher): string
	{
		$arrAlt = Database::getInstance()->prepare('SELECT id, memberId, nachname, vorname, memberships FROM tl_fernschach_spieler WHERE id = ?')->execute($intFrueher)->fetchAssoc();

		if (!$arrAlt)
		{
			return '<span class="tl_red">Das gewählte frühere Mitglied (ID '.$intFrueher.') gibt es nicht.</span>';
		}

		$arrSalden = Helper::getSaldo($intFrueher, 'beitrag', '', false);
		$fltSaldo = (float) ($arrSalden ? end($arrSalden) : 0);
		$intEnde = (int) Helper::Mitgliedschaft($arrAlt['memberships'], 2);

		return '<strong>Rückkehrer:</strong> '.StringUtil::specialchars($arrAlt['nachname'].', '.$arrAlt['vorname']).' (Nr. '.StringUtil::specialchars((string) $arrAlt['memberId']).($intEnde ? ', Mitglied bis '.self::datumAus($intEnde) : '').'). Beitragskonto: '
			.($fltSaldo < 0 ? '<span class="tl_red"><strong>'.Platzhalter::euro((int) round($fltSaldo * 100)).' Euro offen</strong></span>' : Platzhalter::euro((int) round($fltSaldo * 100)).' Euro')
			.'. Mit der zweiten Zustimmung wird der Antrag in diesen Datensatz übernommen; Nummer und Konto bleiben.';
	}

	/**
	 * Prüft, ob der angemeldete Benutzer Anträge entscheiden darf.
	 *
	 * @return bool true für Administratoren und Benutzer mit dem Recht „antrag“ im Modul Spieler
	 */
	public static function darfEntscheiden(): bool
	{
		$objBenutzer = BackendUser::getInstance();

		return $objBenutzer instanceof BackendUser && ($objBenutzer->isAdmin || $objBenutzer->hasAccess('antrag', 'fernschach_spieler'));
	}

	/**
	 * Liest die Zustimmungen aus dem Datensatz.
	 *
	 * @param mixed $varWert Inhalt von antragZustimmungen (serialisiert oder leer)
	 *
	 * @return array<int, array{benutzer: int, name: string, zeit: int}> Je Benutzer-ID eine Zustimmung
	 */
	public static function zustimmungen($varWert): array
	{
		$arrZustimmungen = array();

		foreach (StringUtil::deserialize($varWert, true) as $arrZustimmung)
		{
			if (\is_array($arrZustimmung) && isset($arrZustimmung['benutzer']))
			{
				$arrZustimmungen[(int) $arrZustimmung['benutzer']] = array
				(
					'benutzer' => (int) $arrZustimmung['benutzer'],
					'name'     => (string) ($arrZustimmung['name'] ?? ''),
					'zeit'     => (int) ($arrZustimmung['zeit'] ?? 0),
				);
			}
		}

		return $arrZustimmungen;
	}

	/**
	 * Prüft innerhalb der Transaktion, ob es für ein Jahr schon eine Beitragsrechnung gibt.
	 *
	 * Wie Beitragsrechnung::vorhanden(), aber über dieselbe Verbindung und
	 * damit innerhalb der laufenden Transaktion.
	 *
	 * @param Connection $objDb   Die Verbindung
	 * @param int        $intId   ID des Spielers
	 * @param int        $intJahr Das Beitragsjahr
	 *
	 * @return bool true, wenn schon eine gebucht ist
	 */
	private static function rechnungVorhanden(Connection $objDb, int $intId, int $intJahr): bool
	{
		$arrZeilen = $objDb->fetchAllAssociative("SELECT pid, betrag, verwendungszweck FROM tl_fernschach_spieler_konto_beitrag WHERE pid = ? AND typ = 's' AND published = '1' AND verwendungszweck LIKE ?", array($intId, '%'.$intJahr.'%'));

		return array() !== Beitragsrechnung::sammle($arrZeilen, $intJahr);
	}

	/**
	 * Hält eine gescheiterte E-Mail im Protokoll fest und baut die Meldung.
	 *
	 * @param int    $intId    ID des Spielers
	 * @param string $strTitel Was verschickt werden sollte
	 * @param string $strGrund Warum es nicht ging
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Die Meldung als Fehler
	 */
	private static function nichtVerschickt(int $intId, string $strTitel, string $strGrund): array
	{
		Antraege::protokolliere($intId, ucfirst($strTitel).' nicht verschickt: '.$strGrund);
		Scope::log('[Fernschach-Verwaltung] Antrag ID '.$intId.': '.ucfirst($strTitel).' nicht verschickt: '.$strGrund, __METHOD__, ContaoContext::ERROR);

		return self::ergebnis(array(), array(ucfirst($strTitel).' nicht verschickt: '.$strGrund));
	}

	/**
	 * Ermittelt die E-Mail-Adresse eines Spielers.
	 *
	 * @param array<string, mixed> $arrSpieler Mit email1 und email2
	 *
	 * @return string Die erste gültige Adresse; leer, wenn es keine gibt
	 */
	private static function emailAdresse(array $arrSpieler): string
	{
		foreach (array('email1', 'email2') as $strFeld)
		{
			$strAdresse = trim(StringUtil::decodeEntities((string) ($arrSpieler[$strFeld] ?? '')));

			if ('' !== $strAdresse && Validator::isEmail($strAdresse))
			{
				return $strAdresse;
			}
		}

		return '';
	}

	/**
	 * Schreibt ein Datum JJJJMMTT als TT.MM.JJJJ.
	 *
	 * @param int $intDatum Das Datum als JJJJMMTT
	 *
	 * @return string Etwa „01.07.2027“
	 */
	private static function datumAus(int $intDatum): string
	{
		return sprintf('%02d.%02d.%04d', $intDatum % 100, intdiv($intDatum % 10000, 100), intdiv($intDatum, 10000));
	}

	/**
	 * Liefert die Datenbankverbindung von Doctrine.
	 *
	 * Contao\Database benutzt dieselbe Verbindung; Abfragen über beide laufen
	 * also in derselben Transaktion.
	 *
	 * @return Connection Die Verbindung
	 */
	private static function verbindung(): Connection
	{
		return System::getContainer()->get('database_connection');
	}

	/**
	 * Fasst Meldungen zu einem Ergebnis zusammen.
	 *
	 * @param list<string> $arrErledigt Erfolgsmeldungen
	 * @param list<string> $arrFehler   Fehlermeldungen
	 * @param int          $intWeiter   ID des Datensatzes, an dem es weitergeht; 0 = derselbe
	 *
	 * @return array{erledigt: list<string>, fehler: list<string>, weiter: int} Das Ergebnis
	 */
	private static function ergebnis(array $arrErledigt = array(), array $arrFehler = array(), int $intWeiter = 0): array
	{
		return array('erledigt' => $arrErledigt, 'fehler' => $arrFehler, 'weiter' => $intWeiter);
	}
}
