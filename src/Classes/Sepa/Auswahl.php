<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Sepa;

use Contao\Database;
use Schachbulle\ContaoFernschachBundle\Classes\Helper;

/**
 * Wählt die Mitglieder aus, deren Beitrag oder Nenngeld per Lastschrift
 * eingezogen wird.
 *
 * In Frage kommt jeder Spieler mit dem Häkchen „SEPA-Mandat Beitrag“ bzw.
 * „SEPA-Mandat Nenngeld“, der weder archiviert noch verstorben ist. Beide
 * Mandate sind getrennt: eigenes Häkchen, eigenes Datum der Unterschrift,
 * eigenes Konto, eigene Mandatsreferenz (beim Nenngeld mit „-NG“). Wie viel
 * eingezogen wird, entscheidet der Schatzmeister beim Erstellen:
 *
 * - **Saldo des Beitragskontos** (Vorgabe): Eingezogen wird, was das
 *   Beitragskonto zum Stichtag als offen ausweist. Wer nichts schuldet, wird
 *   nicht belastet.
 * - **Fester Betrag:** Jedes Mitglied mit laufender Mitgliedschaft wird mit
 *   demselben Betrag belastet, gleich, was sein Beitragskonto sagt. Nur beim
 *   Beitrag: Nenngeld fällt je Turnier an, einen festen Betrag gibt es nicht.
 *
 * Wer nicht eingezogen werden kann, steht mit dem Grund auf der Liste der
 * übersprungenen Mitglieder: ohne BdF-Nummer keine Mandatsreferenz, ohne
 * gültige IBAN keine Lastschrift, ohne Datum der Mandatsunterschrift keine
 * gültige Datei.
 */
final class Auswahl
{
	/**
	 * Der offene Saldo des Beitragskontos wird eingezogen.
	 */
	public const SALDO = 'saldo';

	/**
	 * Ein fester Betrag wird eingezogen.
	 */
	public const FEST = 'fest';

	/**
	 * Eingezogen wird der Beitrag (Beitragskonto, Mandat „Beitrag“).
	 */
	public const BEITRAG = 'beitrag';

	/**
	 * Eingezogen wird das Nenngeld (Nenngeldkonto, Mandat „Nenngeld“).
	 */
	public const NENNGELD = 'nenngeld';

	/**
	 * Liest die Mitglieder mit SEPA-Mandat für Beitrag oder Nenngeld aus der
	 * Datenbank.
	 *
	 * Der Saldo des jeweiligen Kontos wird zum Stichtag gerechnet — dieselbe
	 * Rechnung wie in der Buchungsübersicht und im Spielerexport, ohne die
	 * Filter, die im Backend gerade gesetzt sind.
	 *
	 * @param string $strStichtag Stichtag des Saldos als TT.MM.JJJJ
	 * @param int    $intTag      Tag, an dem die Mitgliedschaft laufen muss, als JJJJMMTT (der Fälligkeitstag)
	 * @param string $strKonto    BEITRAG oder NENNGELD; alles andere gilt als BEITRAG
	 *
	 * @return array<int, array<string, mixed>> Je Mitglied die Angaben, die posten() erwartet
	 */
	public static function lies(string $strStichtag, int $intTag, string $strKonto = self::BEITRAG): array
	{
		// Spaltennamen stehen fest, nichts aus der Eingabe gelangt ins SQL
		$strKonto = self::NENNGELD === $strKonto ? self::NENNGELD : self::BEITRAG;
		$strMandat = self::NENNGELD === $strKonto ? 'sepaNenngeld' : 'sepaBeitrag';
		$arrZeilen = Database::getInstance()->execute("SELECT id, memberId, vorname, nachname, inhaber, iban, bic, ".$strMandat."Datum AS mandatsdatum, memberships, death FROM tl_fernschach_spieler WHERE ".$strMandat." = '1' AND archived = '' ORDER BY nachname, vorname, id")->fetchAllAssoc();
		$arrSpieler = array();

		foreach ($arrZeilen as $arrZeile)
		{
			// Ohne Sitzung: Die Filter der Buchungsansicht gelten hier nicht
			$arrSalden = Helper::getSaldo($arrZeile['id'], $strKonto, $strStichtag, false);
			$varSaldo = $arrSalden ? end($arrSalden) : 0;
			$intBeginn = (int) Helper::Mitgliedschaft($arrZeile['memberships'], 1);
			$intEnde = (int) Helper::Mitgliedschaft($arrZeile['memberships'], 2);

			$arrSpieler[] = array
			(
				'memberId'     => (string) $arrZeile['memberId'],
				'vorname'      => (string) $arrZeile['vorname'],
				'nachname'     => (string) $arrZeile['nachname'],
				'inhaber'      => (string) $arrZeile['inhaber'],
				'iban'         => (string) $arrZeile['iban'],
				'bic'          => (string) $arrZeile['bic'],
				// Contao speichert das Datum (rgxp date) als Zeitstempel
				'mandatsdatum' => $arrZeile['mandatsdatum'] ? (int) date('Ymd', (int) $arrZeile['mandatsdatum']) : 0,
				'verstorben'   => '1' === (string) $arrZeile['death'],
				'mitglied'     => $intBeginn > 0 && $intBeginn <= $intTag && (0 === $intEnde || $intEnde >= $intTag),
				'saldoCent'    => (int) round((float) $varSaldo * 100),
			);
		}

		return $arrSpieler;
	}

