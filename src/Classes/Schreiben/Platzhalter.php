<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen;
use Schachbulle\ContaoFernschachBundle\Classes\Tokens;

/**
 * Füllt die Platzhalter der Serienschreiben.
 *
 * Die Texte des Präsidenten schreiben Platzhalter in eckigen Klammern
 * („[Anrede]“). Im Bundle heißen sie wie überall ##name##, damit dieselbe
 * Ersetzung wie in den E-Mails an Spieler greift (@see Tokens). Welcher
 * Platzhalter wofür steht, zeigt NAMEN.
 *
 * Alle Werte werden vor dem Einsetzen maskiert: Ein Name mit „&“ oder „<“
 * darf das HTML der E-Mail nicht zerstören, und geschweifte Klammern werden
 * entschärft, damit aus einem Namen kein Insert-Tag werden kann.
 */
final class Platzhalter
{
	/**
	 * Die Platzhalter mit ihrer Bedeutung, für Hilfetext und Dokumentation.
	 */
	public const NAMEN = array
	(
		'anrede'          => 'Vollständige Anrede ohne Komma, etwa „Sehr geehrter Herr Muster“',
		'vorname'         => 'Vorname',
		'nachname'        => 'Nachname',
		'mitgliedsnummer' => 'Mitgliedsnummer',
		'mandatsreferenz' => 'Mandatsreferenz, genau wie in der Lastschriftdatei',
		'beitrag'         => 'Betrag der Beitragsrechnung des Jahres, etwa „25,00“',
		'beitragsjahr'    => 'Beitragsjahr der Vorlage, etwa „2027“',
		'einzugsdatum'    => 'Einzugsdatum der Vorlage, etwa „31. Januar 2027“',
		'glaeubiger_id'   => 'Gläubiger-ID aus den Einstellungen (SEPA-Lastschrift)',
		'absenderblock'   => 'Absenderblock aus den Einstellungen, mit Zeilenumbrüchen',
		'rechnungsnummer' => 'Rechnungsnummer aus Beitragsjahr und Mitgliedsnummer, etwa „B-2027-12345“',
		'rechnungsdatum'  => 'Rechnungsdatum: bei Text 7 der Tag der Aufnahme, sonst der Versandtag',
		'beitrittsdatum'  => 'Beginn der Mitgliedschaft, etwa „1. Juli 2027“',
	);

