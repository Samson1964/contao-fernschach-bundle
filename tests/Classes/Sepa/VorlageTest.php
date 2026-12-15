<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Tests\Classes\Sepa;

use PHPUnit\Framework\TestCase;

/**
 * Rendert die Vorlage be_fernschach_sepa mit Vorschau, so wie Contao es tut.
 *
 * Anlass ist der Absturz in 2.15.0/2.15.1: Die Vorlage schrieb
 * `($this->betrag)(…)`. Contaos Template::__get() ruft eine hinterlegte
 * Closure beim bloßen Lesen sofort **ohne Argument** auf — die Vorschau brach
 * mit ArgumentCountError ab. Richtig ist `$this->betrag(…)`, das über
 * Template::__call() mit Argumenten läuft. Die Vorschau erscheint nur nach
 * einem abgeschickten Formular, deshalb fiel es vorher nicht auf.
 *
 * Gerendert wird mit einer Nachbildung der beiden magischen Methoden von
 * Contao\Template (4.13 und 5.7 gleich), damit der Test ohne Contao-
 * Installation läuft.
 */
class VorlageTest extends TestCase
{
	/**
	 * Die Vorschau mit einem Posten und einem übersprungenen Mitglied lässt
	 * sich rendern und zeigt die Beträge in Euro.
	 *
	 * Die Personendaten sind erfunden; die IBAN ist der Beispielwert aus den
	 * Unterlagen der Banken.
	 *
	 * @return void
	 */
	public function testVorschauLaesstSichRendern(): void
	{
		$strHtml = $this->rendere(array('konto' => 'nenngeld', 'jeDateiText' => '20', 'jeDatei' => 20), array
		(
			'summe'         => 4250,
			'ohneBetrag'    => 1,
			'posten'        => array($this->einPosten('99999', 4250)),
			'uebersprungen' => array(array('bdfNummer' => '', 'name' => 'Ausgedacht, Anton', 'grund' => 'keine BdF-Nummer')),
			'dateien'       => array(array('anzahl' => 1, 'summe' => 4250)),
		));

		$this->assertStringContainsString('42,50 €', $strHtml);
		$this->assertStringContainsString('BDF-99999', $strHtml);
		// Die Auswahl Beitrag/Nenngeld steht auf dem gewählten Konto
		$this->assertMatchesRegularExpression('/value="nenngeld" checked/', $strHtml);
		$this->assertDoesNotMatchRegularExpression('/value="beitrag" checked/', $strHtml);
		// Eine Datei: keine Aufteilung, keine Spalte „Datei“, kein ZIP
		$this->assertStringContainsString('name="jeDatei" id="ctrl_jeDatei" class="tl_text" inputmode="numeric" value="20"', $strHtml);
		$this->assertStringNotContainsString('Aufgeteilt in', $strHtml);
		$this->assertStringNotContainsString('>Datei</th>', $strHtml);
		$this->assertStringContainsString('>Datei herunterladen (pain.008)<', $strHtml);
	}

	/**
	 * Bei mehreren Dateien nennt die Vorschau Anzahl und Summe je Datei,
	 * jeder Posten trägt seine Dateinummer, und es gibt ein ZIP.
	 *
	 * @return void
	 */
	public function testVorschauMitAufteilung(): void
	{
		$strHtml = $this->rendere(array('konto' => 'beitrag', 'jeDateiText' => '2', 'jeDatei' => 2), array
		(
			'summe'         => 600,
			'ohneBetrag'    => 0,
			'posten'        => array($this->einPosten('90001', 100), $this->einPosten('90002', 200), $this->einPosten('90003', 300)),
			'uebersprungen' => array(),
			'dateien'       => array(array('anzahl' => 2, 'summe' => 300), array('anzahl' => 1, 'summe' => 300)),
		));

		$this->assertStringContainsString('Aufgeteilt in <strong>2 Dateien</strong> zu je höchstens 2 Lastschriften', $strHtml);
		$this->assertStringContainsString('Datei 1: 2 Lastschriften über 3,00 €', $strHtml);
		$this->assertStringContainsString('Datei 2: 1 Lastschrift über 3,00 €', $strHtml);
		$this->assertStringContainsString('>ZIP mit 2 Dateien herunterladen (pain.008)<', $strHtml);
		// Dateinummer vor der BdF-Nummer: 90001 und 90002 in Datei 1, 90003 in Datei 2
		$this->assertMatchesRegularExpression('#<td class="tl_file_list">1</td>\s*<td class="tl_file_list">90002</td>#', $strHtml);
		$this->assertMatchesRegularExpression('#<td class="tl_file_list">2</td>\s*<td class="tl_file_list">90003</td>#', $strHtml);
	}