	/**
	 * Macht aus den Mitgliedern die Posten der Lastschriftdatei.
	 *
	 * @param array<int, array{memberId: string, vorname: string, nachname: string, inhaber: string, iban: string, bic: string, mandatsdatum: int, verstorben: bool, mitglied: bool, saldoCent: int}> $arrSpieler
	 *        Die Mitglieder mit SEPA-Mandat (@see lies()); das Mandatsdatum
	 *        als JJJJMMTT, 0 wenn keines eingetragen ist; der Saldo in Cent,
	 *        negativ heißt: Das Mitglied schuldet Beitrag bzw. Nenngeld
	 * @param array{modus: string, betragFest: int, ersatzdatum: int, faelligkeit: int, zweck: string, konto?: string} $arrVorgaben
	 *        Wie eingezogen wird: Modus SALDO oder FEST, der feste Betrag in
	 *        Cent, ein Ersatzdatum der Mandatsunterschrift für Mitglieder
	 *        ohne eingetragenes (0 = keins), der Fälligkeitstag als JJJJMMTT,
	 *        der Verwendungszweck und das Konto (BEITRAG, Vorgabe, oder
	 *        NENNGELD; bestimmt die Mandatsreferenz)
	 *
	 * @return array{posten: array<int, array{name: string, iban: string, bic: string, betrag: int, mandat: string, mandatsdatum: string, endToEnd: string, zweck: string, bdfNummer: string}>, uebersprungen: array<int, array{name: string, bdfNummer: string, grund: string}>, ohneBetrag: int, summe: int}
	 *         Die Posten für die Datei, die übersprungenen Mitglieder mit
	 *         Grund, die Zahl der Mitglieder ohne offenen Betrag und die
	 *         Summe in Cent
	 */
	public static function posten(array $arrSpieler, array $arrVorgaben): array
	{
		$arrPosten = array();
		$arrUebersprungen = array();
		$intOhneBetrag = 0;
		$intSumme = 0;
		$strZweck = Zeichen::text($arrVorgaben['zweck'], 140);
		$strZusatz = self::NENNGELD === ($arrVorgaben['konto'] ?? self::BEITRAG) ? 'NG' : '';

		foreach ($arrSpieler as $arrEiner)
		{
			$strName = trim($arrEiner['nachname'].', '.$arrEiner['vorname'], ', ');
			$strBdfNummer = trim($arrEiner['memberId']);
			$fnUeberspringe = static function (string $strGrund) use (&$arrUebersprungen, $strName, $strBdfNummer): void
			{
				$arrUebersprungen[] = array('name' => $strName, 'bdfNummer' => $strBdfNummer, 'grund' => $strGrund);
			};

			if ($arrEiner['verstorben'])
			{
				$fnUeberspringe('verstorben');

				continue;
			}

			// Der Betrag: offener Saldo oder fester Beitrag
			if (self::FEST === $arrVorgaben['modus'])
			{
				if (!$arrEiner['mitglied'])
				{
					$fnUeberspringe('keine laufende Mitgliedschaft am Fälligkeitstag');

					continue;
				}

				$intBetrag = $arrVorgaben['betragFest'];
			}
			else
			{
				if ($arrEiner['saldoCent'] >= 0)
				{
					// Nichts offen: kein Fehler, nur nichts einzuziehen
					++$intOhneBetrag;

					continue;
				}

				$intBetrag = -$arrEiner['saldoCent'];
			}

			$strMandat = Zeichen::mandatsreferenz($strBdfNummer, $strZusatz);

			if ('' === $strMandat)
			{
				$fnUeberspringe('keine BdF-Nummer, daher keine Mandatsreferenz');

				continue;
			}

			$strIban = Zeichen::iban($arrEiner['iban']);

			if (!Zeichen::ibanGueltig($strIban))
			{
				$fnUeberspringe('' === $strIban ? 'keine IBAN eingetragen' : 'IBAN ungültig ('.$strIban.')');

				continue;
			}

			$strBic = Zeichen::bic($arrEiner['bic']);

			if ('' !== $strBic && !Zeichen::bicGueltig($strBic))
			{
				$fnUeberspringe('BIC ungültig ('.$strBic.')');

				continue;
			}

			$intMandatsdatum = $arrEiner['mandatsdatum'] > 0 ? $arrEiner['mandatsdatum'] : $arrVorgaben['ersatzdatum'];

			if ($intMandatsdatum <= 0)
			{
				$fnUeberspringe('kein Datum der Mandatsunterschrift eingetragen');

				continue;
			}

			if ($intMandatsdatum > $arrVorgaben['faelligkeit'])
			{
				$fnUeberspringe('Mandat erst nach dem Fälligkeitstag unterschrieben');

				continue;
			}

			// Kontoinhaber, sonst der Name des Mitglieds
			$strKontoinhaber = Zeichen::text('' !== trim($arrEiner['inhaber']) ? $arrEiner['inhaber'] : $arrEiner['vorname'].' '.$arrEiner['nachname'], 70);

			if ('' === $strKontoinhaber)
			{
				$fnUeberspringe('kein Kontoinhaber');

				continue;
			}

			$arrPosten[] = array
			(
				'name'         => $strKontoinhaber,
				'iban'         => $strIban,
				'bic'          => $strBic,
				'betrag'       => $intBetrag,
				'mandat'       => $strMandat,
				'mandatsdatum' => self::isoDatum($intMandatsdatum),
				'endToEnd'     => $strMandat.'-'.$arrVorgaben['faelligkeit'],
				'zweck'        => $strZweck,
				'bdfNummer'    => $strBdfNummer,
			);
			$intSumme += $intBetrag;
		}

		return array('posten' => $arrPosten, 'uebersprungen' => $arrUebersprungen, 'ohneBetrag' => $intOhneBetrag, 'summe' => $intSumme);
	}

