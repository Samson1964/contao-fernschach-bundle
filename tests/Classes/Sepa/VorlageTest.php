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
			'eingabe'            => array('konto' => 'nenngeld', 'modus' => 'saldo', 'betragText' => '', 'ersatzdatumText' => '', 'faelligkeitText' => '15.01.2027', 'sequenz' => 'RCUR', 'stichtag' => '', 'zweck' => 'Beitrag 2027'),
			'fehler'             => array(),
			'ergebnis'           => array
			(
				'summe'         => 4250,
				'ohneBetrag'    => 1,
				'posten'        => array(array('bdfNummer' => '99999', 'name' => 'Erfunden, Erika', 'iban' => 'DE02120300000000202051', 'mandat' => 'BDF-99999', 'mandatsdatum' => '2020-01-01', 'betrag' => 4250)),
				'uebersprungen' => array(array('bdfNummer' => '', 'name' => 'Ausgedacht, Anton', 'grund' => 'keine BdF-Nummer')),
			),
		));

		$strHtml = $objVorlage->rendere(__DIR__.'/../../../src/Resources/contao/templates/be_fernschach_sepa.html5');

		$this->assertStringContainsString('42,50 €', $strHtml);
		$this->assertStringContainsString('BDF-99999', $strHtml);
		// Die Auswahl Beitrag/Nenngeld steht auf dem gewählten Konto
		$this->assertMatchesRegularExpression('/value="nenngeld" checked/', $strHtml);
		$this->assertDoesNotMatchRegularExpression('/value="beitrag" checked/', $strHtml);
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