	/**
	 * Ein erfundener Posten für die Vorschau.
	 *
	 * @param string $strBdfNummer BdF-Nummer
	 * @param int    $intBetrag    Betrag in Cent
	 *
	 * @return array<string, mixed> Der Posten
	 */
	private function einPosten(string $strBdfNummer, int $intBetrag): array
	{
		return array('bdfNummer' => $strBdfNummer, 'name' => 'Erfunden '.$strBdfNummer, 'iban' => 'DE02120300000000202051', 'mandat' => 'BDF-'.$strBdfNummer, 'mandatsdatum' => '2020-01-01', 'betrag' => $intBetrag);
	}

	/**
	 * Rendert die Vorlage mit Vorschau.
	 *
	 * @param array<string, mixed> $arrEingabe  Abweichungen von den Vorgaben des Formulars
	 * @param array<string, mixed> $arrErgebnis Das Ergebnis, wie Seite::exportSEPA() es der Vorlage gibt
	 *
	 * @return string Das HTML
	 */
	private function rendere(array $arrEingabe, array $arrErgebnis): string
	{
		$objVorlage = new ContaoVorlageNachbildung(array
		(
			'm'                  => static function ($varWert): string { return htmlspecialchars((string) $varWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'); },
			'betrag'             => static function (int $intCent): string { return number_format($intCent / 100, 2, ',', '.').' €'; },
			'zurueck'            => '/contao?do=fernschach-spieler',
			'aktion'             => '/contao?do=fernschach-spieler&amp;key=exportSEPA',
			'token'              => 'token',
			'meldungen'          => '',
			'formular'           => 'fernschach_sepa',
			'auftraggeber'       => array('name' => 'Testverein', 'iban' => 'DE02120300000000202051', 'bic' => '', 'glaeubigerId' => 'DE98ZZZ09999999999'),
			'fehlerAuftraggeber' => array(),
			'eingabe'            => array_merge(array('konto' => 'beitrag', 'modus' => 'saldo', 'betragText' => '', 'ersatzdatumText' => '', 'faelligkeitText' => '15.01.2027', 'sequenz' => 'RCUR', 'stichtag' => '', 'zweck' => 'Beitrag 2027', 'jeDateiText' => '20', 'jeDatei' => 20), $arrEingabe),
			'fehler'             => array(),
			'ergebnis'           => $arrErgebnis,
		));

		return $objVorlage->rendere(__DIR__.'/../../../src/Resources/contao/templates/be_fernschach_sepa.html5');
	}
}

/**
 * Nachbildung von Contao\Template: nur Datenablage, __get, __call und das
 * Einbinden der Vorlagendatei.
 */
class ContaoVorlageNachbildung
{
	/**
	 * @var array<string, mixed>
	 */
	private $arrData;

	/**
	 * Legt die Vorlagendaten ab.
	 *
	 * @param array<string, mixed> $arrData Die Daten wie in $objVorlage->schluessel = …
	 */
	public function __construct(array $arrData)
	{
		$this->arrData = $arrData;
	}

	/**
	 * Liest einen Wert wie Contao: Ein aufrufbares Objekt (also auch jede
	 * Closure) wird dabei ohne Argument aufgerufen.
	 *
	 * @param string $strKey Der Schlüssel
	 *
	 * @return mixed Der Wert, das Ergebnis des Aufrufs oder null
	 */
	public function __get($strKey)
	{
		if (isset($this->arrData[$strKey]))
		{
			if (\is_object($this->arrData[$strKey]) && \is_callable($this->arrData[$strKey]))
			{
				return $this->arrData[$strKey]();
			}

			return $this->arrData[$strKey];
		}

		return null;
	}

	/**
	 * Sagt, ob ein Wert gesetzt ist — wie Contao\Template::__isset().
	 *
	 * @param string $strKey Der Schlüssel
	 *
	 * @return bool True, wenn gesetzt
	 */
	public function __isset($strKey)
	{
		return isset($this->arrData[$strKey]);
	}

	/**
	 * Ruft eine hinterlegte Funktion mit Argumenten auf, wie Contao.
	 *
	 * @param string       $strKey    Der Schlüssel
	 * @param array<mixed> $arrParams Die Argumente
	 *
	 * @return mixed Das Ergebnis der Funktion
	 */
	public function __call($strKey, $arrParams)
	{
		if (!isset($this->arrData[$strKey]) || !\is_callable($this->arrData[$strKey]))
		{
			throw new \InvalidArgumentException("$strKey is not set or not a callable");
		}

		return ($this->arrData[$strKey])(...$arrParams);
	}

	/**
	 * Bindet die Vorlagendatei ein und liefert die Ausgabe.
	 *
	 * @param string $strDatei Pfad zur .html5-Datei
	 *
	 * @return string Das erzeugte HTML
	 */
	public function rendere(string $strDatei): string
	{
		ob_start();

		try
		{
			include $strDatei;
		}
		finally
		{
			$strHtml = (string) ob_get_clean();
		}

		return $strHtml;
	}
}