	/**
	 * Schreibt ein Datum der Form JJJJMMTT als JJJJ-MM-TT.
	 *
	 * @param int $intTag Das Datum, etwa 20270115
	 *
	 * @return string Etwa „2027-01-15“
	 */
	public static function isoDatum(int $intTag): string
	{
		return sprintf('%04d-%02d-%02d', intdiv($intTag, 10000), intdiv($intTag, 100) % 100, $intTag % 100);
	}

	/**
	 * Liest einen Betrag, wie ein Mensch ihn eintippt.
	 *
	 * @param string $strEingabe Etwa „30“, „30,00“, „1.234,50“ oder „30.5“
	 *
	 * @return int Der Betrag in Cent; 0, wenn die Eingabe kein Betrag ist
	 */
	public static function centAusEingabe(string $strEingabe): int
	{
		$strEingabe = trim(str_replace(array(' ', '€'), '', $strEingabe));

		// Deutsche Schreibweise mit Tausenderpunkt und Komma
		if (preg_match('/^\d{1,3}(\.\d{3})*(,\d{1,2})?$/', $strEingabe) || preg_match('/^\d+,\d{1,2}$/', $strEingabe))
		{
			$strEingabe = str_replace(array('.', ','), array('', '.'), $strEingabe);
		}

		if (!preg_match('/^\d+(\.\d{1,2})?$/', $strEingabe))
		{
			return 0;
		}

		return (int) round((float) $strEingabe * 100);
	}
}
