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
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Auswahl;

/**
 * Prüft, wer in die Lastschrift kommt, mit welchem Betrag, und wer warum übersprungen wird.
 *
 * Alle Personen sind erfunden.
 */
class AuswahlTest extends TestCase
{
	/**
	 * Baut ein erfundenes Mitglied, das ohne Änderung eingezogen werden kann.
	 *
	 * @param array<string, mixed> $arrAenderung Abweichungen vom Normalfall
	 *
	 * @return array<string, mixed> Das Mitglied, wie Auswahl::lies() es liefert
	 */
	private function mitglied(array $arrAenderung = array()): array
	{
		return array_merge(array
		(
			'memberId'     => '12345',
			'vorname'      => 'Erika',
			'nachname'     => 'Mustermann',
			'inhaber'      => '',
			'iban'         => 'DE89 3704 0044 0532 0130 00',
			'bic'          => '',
			'mandatsdatum' => 20200301,
			'verstorben'   => false,
			'mitglied'     => true,
			'saldoCent'    => -3000,
		), $arrAenderung);
	}

	/**
	 * Die Vorgaben eines Laufs.
	 *
	 * @param array<string, mixed> $arrAenderung Abweichungen
	 *
	 * @return array<string, mixed> Die Vorgaben
	 */
	private function vorgaben(array $arrAenderung = array()): array
	{
		return array_merge(array
		(
			'modus'       => Auswahl::SALDO,
			'betragFest'  => 0,
			'ersatzdatum' => 0,
			'faelligkeit' => 20270115,
			'zweck'       => 'Mitgliedsbeitrag BdF 2027',
		), $arrAenderung);
	}

	/**
	 * Beim Saldo wird der offene Betrag eingezogen; wer nichts schuldet, zählt nur mit.
	 *
	 * @return void
	 */
	public function testSaldoZiehtDenOffenenBetragEin(): void
	{
		$arrErgebnis = Auswahl::posten(array
		(
			$this->mitglied(),
			$this->mitglied(array('memberId' => '222', 'saldoCent' => 0)),
			$this->mitglied(array('memberId' => '333', 'saldoCent' => 1500)),
			$this->mitglied(array('memberId' => '444', 'saldoCent' => -1505, 'inhaber' => 'Max Müller')),
		), $this->vorgaben());

		$this->assertCount(2, $arrErgebnis['posten']);
		$this->assertSame(2, $arrErgebnis['ohneBetrag']);
		$this->assertSame(4505, $arrErgebnis['summe']);
		$this->assertSame(array(), $arrErgebnis['uebersprungen']);

		$arrErster = $arrErgebnis['posten'][0];
		$this->assertSame(3000, $arrErster['betrag']);
		$this->assertSame('Erika Mustermann', $arrErster['name']);
		$this->assertSame('DE89370400440532013000', $arrErster['iban']);
		$this->assertSame('BDF-12345', $arrErster['mandat']);
		$this->assertSame('2020-03-01', $arrErster['mandatsdatum']);
		$this->assertSame('BDF-12345-20270115', $arrErster['endToEnd']);

		// Der Kontoinhaber geht vor dem Namen des Mitglieds
		$this->assertSame('Max Mueller', $arrErgebnis['posten'][1]['name']);
	}

	/**
	 * Beim festen Beitrag zählt der Saldo nicht, wohl aber die laufende Mitgliedschaft.
	 *
	 * @return void
	 */
	public function testFesterBeitrag(): void
	{
		$arrErgebnis = Auswahl::posten(array
		(
			$this->mitglied(array('saldoCent' => 5000)),
			$this->mitglied(array('memberId' => '222', 'mitglied' => false)),
		), $this->vorgaben(array('modus' => Auswahl::FEST, 'betragFest' => 3600)));

		$this->assertCount(1, $arrErgebnis['posten']);
		$this->assertSame(3600, $arrErgebnis['posten'][0]['betrag']);
		$this->assertSame(3600, $arrErgebnis['summe']);
		$this->assertSame('keine laufende Mitgliedschaft am Fälligkeitstag', $arrErgebnis['uebersprungen'][0]['grund']);
		$this->assertSame('222', $arrErgebnis['uebersprungen'][0]['bdfNummer']);
	}

