<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Tests\Classes;

use Contao\Config;
use PHPUnit\Framework\TestCase;
use Schachbulle\ContaoFernschachBundle\Classes\Antraege;
use Schachbulle\ContaoFernschachBundle\Classes\Aufnahme;

/**
 * Prüft die Regeln der Aufnahme neuer Mitglieder (Etappe 3): nächste
 * Mitgliedsnummer, Betrag der ersten Beitragsrechnung, Volljährigkeit,
 * Zustimmungen und die Voraussetzungen für die Aufnahme.
 *
 * Die Abläufe mit Datenbank (zustimmen, aufnehmen, Rückkehrer) prüft der
 * Kernel-Prüfstand; hier stehen nur die reinen Regeln. Alle Daten sind
 * erfunden, die IBAN ist die Beispiel-IBAN der Bundesbank.
 */
class AufnahmeTest extends TestCase
{
	/**
	 * Gültige Beispiel-IBAN (Prüfziffer stimmt), keine echte Bankverbindung.
	 */
	private const IBAN = 'DE02120300000000202051';

	/**
	 * Setzt die Zeitzone fest und leert die Beitragseinstellungen.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		date_default_timezone_set('Europe/Berlin');
		Config::set('fernschach_beitragErwachsene', '');
		Config::set('fernschach_beitragErmaessigt', '');
	}

	/**
	 * Die nächste Nummer folgt auf die höchste reine Zahl im Nummernkreis der Mitglieder.
	 *
	 * Nummern mit Buchstaben (z-Nummern) und Nummern ab 90000 bleiben außen vor.
	 *
	 * @return void
	 */
	public function testNaechsteNummer(): void
	{
		self::assertSame(1, Aufnahme::nummerAus(array(), 0));
		self::assertSame(4712, Aufnahme::nummerAus(array('4711', '12', '', null, 'z9999', '4711a', ' 300 '), 0));
		self::assertSame(4712, Aufnahme::nummerAus(array('4711', '90001', '99999', '123456'), 0), 'Nummern über 89999 sind keine Mitgliedsnummern.');
		self::assertSame(4712, Aufnahme::nummerAus(array(4711, 815), 0), 'Zahlen aus der Datenbank zählen wie Zeichenketten.');
	}

	/**
	 * Der Zähler aus den Einstellungen verhindert, dass eine Nummer zweimal herauskommt.
	 *
	 * @return void
	 */
	public function testZaehlerHaeltDieLetzteNummer(): void
	{
		self::assertSame(5001, Aufnahme::nummerAus(array('4711'), 5000), 'Datensatz mit 5000 gelöscht: trotzdem weiter bei 5001.');
		self::assertSame(4712, Aufnahme::nummerAus(array('4711'), 300), 'Ein veralteter Zähler bremst nicht.');
		self::assertSame(4712, Aufnahme::nummerAus(array('4711'), 95000), 'Ein Zähler außerhalb des Nummernkreises zählt nicht.');
	}

	/**
	 * Ist 89999 vergeben, gibt es keine Nummer mehr.
	 *
	 * @return void
	 */
	public function testNummernkreisErschoepft(): void
	{
		self::assertSame(89999, Aufnahme::nummerAus(array('89998'), 0));

		$this->expectException(\RuntimeException::class);
		Aufnahme::nummerAus(array('89999'), 0);
	}

	/**
	 * Die acht Fälle aus der Tabelle des Präsidenten: Beitritt im Januar,
	 * Juni, Juli und Dezember, je Erwachsene und Jugendliche.
	 *
	 * @return void
	 */
	public function testErsterBeitrag(): void
	{
		$arrFaelle = array
		(
			array(20270101, 'erwachsen', 2500),
			array(20270601, 'erwachsen', 2500),
			array(20270701, 'erwachsen', 1250),
			array(20271201, 'erwachsen', 1250),
			array(20270101, 'ermaessigt', 1250),
			array(20270601, 'ermaessigt', 1250),
			array(20270701, 'ermaessigt', 625),
			array(20271201, 'ermaessigt', 625),
		);

		foreach ($arrFaelle as [$intBeitritt, $strArt, $intErwartet])
		{
			self::assertSame($intErwartet, Aufnahme::ersterBeitrag($intBeitritt, $strArt, 2500, 1250), $strArt.' zum '.$intBeitritt);
		}

		self::assertSame(2500, Aufnahme::ersterBeitrag(20270301, '', 2500, 1250), 'Ohne Angabe zählt der Erwachsenenbeitrag.');
		self::assertSame(1238, Aufnahme::ersterBeitrag(20270801, 'erwachsen', 2475, 1250), 'Halbe Cent werden gerundet.');
	}