	/**
	 * Monatsnamen für das lange Datum.
	 */
	private const MONATE = array(1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember');

	/**
	 * Baut die vollständige Anrede eines Mitglieds.
	 *
	 * Die Briefanrede am Spieler („Lieber Fernschachfreund“) passt nicht zu
	 * einem Beitragsschreiben; verlangt ist die förmliche Anrede. Sie richtet
	 * sich nach dem Feld Anrede, ersatzweise nach dem Geschlecht. Ein
	 * akademischer Titel steht vor dem Nachnamen. Lässt sich nichts ableiten,
	 * bleibt die neutrale Form mit vollem Namen.
	 *
	 * @param array<string, mixed> $arrSpieler Mit anrede, titel, vorname, nachname und sex
	 *
	 * @return string Etwa „Sehr geehrte Frau Dr. Muster“; ohne Komma
	 */
	public static function anrede(array $arrSpieler): string
	{
		$strNachname = trim((string) ($arrSpieler['nachname'] ?? ''));

		if ('' === $strNachname)
		{
			return 'Sehr geehrte Damen und Herren';
		}

		$strName = trim(trim((string) ($arrSpieler['titel'] ?? '')).' '.$strNachname);
		$strAnrede = trim((string) ($arrSpieler['anrede'] ?? ''));
		$strGeschlecht = (string) ($arrSpieler['sex'] ?? '');

		if (in_array($strAnrede, array('Herr', 'Herrn', 'Mr.'), true) || ('' === $strAnrede && 'm' === $strGeschlecht))
		{
			return 'Sehr geehrter Herr '.$strName;
		}

		if (in_array($strAnrede, array('Frau', 'Mrs.'), true) || ('' === $strAnrede && 'w' === $strGeschlecht))
		{
			return 'Sehr geehrte Frau '.$strName;
		}

		return 'Guten Tag '.trim(trim((string) ($arrSpieler['vorname'] ?? '')).' '.$strNachname);
	}

	/**
	 * Schreibt einen Betrag in deutscher Form ohne Währungszeichen.
	 *
	 * Die Texte sagen „[Beitrag] Euro“, das Zeichen käme sonst doppelt.
	 *
	 * @param int $intCent Betrag in Cent
	 *
	 * @return string Etwa „25,00“ oder „1.250,00“
	 */
	public static function euro(int $intCent): string
	{
		return number_format($intCent / 100, 2, ',', '.');
	}

	/**
	 * Schreibt ein Datum mit ausgeschriebenem Monat.
	 *
	 * @param int $intZeit Zeitstempel; 0 ergibt einen leeren Text
	 *
	 * @return string Etwa „31. Januar 2027“
	 */
	public static function datumLang(int $intZeit): string
	{
		if ($intZeit <= 0)
		{
			return '';
		}

		return date('j', $intZeit).'. '.self::MONATE[(int) date('n', $intZeit)].' '.date('Y', $intZeit);
	}

	/**
	 * Stellt die Werte aller Platzhalter für einen Empfänger zusammen.
	 *
	 * Die Werte sind roh, also unmaskiert; das Maskieren übernimmt ersetze().
	 * Die Mandatsreferenz kommt aus derselben Funktion wie in der
	 * Lastschriftdatei — Schreiben und Kontoauszug der Bank müssen dieselbe
	 * Referenz zeigen.
	 *
	 * @param array<string, mixed> $arrEmpfaenger Ein Eintrag aus Empfaenger::einordnen() (mit spieler und beitragCent);
	 *                                            bei Text 7 dazu rechnung mit nummer, datum und beitritt
	 * @param array<string, mixed> $arrVorlage    Die Vorlage (beitragsjahr, einzugsdatum)
	 * @param array<string, string> $arrEinstellungen glaeubigerId und absenderblock aus den Einstellungen
	 *
	 * @return array<string, string> Platzhaltername ohne ## => Wert
	 */
	public static function werte(array $arrEmpfaenger, array $arrVorlage, array $arrEinstellungen): array
	{
		$arrSpieler = $arrEmpfaenger['spieler'];
		$arrRechnung = $arrEmpfaenger['rechnung'] ?? array();
		$intJahr = (int) ($arrVorlage['beitragsjahr'] ?? 0);
		$intBeginn = (int) ($arrSpieler['beginn'] ?? 0);

		return array
		(
			'anrede'          => self::anrede($arrSpieler),
			'vorname'         => trim((string) ($arrSpieler['vorname'] ?? '')),
			'nachname'        => trim((string) ($arrSpieler['nachname'] ?? '')),
			'mitgliedsnummer' => trim((string) ($arrSpieler['memberId'] ?? '')),
			'mandatsreferenz' => Zeichen::mandatsreferenz(trim((string) ($arrSpieler['memberId'] ?? ''))),
			'beitrag'         => self::euro((int) $arrEmpfaenger['beitragCent']),
			'beitragsjahr'    => (string) (int) ($arrVorlage['beitragsjahr'] ?? 0),
			'einzugsdatum'    => self::datumLang((int) ($arrVorlage['einzugsdatum'] ?? 0)),
			'glaeubiger_id'   => $arrEinstellungen['glaeubigerId'] ?? '',
			'absenderblock'   => $arrEinstellungen['absenderblock'] ?? '',
			'rechnungsnummer' => (string) ($arrRechnung['nummer'] ?? Beitragsrechnung::nummer($intJahr, (string) ($arrSpieler['memberId'] ?? ''))),
			'rechnungsdatum'  => self::datumLang((int) ($arrRechnung['datum'] ?? time())),
			'beitrittsdatum'  => self::datumLang((int) ($arrRechnung['beitritt'] ?? ($intBeginn > 0 ? mktime(0, 0, 0, intdiv($intBeginn % 10000, 100), $intBeginn % 100, intdiv($intBeginn, 10000)) : 0))),
		);
	}

	/**
	 * Maskiert die Werte, damit sie gefahrlos in HTML oder einen Betreff passen.
	 *
	 * Ausgelagert aus ersetze(), damit es sich ohne Contao prüfen lässt.
	 *
	 * @param array<string, string> $arrWerte Rohe Werte aus werte()
	 * @param bool                  $blnHtml  true für den HTML-Text: Sonderzeichen
	 *                                        maskiert, Zeilenumbrüche im
	 *                                        Absenderblock als <br>; false für
	 *                                        den Betreff: nur eine Zeile
	 *
	 * @return array<string, string> Die maskierten Werte
	 */
	public static function maskiere(array $arrWerte, bool $blnHtml): array
	{
		foreach ($arrWerte as $strName => $strWert)
		{
			if ($blnHtml)
			{
				$strWert = nl2br(htmlspecialchars($strWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), false);
			}
			else
			{
				$strWert = trim((string) preg_replace('/\s+/u', ' ', $strWert));
			}

			// Geschweifte Klammern entschärfen: Nach dem Einsetzen laufen noch
			// die Insert-Tags, und ein Wert darf keinen auslösen. Erst nach
			// htmlspecialchars(), sonst würde aus „&#123;“ ein „&amp;#123;“.
			$arrWerte[$strName] = str_replace(array('{', '}'), array('&#123;', '&#125;'), $strWert);
		}

		return $arrWerte;
	}

	/**
	 * Setzt die Platzhalter in Betreff oder Text ein.
	 *
	 * @param string                $strText  Betreff oder HTML-Text der Vorlage
	 * @param array<string, string> $arrWerte Rohe Werte aus werte()
	 * @param bool                  $blnHtml  true für den HTML-Text, false für den Betreff
	 *
	 * @return string Der fertige Text; im Betreff sind die Entitäten aufgelöst
	 */
	public static function ersetze(string $strText, array $arrWerte, bool $blnHtml): string
	{
		$strErgebnis = Tokens::replace($strText, self::maskiere($arrWerte, $blnHtml));

		// Der Betreff ist reiner Text: Tokens::replace() hat die Entitäten der
		// Vorlage aufgelöst, die entschärften Klammern kommen hier zurück.
		return $blnHtml ? $strErgebnis : html_entity_decode($strErgebnis, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
	}

	/**
	 * Macht aus dem HTML-Text die Textfassung der E-Mail.
	 *
	 * Manche Programme zeigen nur die Textfassung; sie soll lesbar sein:
	 * Absätze und Zeilenumbrüche bleiben erhalten, Links behalten ihre Adresse.
	 *
	 * @param string $strHtml Der fertige HTML-Text
	 *
	 * @return string Reiner Text mit Leerzeilen zwischen den Absätzen
	 */
	public static function alsText(string $strHtml): string
	{
		$strText = (string) preg_replace('#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#isu', '$2 ($1)', $strHtml);
		$strText = (string) preg_replace('#<br\s*/?>#iu', "\n", $strText);
		$strText = (string) preg_replace('#</(p|div|h[1-6]|li|tr|table|ul|ol)>#iu', "\n\n", $strText);
		$strText = html_entity_decode(strip_tags($strText), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
		$strText = (string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $strText);
		$strText = (string) preg_replace('/ *\n */u', "\n", $strText);
		$strText = (string) preg_replace('/\n{3,}/u', "\n\n", $strText);

		return trim($strText);
	}
}