	/**
	 * Wer nicht eingezogen werden kann, steht mit Grund auf der Liste.
	 *
	 * @return void
	 */
	public function testUebersprungeneMitGrund(): void
	{
		$arrErgebnis = Auswahl::posten(array
		(
			$this->mitglied(array('verstorben' => true)),
			$this->mitglied(array('memberId' => '')),
			$this->mitglied(array('iban' => '')),
			$this->mitglied(array('iban' => 'DE89370400440532013001')),
			$this->mitglied(array('bic' => 'XYZ')),
			$this->mitglied(array('mandatsdatum' => 0)),
			$this->mitglied(array('mandatsdatum' => 20270201)),
		), $this->vorgaben());

		$this->assertSame(array(), $arrErgebnis['posten']);
		$this->assertSame(0, $arrErgebnis['summe']);
		$this->assertSame(
			array
			(
				'verstorben',
				'keine BdF-Nummer, daher keine Mandatsreferenz',
				'keine IBAN eingetragen',
				'IBAN ungültig (DE89370400440532013001)',
				'BIC ungültig (XYZ)',
				'kein Datum der Mandatsunterschrift eingetragen',
				'Mandat erst nach dem Fälligkeitstag unterschrieben',
			),
			array_column($arrErgebnis['uebersprungen'], 'grund')
		);
		$this->assertSame('Mustermann, Erika', $arrErgebnis['uebersprungen'][0]['name']);
	}

	/**
	 * Das Ersatzdatum gilt nur für Mitglieder ohne eingetragenes Datum.
	 *
	 * @return void
	 */
	public function testErsatzdatum(): void
	{
		$arrErgebnis = Auswahl::posten(array
		(
			$this->mitglied(array('mandatsdatum' => 0)),
			$this->mitglied(array('memberId' => '222')),
		), $this->vorgaben(array('ersatzdatum' => 20131101)));

		$this->assertSame('2013-11-01', $arrErgebnis['posten'][0]['mandatsdatum']);
		$this->assertSame('2020-03-01', $arrErgebnis['posten'][1]['mandatsdatum']);
	}

	/**
	 * Beim Nenngeld trägt die Mandatsreferenz „-NG“, auch in der
	 * Ende-zu-Ende-Kennung; eingezogen wird der offene Saldo.
	 *
	 * @return void
	 */
	public function testNenngeldMitEigenerMandatsreferenz(): void
	{
		$arrErgebnis = Auswahl::posten(array
		(
			$this->mitglied(array('saldoCent' => -1500)),
			$this->mitglied(array('memberId' => '222', 'saldoCent' => 0)),
		), $this->vorgaben(array('konto' => Auswahl::NENNGELD, 'zweck' => 'Nenngeld BdF')));

		$this->assertCount(1, $arrErgebnis['posten']);
		$this->assertSame('BDF-12345-NG', $arrErgebnis['posten'][0]['mandat']);
		$this->assertSame('BDF-12345-NG-20270115', $arrErgebnis['posten'][0]['endToEnd']);
		$this->assertSame(1500, $arrErgebnis['posten'][0]['betrag']);
		$this->assertSame(1, $arrErgebnis['ohneBetrag']);

		// Ohne Angabe des Kontos bleibt es beim Beitrag
		$this->assertSame('BDF-12345', Auswahl::posten(array($this->mitglied()), $this->vorgaben())['posten'][0]['mandat']);
	}

	/**
	 * Eingetippte Beträge in deutscher und technischer Schreibweise.
	 *
	 * @return void
	 */
	public function testCentAusEingabe(): void
	{
		$this->assertSame(3000, Auswahl::centAusEingabe('30'));
		$this->assertSame(3000, Auswahl::centAusEingabe('30,00 €'));
		$this->assertSame(3050, Auswahl::centAusEingabe('30.5'));
		$this->assertSame(123450, Auswahl::centAusEingabe('1.234,50'));
		$this->assertSame(0, Auswahl::centAusEingabe('dreißig'));
		$this->assertSame(0, Auswahl::centAusEingabe(''));
	}

	/**
	 * JJJJMMTT wird JJJJ-MM-TT.
	 *
	 * @return void
	 */
	public function testIsoDatum(): void
	{
		$this->assertSame('2027-01-05', Auswahl::isoDatum(20270105));
	}
}
