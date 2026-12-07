<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Sepa;

/**
 * Prüft und bereinigt die Angaben, die in eine SEPA-Lastschriftdatei gehören.
 *
 * Eine Bank lehnt eine Datei schon dann ganz ab, wenn ein einziger Name ein
 * Zeichen außerhalb des SEPA-Zeichensatzes enthält oder eine IBAN eine falsche
 * Prüfziffer hat. Deshalb wird hier alles vorher geprüft: Was sich nicht
 * bereinigen lässt, kommt gar nicht erst in die Datei, sondern auf die Liste
 * der übersprungenen Mitglieder.
 */
final class Zeichen
{
	/**
	 * Bringt einen Text in den Zeichensatz, den SEPA zulässt.
	 *
	 * Erlaubt sind nur die lateinischen Grundbuchstaben, Ziffern, das
	 * Leerzeichen und / - ? : ( ) . , ' +. Umlaute werden umschrieben
	 * („Müller“ → „Mueller“), andere Buchstaben mit Akzent auf ihren
	 * Grundbuchstaben gebracht, alles Übrige wird zum Leerzeichen.
	 *
	 * @param string $strText   Der Text
	 * @param int    $intLaenge So viele Zeichen höchstens; die Grenzen setzt das Format (Name 70, Verwendungszweck 140)
	 *
	 * @return string Der bereinigte Text; leer, wenn nichts Verwendbares übrig bleibt
	 */
	public static function text(string $strText, int $intLaenge): string
	{
		$strText = strtr($strText, array('Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '&' => '+'));

		if (\function_exists('transliterator_transliterate'))
		{
			$strText = (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $strText);
		}
		elseif (\function_exists('iconv'))
		{
			$strText = (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $strText);
		}

		$strText = (string) preg_replace("/[^A-Za-z0-9\\/\\-?:().,'+ ]/", ' ', $strText);
		$strText = trim((string) preg_replace('/ {2,}/', ' ', $strText));

		return rtrim(substr($strText, 0, $intLaenge));
	}

	/**
	 * Schreibt eine IBAN so, wie sie in die Datei gehört: ohne Leerzeichen, in Großbuchstaben.
	 *
	 * @param string $strIban Die IBAN, wie sie eingetippt wurde
	 *
	 * @return string Die IBAN in Datenform
	 */
	public static function iban(string $strIban): string
	{
		return strtoupper((string) preg_replace('/\s+/', '', $strIban));
	}

	/**
	 * Prüft eine IBAN auf Form und Prüfziffer.
	 *
	 * @param string $strIban Die IBAN in Datenform (@see iban())
	 *
	 * @return bool True, wenn Form und Prüfziffer stimmen
	 */
	public static function ibanGueltig(string $strIban): bool
	{
		if (1 !== preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $strIban))
		{
			return false;
		}

		return 1 === self::modulo97(substr($strIban, 4).substr($strIban, 0, 4));
	}

	/**
	 * Schreibt einen BIC in Großbuchstaben ohne Leerzeichen.
	 *
	 * @param string $strBic Der BIC, wie er eingetippt wurde
	 *
	 * @return string Der BIC in Datenform; leer, wenn keiner angegeben ist
	 */
	public static function bic(string $strBic): string
	{
		return strtoupper((string) preg_replace('/\s+/', '', $strBic));
	}

	/**
	 * Prüft die Form eines BIC (8 oder 11 Zeichen).
	 *
	 * @param string $strBic Der BIC in Datenform
	 *
	 * @return bool True, wenn die Form stimmt
	 */
	public static function bicGueltig(string $strBic): bool
	{
		return 1 === preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $strBic);
	}

	/**
	 * Prüft eine Gläubiger-Identifikationsnummer.
	 *
	 * Aufbau: Länderkennung, zwei Prüfziffern, drei Zeichen Geschäftsbereich
	 * (in Deutschland meist „ZZZ“), dann die nationale Kennung. Die
	 * Prüfziffern werden wie bei der IBAN gerechnet, aber ohne den
	 * Geschäftsbereich.
	 *
	 * @param string $strId Die Gläubiger-ID, etwa „DE98ZZZ09999999999“
	 *
	 * @return bool True, wenn Form und Prüfziffern stimmen
	 */
	public static function glaeubigerIdGueltig(string $strId): bool
	{
		$strId = strtoupper((string) preg_replace('/\s+/', '', $strId));

		if (1 !== preg_match('/^([A-Z]{2})(\d{2})[A-Z0-9]{3}([A-Z0-9]{1,28})$/', $strId, $arrTeile))
		{
			return false;
		}

		return 1 === self::modulo97($arrTeile[3].$arrTeile[1].$arrTeile[2]);
	}

	/**
	 * Bildet die Mandatsreferenz aus der BdF-Nummer.
	 *
	 * So hat es der Schatzmeister festgelegt: „BDF-“ und die BdF-Nummer, etwa
	 * „BDF-12345“. Führende Nullen der Nummer bleiben stehen; die Referenz
	 * muss Zeichen für Zeichen der sein, die dem Mitglied mitgeteilt wurde.
	 *
	 * Das Nenngeld läuft über ein eigenes Mandat. Zwei Mandate desselben
	 * Mitglieds dürfen beim selben Gläubiger nicht dieselbe Referenz tragen,
	 * deshalb hängt dort „-NG“ an, etwa „BDF-12345-NG“ (festgelegt am
	 * 07.12.2026).
	 *
	 * @param string $strBdfNummer Die BdF-Nummer aus tl_fernschach_spieler.memberId
	 * @param string $strZusatz    Anhang nach einem Bindestrich, etwa „NG“; leer für den Beitrag
	 *
	 * @return string Die Mandatsreferenz; leer, wenn die Nummer fehlt oder nicht nur aus Ziffern besteht
	 */
	public static function mandatsreferenz(string $strBdfNummer, string $strZusatz = ''): string
	{
		$strBdfNummer = trim($strBdfNummer);

		if ('' === $strBdfNummer || !ctype_digit($strBdfNummer))
		{
			return '';
		}

		return 'BDF-'.$strBdfNummer.('' !== $strZusatz ? '-'.$strZusatz : '');
	}

	/**
	 * Rechnet den Rest einer langen Zahl modulo 97, wie IBAN und Gläubiger-ID es verlangen.
	 *
	 * Buchstaben zählen als Zahlen von 10 (A) bis 35 (Z). Gerechnet wird
	 * stückweise, damit keine Zahl die Grenzen von PHP sprengt.
	 *
	 * @param string $strText Ziffern und Großbuchstaben
	 *
	 * @return int Der Rest; 1 bedeutet bei IBAN und Gläubiger-ID „Prüfziffer stimmt“
	 */
	private static function modulo97(string $strText): int
	{
		$strZiffern = '';

		foreach (str_split($strText) as $strZeichen)
		{
			$strZiffern .= ctype_alpha($strZeichen) ? (string) (\ord($strZeichen) - 55) : $strZeichen;
		}

		$intRest = 0;

		foreach (str_split($strZiffern, 7) as $strStueck)
		{
			$intRest = (int) ($intRest.$strStueck) % 97;
		}

		return $intRest;
	}
}
