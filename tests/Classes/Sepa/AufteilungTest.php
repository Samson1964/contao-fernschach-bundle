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
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Aufteilung;
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Lastschriftdatei;

/**
 * Prüft das Aufteilen einer Sammellastschrift auf mehrere Dateien.
 *
 * Alle Personen sind erfunden; die IBAN ist der Beispielwert aus den
 * Unterlagen der Banken.
 */
class AufteilungTest extends TestCase
{
	/**
	 * Baut erfundene Posten mit den Beträgen 1,00 €, 2,00 €, 3,00 € …
	 *
	 * @param int $intAnzahl Wie viele
	 *
	 * @return array<int, array<string, mixed>> Die Posten, wie Auswahl::posten() sie liefert
	 */
	private function posten(int $intAnzahl): array
	{
		$arrPosten = array();

		for ($i = 1; $i <= $intAnzahl; ++$i)
		{
			$strMandat = 'BDF-'.(90000 + $i);
			$arrPosten[] = array('name' => 'Erfunden '.$i, 'iban' => 'DE89370400440532013000', 'bic' => '', 'betrag' => 100 * $i, 'mandat' => $strMandat, 'mandatsdatum' => '2020-03-01', 'endToEnd' => $strMandat.'-20270115', 'zweck' => 'Mitgliedsbeitrag BdF 2027', 'bdfNummer' => (string) (90000 + $i));
		}

		return $arrPosten;
	}

	/**
	 * 45 Posten zu je 20: drei Dateien mit 20, 20 und 5, Reihenfolge erhalten.
	 *
	 * @return void
	 */
	public function testTeilt(): void
	{
		$arrPakete = Aufteilung::teile($this->posten(45), 20);

		$this->assertSame(array(20, 20, 5), array_map('count', $arrPakete));
		$this->assertSame('BDF-90001', $arrPakete[0][0]['mandat']);
		$this->assertSame('BDF-90021', $arrPakete[1][0]['mandat']);
		$this->assertSame('BDF-90045', $arrPakete[2][4]['mandat']);
	}

	/**
	 * 0 (und alles darunter) heißt alle in eine Datei; genau aufgehende
	 * Teilung erzeugt keine leere letzte Datei; ohne Posten keine Datei.
	 *
	 * @return void
	 */
	public function testGrenzfaelle(): void
	{
		$this->assertSame(array(45), array_map('count', Aufteilung::teile($this->posten(45), 0)));
		$this->assertSame(array(45), array_map('count', Aufteilung::teile($this->posten(45), -1)));
		$this->assertSame(array(20, 20), array_map('count', Aufteilung::teile($this->posten(40), 20)));
		$this->assertSame(array(3), array_map('count', Aufteilung::teile($this->posten(3), 20)));
		$this->assertSame(array(), Aufteilung::teile(array(), 20));
	}

	/**
	 * Die Übersicht nennt Anzahl und Summe je Datei; zusammen ergeben sie
	 * den ganzen Lauf.
	 *
	 * @return void
	 */
	public function testUebersicht(): void
	{
		$arrUebersicht = Aufteilung::uebersicht(Aufteilung::teile($this->posten(5), 2));

		// 1+2 = 3 €, 3+4 = 7 €, 5 = 5 €
		$this->assertSame(array(array('anzahl' => 2, 'summe' => 300), array('anzahl' => 2, 'summe' => 700), array('anzahl' => 1, 'summe' => 500)), $arrUebersicht);
	}

	/**
	 * Nummern nur bei mehreren Teilen, mit führenden Nullen.
	 *
	 * @return void
	 */
	public function testNummeriere(): void
	{
		$this->assertSame('BDF-SEPA-20270105120000', Aufteilung::nummeriere('BDF-SEPA-20270105120000', 1, 1));
		$this->assertSame('BDF-SEPA-20270105120000-03', Aufteilung::nummeriere('BDF-SEPA-20270105120000', 3, 5));
		$this->assertSame('x-007', Aufteilung::nummeriere('x', 7, 120));
	}

