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
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Lastschriftdatei;

/**
 * Prüft die erzeugte Datei gegen das amtliche Schema pain.008.001.08.
 *
 * Das Schema liegt unter tests/Fixtures (Herkunft dort in der LIESMICH.md).
 * Besteht eine Datei das Schema, nimmt StarMoney sie an; Fehler in Reihenfolge
 * oder Pflichtfeldern fielen hier sofort auf.
 */
class LastschriftdateiTest extends TestCase
{
	/**
	 * Liefert einen Auftrag mit erfundenem Vereinskonto.
	 *
	 * @param string $strBic Der BIC des Vereinskontos; leer schreibt „NOTPROVIDED“
	 *
	 * @return array<string, mixed> Die Angaben, die erzeuge() erwartet
	 */
	private function auftrag(string $strBic = 'BYLADEM1001'): array
	{
		return array
		(
			'name'         => 'Beispielverein',
			'iban'         => 'DE02120300000000202051',
			'bic'          => $strBic,
			'glaeubigerId' => 'DE98ZZZ09999999999',
			'faelligkeit'  => '2027-01-15',
			'sequenz'      => Lastschriftdatei::FOLGE,
			'nachrichtId'  => 'BDF-SEPA-20270105120000',
			'erstellt'     => mktime(12, 0, 0, 1, 5, 2027),
		);
	}

	/**
	 * Liefert zwei erfundene Posten, einer mit BIC, einer ohne.
	 *
	 * @return array<int, array<string, mixed>> Die Posten
	 */
	private function posten(): array
	{
		return array
		(
			array('name' => 'Erika Mustermann', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX', 'betrag' => 3000, 'mandat' => 'BDF-12345', 'mandatsdatum' => '2020-03-01', 'endToEnd' => 'BDF-12345-20270115', 'zweck' => 'Mitgliedsbeitrag BdF 2027'),
			array('name' => 'Max Mustermann', 'iban' => 'AT611904300234573201', 'bic' => '', 'betrag' => 1505, 'mandat' => 'BDF-00815', 'mandatsdatum' => '2024-11-30', 'endToEnd' => 'BDF-00815-20270115', 'zweck' => 'Mitgliedsbeitrag BdF 2027'),
		);
	}

	/**
	 * Lädt eine erzeugte Datei und prüft sie gegen das Schema.
	 *
	 * @param string $strXml Die Datei
	 *
	 * @return \DOMDocument Die geladene Datei für weitere Prüfungen
	 */
	private function pruefeSchema(string $strXml): \DOMDocument
	{
		$objDokument = new \DOMDocument();
		$this->assertTrue($objDokument->loadXML($strXml));

		$blnAlt = libxml_use_internal_errors(true);
		$blnGueltig = $objDokument->schemaValidate(__DIR__.'/../../Fixtures/pain.008.001.08.xsd');
		$arrFehler = array_map(static function ($objFehler) { return trim($objFehler->message); }, libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($blnAlt);

		$this->assertTrue($blnGueltig, implode("\n", $arrFehler));

		return $objDokument;
	}

	/**
	 * Die Datei besteht das Schema, Anzahl und Kontrollsumme stimmen.
	 *
	 * @return void
	 */
	public function testDateiBestehtDasSchema(): void
	{
		$objDokument = $this->pruefeSchema(Lastschriftdatei::erzeuge($this->auftrag(), $this->posten()));
		$objXPath = new \DOMXPath($objDokument);
		$objXPath->registerNamespace('p', Lastschriftdatei::NAMENSRAUM);

		$this->assertSame('2', $objXPath->evaluate('string(/p:Document/p:CstmrDrctDbtInitn/p:GrpHdr/p:NbOfTxs)'));
		$this->assertSame('45.05', $objXPath->evaluate('string(/p:Document/p:CstmrDrctDbtInitn/p:GrpHdr/p:CtrlSum)'));
		$this->assertSame('45.05', $objXPath->evaluate('string(//p:PmtInf/p:CtrlSum)'));
		$this->assertSame('2027-01-15', $objXPath->evaluate('string(//p:PmtInf/p:ReqdColltnDt)'));
		$this->assertSame('RCUR', $objXPath->evaluate('string(//p:PmtInf/p:PmtTpInf/p:SeqTp)'));
		$this->assertSame('DE98ZZZ09999999999', $objXPath->evaluate('string(//p:CdtrSchmeId//p:Othr/p:Id)'));
		$this->assertSame('BDF-00815', $objXPath->evaluate('string(//p:DrctDbtTxInf[2]//p:MndtId)'));
		$this->assertSame('15.05', $objXPath->evaluate('string(//p:DrctDbtTxInf[2]/p:InstdAmt)'));
		$this->assertSame('EUR', $objXPath->evaluate('string(//p:DrctDbtTxInf[2]/p:InstdAmt/@Ccy)'));

		// Ohne BIC: NOTPROVIDED statt eines leeren BICFI
		$this->assertSame('NOTPROVIDED', $objXPath->evaluate('string(//p:DrctDbtTxInf[2]/p:DbtrAgt/p:FinInstnId/p:Othr/p:Id)'));
		$this->assertSame('COBADEFFXXX', $objXPath->evaluate('string(//p:DrctDbtTxInf[1]/p:DbtrAgt/p:FinInstnId/p:BICFI)'));
	}

	/**
	 * Auch ohne BIC des Vereinskontos und als Erstlastschrift gültig.
	 *
	 * @return void
	 */
	public function testOhneBicUndAlsErstlastschrift(): void
	{
		$arrAuftrag = $this->auftrag('');
		$arrAuftrag['sequenz'] = Lastschriftdatei::ERST;

		$this->pruefeSchema(Lastschriftdatei::erzeuge($arrAuftrag, $this->posten()));
	}

	/**
	 * Sonderzeichen werden vom DOM maskiert, nicht roh geschrieben.
	 *
	 * @return void
	 */
	public function testZeichenWerdenMaskiert(): void
	{
		$arrPosten = $this->posten();
		$arrPosten[0]['zweck'] = "Beitrag 'A' + (B)";

		$strXml = Lastschriftdatei::erzeuge($this->auftrag(), $arrPosten);
		$this->pruefeSchema($strXml);
		$this->assertStringContainsString('<Ustrd>Beitrag \'A\' + (B)</Ustrd>', $strXml);
	}

	/**
	 * Beträge mit Punkt und zwei Nachkommastellen.
	 *
	 * @return void
	 */
	public function testBetrag(): void
	{
		$this->assertSame('30.00', Lastschriftdatei::betrag(3000));
		$this->assertSame('0.05', Lastschriftdatei::betrag(5));
		$this->assertSame('1234.50', Lastschriftdatei::betrag(123450));
	}
}
