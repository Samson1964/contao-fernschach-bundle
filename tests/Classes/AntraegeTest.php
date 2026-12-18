<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Tests\Classes;

use PHPUnit\Framework\TestCase;
use Schachbulle\ContaoFernschachBundle\Classes\Antraege;

/**
 * Prüft die Regeln der Morgen-E-Mail: was als neu und was als lange offen gilt,
 * wie die Zusammenfassung lautet und was in der E-Mail steht.
 *
 * Alle Personen sind erfunden.
 */
class AntraegeTest extends TestCase
{
	/**
	 * Fester Bezugszeitpunkt: 18.12.2026, 08:00 Uhr Ortszeit.
	 */
	private const JETZT = 1797577200;

	/**
	 * Setzt die Zeitzone fest, damit Datumsangaben nicht vom Rechner abhängen.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		date_default_timezone_set('Europe/Berlin');
	}

	/**
	 * Baut eine Datenbankzeile eines Antrags.
	 *
	 * @param int    $intId      ID des Datensatzes
	 * @param string $strName    Nachname
	 * @param int    $intStunden Wie viele Stunden vor JETZT der Antrag einging; -1 für unbekannt
	 *
	 * @return array<string, mixed> Die Zeile, wie die Datenbank sie liefert
	 */
	private function zeile(int $intId, string $strName, int $intStunden): array
	{
		return array('id' => (string) $intId, 'nachname' => $strName, 'vorname' => 'Erika', 'antragDatum' => $intStunden < 0 ? '0' : (string) (self::JETZT - $intStunden * 3600));
	}

	/**
	 * Unter 24 Stunden ist neu, über drei Tage lange offen, dazwischen keins von beiden.
	 *
	 * @return void
	 */
	public function testEinordnenNachAlter(): void
	{
		$arrOffen = Antraege::einordnen(array
		(
			$this->zeile(1, 'Muster', 2),
			$this->zeile(2, 'Beispiel', 30),
			$this->zeile(3, 'Probe', 73),
			$this->zeile(4, 'Ohnedatum', -1),
		), self::JETZT);

		$this->assertSame(array(true, false, false, false), array_column($arrOffen, 'neu'));
		$this->assertSame(array(false, false, true, false), array_column($arrOffen, 'lange'));
		$this->assertSame(array(0, 1, 3, 0), array_column($arrOffen, 'tage'));
		$this->assertSame('Muster, Erika', $arrOffen[0]['name']);
		$this->assertSame(1, $arrOffen[0]['id']);
	}

	/**
	 * Genau 72 Stunden sind noch nicht „länger als 3 Tage“.
	 *
	 * @return void
	 */
	public function testGrenzeLangeOffen(): void
	{
		$arrOffen = Antraege::einordnen(array($this->zeile(1, 'Muster', 72)), self::JETZT);

		$this->assertFalse($arrOffen[0]['lange']);
	}

	/**
	 * Die Zusammenfassung in Einzahl und Mehrzahl.
	 *
	 * @return void
	 */
	public function testZusammenfassung(): void
	{
		$this->assertSame('', Antraege::zusammenfassung(array()));

		$this->assertSame('1 offener Antrag auf Mitgliedschaft (neu)', Antraege::zusammenfassung(Antraege::einordnen(array($this->zeile(1, 'Muster', 2)), self::JETZT)));
		$this->assertSame('1 offener Antrag auf Mitgliedschaft', Antraege::zusammenfassung(Antraege::einordnen(array($this->zeile(1, 'Muster', 30)), self::JETZT)));

		$arrOffen = Antraege::einordnen(array
		(
			$this->zeile(1, 'Muster', 2),
			$this->zeile(2, 'Beispiel', 100),
			$this->zeile(3, 'Probe', 200),
		), self::JETZT);

		$this->assertSame('3 offene Anträge auf Mitgliedschaft, davon 1 neu und 2 länger als 3 Tage offen', Antraege::zusammenfassung($arrOffen));
	}

	/**
	 * Die E-Mail enthält Name, Eingang und Link, hebt lange offene hervor und
	 * verrät nichts weiter über die Person.
	 *
	 * @return void
	 */
	public function testMorgenmail(): void
	{
		$arrOffen = Antraege::einordnen(array
		(
			$this->zeile(7, 'Muster', 2),
			$this->zeile(8, 'Beispiel', 100),
		), self::JETZT);

		$arrMail = Antraege::morgenmail($arrOffen, static function (int $intId): string
		{
			return 'https://beispiel.test/contao?do=fernschach-spieler&act=edit&id='.$intId;
		});

		$this->assertSame('BdF-Verwaltung: 2 offene Anträge auf Mitgliedschaft, davon 1 neu und 1 länger als 3 Tage offen', $arrMail['betreff']);

		$this->assertStringContainsString('<b>Muster, Erika</b>, eingegangen am 18.12.2026, Zustimmung fehlt (0 von 2), neu', $arrMail['html']);
		$this->assertStringContainsString('href="https://beispiel.test/contao?do=fernschach-spieler&amp;act=edit&amp;id=7"', $arrMail['html']);
		$this->assertStringContainsString('<li style="color:#b00000"><b>Beispiel, Erika</b>, <b>eingegangen am 14.12.2026, Zustimmung fehlt (0 von 2), seit 4 Tagen offen</b>', $arrMail['html']);

		$this->assertStringContainsString("- Beispiel, Erika, eingegangen am 14.12.2026, Zustimmung fehlt (0 von 2), seit 4 Tagen offen\n  https://beispiel.test/contao?do=fernschach-spieler&act=edit&id=8\n", $arrMail['text']);
		$this->assertStringContainsString('Auf diese E-Mail muss niemand antworten.', $arrMail['text']);
	}

	/**
	 * Sonderzeichen im Namen werden in der HTML-Fassung maskiert.
	 *
	 * @return void
	 */
	public function testMorgenmailMaskiertNamen(): void
	{
		$arrOffen = Antraege::einordnen(array($this->zeile(1, '<b>Böse</b>', 2)), self::JETZT);
		$arrMail = Antraege::morgenmail($arrOffen, static function (int $intId): string
		{
			return 'https://beispiel.test/?id='.$intId;
		});

		$this->assertStringNotContainsString('<b>Böse</b>', $arrMail['html']);
	}

	/**
	 * Protokollzeile und Bezeichnungen der Stufen.
	 *
	 * @return void
	 */
	public function testProtokollUndStatus(): void
	{
		$this->assertSame("18.12.2026 08:00 Antrag eingegangen\n", Antraege::protokollzeile('Antrag eingegangen', self::JETZT));
		$this->assertSame('kein Antrag', Antraege::statusname(''));
		$this->assertSame('Antrag eingegangen', Antraege::statusname(Antraege::EINGEGANGEN));
		$this->assertSame('irgendwas', Antraege::statusname('irgendwas'));
		$this->assertSame(array('eingegangen', 'zugestimmt', 'aufgenommen', 'abgelehnt', 'uebernommen'), array_keys(Antraege::STATUS));
	}
}