	/**
	 * Das ZIP-Archiv enthält die Dateien unverändert, und die temporäre Datei
	 * ist danach wieder weg.
	 *
	 * @return void
	 */
	public function testZip(): void
	{
		$intVorher = \count(glob(sys_get_temp_dir().'/sepa*') ?: array());
		$strZip = Aufteilung::zip(array('a-01.xml' => '<a/>', 'a-02.xml' => "<b>Ä</b>"));

		$this->assertSame($intVorher, \count(glob(sys_get_temp_dir().'/sepa*') ?: array()));

		$strDatei = tempnam(sys_get_temp_dir(), 'test');
		file_put_contents($strDatei, $strZip);
		$objZip = new \ZipArchive();
		$this->assertTrue($objZip->open($strDatei));
		$this->assertSame(2, $objZip->numFiles);
		$this->assertSame('<a/>', $objZip->getFromName('a-01.xml'));
		$this->assertSame('<b>Ä</b>', $objZip->getFromName('a-02.xml'));
		$objZip->close();
		unlink($strDatei);
	}

	/**
	 * Ein aufgeteilter Lauf ergibt lauter gültige Dateien mit verschiedenen
	 * Kennungen, die zusammen genau alle Posten und die ganze Summe enthalten.
	 *
	 * @return void
	 */
	public function testAufgeteilteDateienBestehenDasSchema(): void
	{
		$arrPakete = Aufteilung::teile($this->posten(45), 20);
		$arrKennungen = array();
		$intPosten = 0;
		$fltSumme = 0.0;

		foreach ($arrPakete as $intIndex => $arrPaket)
		{
			$strXml = Lastschriftdatei::erzeuge(array
			(
				'name'         => 'Beispielverein',
				'iban'         => 'DE02120300000000202051',
				'bic'          => '',
				'glaeubigerId' => 'DE98ZZZ09999999999',
				'faelligkeit'  => '2027-01-15',
				'sequenz'      => Lastschriftdatei::FOLGE,
				'nachrichtId'  => Aufteilung::nummeriere('BDF-SEPA-NG-20270105120000', $intIndex + 1, \count($arrPakete)),
				'erstellt'     => mktime(12, 0, 0, 1, 5, 2027),
			), $arrPaket);

			$objDokument = new \DOMDocument();
			$this->assertTrue($objDokument->loadXML($strXml));
			$blnAlt = libxml_use_internal_errors(true);
			$blnGueltig = $objDokument->schemaValidate(__DIR__.'/../../Fixtures/pain.008.001.08.xsd');
			$strFehler = implode("\n", array_map(static function ($objFehler) { return trim($objFehler->message); }, libxml_get_errors()));
			libxml_clear_errors();
			libxml_use_internal_errors($blnAlt);
			$this->assertTrue($blnGueltig, $strFehler);

			$objXPath = new \DOMXPath($objDokument);
			$objXPath->registerNamespace('p', Lastschriftdatei::NAMENSRAUM);
			$arrKennungen[] = $objXPath->evaluate('string(//p:GrpHdr/p:MsgId)');
			$arrKennungen[] = $objXPath->evaluate('string(//p:PmtInf/p:PmtInfId)');
			$intPosten += (int) $objXPath->evaluate('string(//p:GrpHdr/p:NbOfTxs)');
			$fltSumme += (float) $objXPath->evaluate('string(//p:GrpHdr/p:CtrlSum)');
		}

		$this->assertSame('BDF-SEPA-NG-20270105120000-01', $arrKennungen[0]);
		$this->assertSame($arrKennungen, array_values(array_unique($arrKennungen)), 'Kennungen doppelt');
		$this->assertSame(45, $intPosten);
		// 1 + 2 + … + 45 Euro = 1035 Euro
		$this->assertSame(1035.0, round($fltSumme, 2));
	}
}
