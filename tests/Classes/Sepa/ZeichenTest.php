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
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen;

/**
 * Prüft Zeichensatz, IBAN, BIC, Gläubiger-ID und Mandatsreferenz.
 *
 * Die IBAN und die Gläubiger-ID sind die Beispielwerte, die Banken und
 * Bundesbank in ihren Unterlagen verwenden; sie gehören keinem Mitglied.
 */
class ZeichenTest extends TestCase
{
	/**
	 * Umlaute werden umschrieben, Fremdzeichen fallen weg, & wird +.
	 *
	 * @return void
	 */
	public function testTextBringtNamenInDenSepaZeichensatz(): void
	{
		$this->assertSame('Mueller-Luedenscheidt, Guenther', Zeichen::text('Müller-Lüdenscheidt, Günther', 70));
		$this->assertSame('Strasse', Zeichen::text('Straße', 70));
		$this->assertSame('Jose Garcia', Zeichen::text('José García', 70));
		$this->assertSame('Schach + Co', Zeichen::text('Schach & Co', 70));
		$this->assertSame('a b', Zeichen::text("a\t@ ;b", 70));
		$this->assertSame('', Zeichen::text('@@@', 70));
	}

	/**
	 * Die Länge wird gekappt, ohne ein Leerzeichen am Ende stehen zu lassen.
	 *
	 * @return void
	 */
	public function testTextKapptAufDieHoechstlaenge(): void
	{
		$this->assertSame('Mitglieds', Zeichen::text('Mitglieds beitrag', 10));
		$this->assertSame(140, \strlen(Zeichen::text(str_repeat('x', 200), 140)));
	}

	/**
	 * Eingetippte IBANs werden zur Datenform; die Prüfziffer wird gerechnet.
	 *
	 * @return void
	 */
	public function testIban(): void
	{
		$this->assertSame('DE02120300000000202051', Zeichen::iban(' de02 1203 0000 0000 2020 51 '));
		$this->assertTrue(Zeichen::ibanGueltig('DE02120300000000202051'));
		$this->assertTrue(Zeichen::ibanGueltig('DE89370400440532013000'));
		$this->assertTrue(Zeichen::ibanGueltig('AT611904300234573201'));

		// Eine vertauschte Ziffer fällt durch die Prüfziffer
		$this->assertFalse(Zeichen::ibanGueltig('DE02120300000000202015'));
		$this->assertFalse(Zeichen::ibanGueltig(''));
		$this->assertFalse(Zeichen::ibanGueltig('DE02 1203 0000 0000 2020 51'));
	}

	/**
	 * BIC mit 8 oder 11 Zeichen.
	 *
	 * @return void
	 */
	public function testBic(): void
	{
		$this->assertSame('BYLADEM1001', Zeichen::bic('byla dem1 001'));
		$this->assertTrue(Zeichen::bicGueltig('BYLADEM1001'));
		$this->assertTrue(Zeichen::bicGueltig('COBADEFF'));
		$this->assertFalse(Zeichen::bicGueltig('COBADEF'));
		$this->assertFalse(Zeichen::bicGueltig('12LADEM1001'));
	}

	/**
	 * Die Gläubiger-ID rechnet ohne den Geschäftsbereich.
	 *
	 * @return void
	 */
	public function testGlaeubigerId(): void
	{
		$this->assertTrue(Zeichen::glaeubigerIdGueltig('DE98ZZZ09999999999'));
		$this->assertTrue(Zeichen::glaeubigerIdGueltig('de98 zzz0 9999 9999 99'));

		// Der Geschäftsbereich zählt nicht mit: ein anderer ändert nichts
		$this->assertTrue(Zeichen::glaeubigerIdGueltig('DE98ABC09999999999'));
		$this->assertFalse(Zeichen::glaeubigerIdGueltig('DE97ZZZ09999999999'));
		$this->assertFalse(Zeichen::glaeubigerIdGueltig(''));
	}

	/**
	 * Mandatsreferenz „BDF-“ plus BdF-Nummer, führende Nullen bleiben.
	 *
	 * @return void
	 */
	public function testMandatsreferenz(): void
	{
		$this->assertSame('BDF-12345', Zeichen::mandatsreferenz('12345'));
		$this->assertSame('BDF-00815', Zeichen::mandatsreferenz(' 00815 '));
		$this->assertSame('', Zeichen::mandatsreferenz(''));
		$this->assertSame('', Zeichen::mandatsreferenz('G-123'));
		// Nenngeld: eigenes Mandat, eigene Referenz
		$this->assertSame('BDF-12345-NG', Zeichen::mandatsreferenz('12345', 'NG'));
		$this->assertSame('', Zeichen::mandatsreferenz('', 'NG'));
	}
}