	/**
	 * Die Beiträge kommen aus den Einstellungen, geschrieben wie im Brief.
	 *
	 * @return void
	 */
	public function testJahresbeitraege(): void
	{
		self::assertSame(array('erwachsen' => 2500, 'ermaessigt' => 1250), Aufnahme::jahresbeitraege(), 'Ohne Einstellung gilt die Beitragsordnung 2027.');

		Config::set('fernschach_beitragErwachsene', '30,00');
		Config::set('fernschach_beitragErmaessigt', '1.015,50');
		self::assertSame(array('erwachsen' => 3000, 'ermaessigt' => 101550), Aufnahme::jahresbeitraege());

		Config::set('fernschach_beitragErwachsene', 'dreißig');
		self::assertSame(2500, Aufnahme::jahresbeitraege()['erwachsen'], 'Unlesbares fällt auf die Vorgabe zurück.');
	}

	/**
	 * Wer am Stichtag 18 wird, ist volljährig; ohne Geburtsdatum gilt niemand als minderjährig.
	 *
	 * @return void
	 */
	public function testMinderjaehrig(): void
	{
		self::assertTrue(Aufnahme::minderjaehrig(20081211, 20261210));
		self::assertFalse(Aufnahme::minderjaehrig(20081210, 20261210));
		self::assertFalse(Aufnahme::minderjaehrig(19680324, 20261210));
		self::assertFalse(Aufnahme::minderjaehrig(0, 20261210));
		self::assertSame(20261218, Aufnahme::tag(mktime(12, 0, 0, 12, 18, 2026)));
		self::assertSame(0, Aufnahme::tag(0));
	}

	/**
	 * Zustimmungen werden je Benutzer gelesen; Unbrauchbares fällt heraus.
	 *
	 * @return void
	 */
	public function testZustimmungenLesen(): void
	{
		self::assertSame(array(), Aufnahme::zustimmungen(null));
		self::assertSame(array(), Aufnahme::zustimmungen(''));
		self::assertSame(array(), Aufnahme::zustimmungen('kaputt'));

		$strWert = serialize(array(7 => array('benutzer' => 7, 'name' => 'Vorstand A', 'zeit' => 100), 'x' => 'Unsinn', 9 => array('benutzer' => '9', 'name' => 'Vorstand B')));
		self::assertSame
		(
			array
			(
				7 => array('benutzer' => 7, 'name' => 'Vorstand A', 'zeit' => 100),
				9 => array('benutzer' => 9, 'name' => 'Vorstand B', 'zeit' => 0),
			),
			Aufnahme::zustimmungen($strWert)
		);
	}

	/**
	 * Aufgenommen wird nur nach der Zustimmung und mit vollständigem Mandat.
	 *
	 * @return void
	 */
	public function testMaengelVorDerAufnahme(): void
	{
		$arrSpieler = array
		(
			'antragStatus'     => Antraege::ZUGESTIMMT,
			'memberId'         => '4712',
			'antragBeitritt'   => mktime(0, 0, 0, 7, 1, 2027),
			'inhaber'          => 'Erika Mustermann',
			'iban'             => self::IBAN,
			'sepaBeitragDatum' => (string) mktime(0, 0, 0, 6, 20, 2027),
		);
		self::assertSame(array(), Aufnahme::maengelAufnahme($arrSpieler));

		self::assertCount(1, Aufnahme::maengelAufnahme(array('antragStatus' => Antraege::EINGEGANGEN) + $arrSpieler));
		self::assertStringContainsString('schon aufgenommen', Aufnahme::maengelAufnahme(array('antragStatus' => Antraege::AUFGENOMMEN) + $arrSpieler)[0]);

		$arrLuecken = array('memberId' => '', 'antragBeitritt' => 0, 'inhaber' => ' ', 'iban' => 'DE00120300000000202051', 'sepaBeitragDatum' => '') + $arrSpieler;
		$arrMaengel = Aufnahme::maengelAufnahme($arrLuecken);
		self::assertCount(5, $arrMaengel);
		self::assertStringContainsString('nicht gültig', $arrMaengel[3]);

		self::assertStringContainsString('Es fehlt die IBAN', Aufnahme::maengelAufnahme(array('iban' => '') + $arrSpieler)[0]);
	}
}
