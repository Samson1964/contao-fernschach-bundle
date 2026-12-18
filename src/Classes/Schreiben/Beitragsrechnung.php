<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Contao\Database;

/**
 * Erkennt die Beitragsrechnungen eines Jahres im Beitragskonto.
 *
 * Eine Beitragsrechnung ist eine veröffentlichte Soll-Buchung im
 * Beitragskonto, deren Verwendungszweck „Beitragsrechnung JJJJ“ enthält —
 * so bucht der BdF die Sollstellung seit jeher, und so kommt sie auch aus
 * der CSV-Datei, die der Präsident im Januar einliest.
 *
 * Darauf bauen zwei Regeln aus dem Auftrag des Präsidenten auf:
 * - Je Mitglied und Beitragsjahr gibt es genau eine Rechnung. Der
 *   Buchungsimport überspringt eine Zeile, wenn das Mitglied für das Jahr
 *   schon eine hat (@see vorhanden()).
 * - Die Serienschreiben zum Beitrag (Text 1 und 2) gehen an alle, die für das
 *   Jahr eine Beitragsrechnung haben, und nennen deren Betrag (@see betraege()).
 *   Wer keine hat — Ehrenmitglieder, Gönner, gestundete oder erlassene
 *   Beiträge —, bekommt auch kein Schreiben.
 */
final class Beitragsrechnung
{
	/**
	 * Erkennt das Jahr im Verwendungszweck, gleich in welcher Schreibweise.
	 */
	private const MUSTER = '/\bBeitragsrechnung\s+(\d{4})\b/iu';

	/**
	 * Liest das Beitragsjahr aus einem Verwendungszweck.
	 *
	 * @param string|null $strZweck Verwendungszweck der Buchung; null zählt als leer
	 *
	 * @return int|null Das Jahr, oder null, wenn der Text keine Beitragsrechnung benennt
	 */
	public static function jahrAus(?string $strZweck): ?int
	{
		if (null === $strZweck || !preg_match(self::MUSTER, $strZweck, $arrTreffer))
		{
			return null;
		}

		return (int) $arrTreffer[1];
	}

	/**
	 * Liefert den Verwendungszweck, unter dem die Rechnung eines Jahres gebucht wird.
	 *
	 * @param int $intJahr Das Beitragsjahr, vierstellig
	 *
	 * @return string Etwa „Beitragsrechnung 2027“
	 */
	public static function zweck(int $intJahr): string
	{
		return 'Beitragsrechnung '.$intJahr;
	}

	/**
	 * Bildet die Rechnungsnummer aus Jahr und Mitgliedsnummer.
	 *
	 * Vorgabe des Präsidenten: „B-2027-12345“. Weil es je Mitglied und Jahr
	 * genau eine Beitragsrechnung gibt, ist die Nummer eindeutig, ohne dass es
	 * einen zweiten Zähler braucht.
	 *
	 * @param int    $intJahr   Das Beitragsjahr
	 * @param string $strNummer Die Mitgliedsnummer
	 *
	 * @return string Etwa „B-2027-12345“
	 */
	public static function nummer(int $intJahr, string $strNummer): string
	{
		return 'B-'.$intJahr.'-'.trim($strNummer);
	}

	/**
	 * Sammelt die Beitragsrechnungen eines Jahres aus der Datenbank.
	 *
	 * Gesucht wird grob per LIKE und genau per jahrAus(), damit „Beitragsrechnung
	 * 2027“ nicht auch „Beitragsrechnung 20270“ oder einen Zweck trifft, in dem
	 * das Jahr nur zufällig vorkommt.
	 *
	 * @param int $intJahr Das Beitragsjahr
	 *
	 * @return array<int, array{cent: int, anzahl: int}> Je Spieler-ID der Betrag
	 *         in Cent (bei mehreren Rechnungen die Summe) und die Zahl der
	 *         Rechnungen; leer, wenn es für das Jahr keine gibt
	 */
	public static function betraege(int $intJahr): array
	{
		$arrZeilen = Database::getInstance()
			->prepare("SELECT pid, betrag, verwendungszweck FROM tl_fernschach_spieler_konto_beitrag WHERE typ = 's' AND published = '1' AND verwendungszweck LIKE ?")
			->execute('%'.$intJahr.'%')
			->fetchAllAssoc();

		return self::sammle($arrZeilen, $intJahr);
	}

	/**
	 * Fasst Buchungszeilen zu Beträgen je Spieler zusammen.
	 *
	 * Ausgelagert aus betraege(), damit die Regel ohne Datenbank prüfbar ist.
	 *
	 * @param array<int, array<string, mixed>> $arrZeilen Zeilen mit pid, betrag (Euro, ohne Vorzeichen) und verwendungszweck
	 * @param int                              $intJahr   Das Beitragsjahr
	 *
	 * @return array<int, array{cent: int, anzahl: int}> Wie betraege()
	 */
	public static function sammle(array $arrZeilen, int $intJahr): array
	{
		$arrBetraege = array();

		foreach ($arrZeilen as $arrZeile)
		{
			if (self::jahrAus((string) ($arrZeile['verwendungszweck'] ?? '')) !== $intJahr)
			{
				continue;
			}

			$intPid = (int) $arrZeile['pid'];
			$arrBetraege[$intPid] ??= array('cent' => 0, 'anzahl' => 0);
			$arrBetraege[$intPid]['cent'] += (int) round(abs((float) $arrZeile['betrag']) * 100);
			++$arrBetraege[$intPid]['anzahl'];
		}

		return $arrBetraege;
	}

	/**
	 * Prüft, ob ein Spieler für ein Jahr schon eine Beitragsrechnung hat.
	 *
	 * @param int $intPid  ID des Spielers
	 * @param int $intJahr Das Beitragsjahr
	 *
	 * @return bool true, wenn mindestens eine veröffentlichte Rechnung des Jahres gebucht ist
	 */
	public static function vorhanden(int $intPid, int $intJahr): bool
	{
		$arrZeilen = Database::getInstance()
			->prepare("SELECT pid, betrag, verwendungszweck FROM tl_fernschach_spieler_konto_beitrag WHERE pid = ? AND typ = 's' AND published = '1' AND verwendungszweck LIKE ?")
			->execute($intPid, '%'.$intJahr.'%')
			->fetchAllAssoc();

		return array() !== self::sammle($arrZeilen, $intJahr);
	}
}
