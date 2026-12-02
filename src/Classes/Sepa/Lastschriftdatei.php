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
 * Schreibt eine SEPA-Sammellastschrift im Format pain.008.001.08.
 *
 * Das ist die Datei, die der Schatzmeister in StarMoney Business unter
 * „Sammellastschrift → Import → SEPA-XML“ einliest; StarMoney zeigt sie als
 * Sammellastschrift mit allen Einzelposten an. Die Version 008.001.08 ist
 * die, die die Banken inzwischen verlangen; die alte 008.001.02 lehnen sie
 * ab.
 *
 * Die Klasse rechnet nur und kennt weder Datenbank noch Contao. Die Angaben
 * kommen geprüft herein (@see Zeichen, Auswahl): Ein Posten, der hier
 * ankommt, gehört in die Datei.
 *
 * Beträge werden in Cent gerechnet, damit sich beim Aufsummieren keine
 * Rundungsfehler einschleichen — die Kontrollsumme der Datei muss auf den
 * Cent stimmen, sonst weist die Bank die Datei zurück.
 */
final class Lastschriftdatei
{
	/**
	 * Namensraum des Formats.
	 */
	public const NAMENSRAUM = 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08';

	/**
	 * Erstlastschrift: das erste Mal unter einem Mandat.
	 */
	public const ERST = 'FRST';

	/**
	 * Folgelastschrift. Seit November 2016 dürfen auch erste Lastschriften
	 * als Folgelastschrift laufen; die Unterscheidung verlangt keine Bank mehr.
	 */
	public const FOLGE = 'RCUR';

	/**
	 * Erzeugt die Datei.
	 *
	 * @param array{name: string, iban: string, bic: string, glaeubigerId: string, faelligkeit: string, sequenz: string, nachrichtId: string, erstellt: int} $arrAuftrag
	 *        Der Auftraggeber (das Vereinskonto, auf das eingezogen wird) und
	 *        die Angaben zum Lauf: Fälligkeit als JJJJ-MM-TT, Sequenz (ERST
	 *        oder FOLGE), eine eindeutige Kennung der Datei, Erstellungszeit
	 * @param array<int, array{name: string, iban: string, bic: string, betrag: int, mandat: string, mandatsdatum: string, endToEnd: string, zweck: string}> $arrPosten
	 *        Die Lastschriften; Betrag in Cent, Mandatsdatum als JJJJ-MM-TT.
	 *        Ein leerer BIC wird als „NOTPROVIDED“ geschrieben — im
	 *        SEPA-Raum genügt die IBAN
	 *
	 * @return string Die Datei als XML in UTF-8
	 */
	public static function erzeuge(array $arrAuftrag, array $arrPosten): string
	{
		$intSumme = 0;

		foreach ($arrPosten as $arrEiner)
		{
			$intSumme += $arrEiner['betrag'];
		}

		$objDokument = new \DOMDocument('1.0', 'UTF-8');
		$objDokument->formatOutput = true;

		$objWurzel = $objDokument->createElementNS(self::NAMENSRAUM, 'Document');
		$objWurzel->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
		$objDokument->appendChild($objWurzel);

		$objAuftrag = self::kind($objWurzel, 'CstmrDrctDbtInitn');

		// Kopf der Datei
		$objKopf = self::kind($objAuftrag, 'GrpHdr');
		self::kind($objKopf, 'MsgId', $arrAuftrag['nachrichtId']);
		self::kind($objKopf, 'CreDtTm', date('Y-m-d\TH:i:s', $arrAuftrag['erstellt']));
		self::kind($objKopf, 'NbOfTxs', (string) \count($arrPosten));
		self::kind($objKopf, 'CtrlSum', self::betrag($intSumme));
		self::kind(self::kind($objKopf, 'InitgPty'), 'Nm', $arrAuftrag['name']);

		// Ein Zahlungsblock: alle Posten mit demselben Fälligkeitstag
		$objBlock = self::kind($objAuftrag, 'PmtInf');
		self::kind($objBlock, 'PmtInfId', $arrAuftrag['nachrichtId'].'-1');
		self::kind($objBlock, 'PmtMtd', 'DD');
		self::kind($objBlock, 'BtchBookg', 'true');
		self::kind($objBlock, 'NbOfTxs', (string) \count($arrPosten));
		self::kind($objBlock, 'CtrlSum', self::betrag($intSumme));

		$objArt = self::kind($objBlock, 'PmtTpInf');
		self::kind(self::kind($objArt, 'SvcLvl'), 'Cd', 'SEPA');
		self::kind(self::kind($objArt, 'LclInstrm'), 'Cd', 'CORE');
		self::kind($objArt, 'SeqTp', $arrAuftrag['sequenz']);

		self::kind($objBlock, 'ReqdColltnDt', $arrAuftrag['faelligkeit']);
		self::kind(self::kind($objBlock, 'Cdtr'), 'Nm', $arrAuftrag['name']);
		self::kind(self::kind(self::kind($objBlock, 'CdtrAcct'), 'Id'), 'IBAN', $arrAuftrag['iban']);
		self::bank($objBlock, 'CdtrAgt', $arrAuftrag['bic']);
		self::kind($objBlock, 'ChrgBr', 'SLEV');

		$objGlaeubiger = self::kind(self::kind(self::kind(self::kind($objBlock, 'CdtrSchmeId'), 'Id'), 'PrvtId'), 'Othr');
		self::kind($objGlaeubiger, 'Id', $arrAuftrag['glaeubigerId']);
		self::kind(self::kind($objGlaeubiger, 'SchmeNm'), 'Prtry', 'SEPA');

		foreach ($arrPosten as $arrEiner)
		{
			$objPosten = self::kind($objBlock, 'DrctDbtTxInf');
			self::kind(self::kind($objPosten, 'PmtId'), 'EndToEndId', $arrEiner['endToEnd']);
			self::kind($objPosten, 'InstdAmt', self::betrag($arrEiner['betrag']))->setAttribute('Ccy', 'EUR');

			$objMandat = self::kind(self::kind($objPosten, 'DrctDbtTx'), 'MndtRltdInf');
			self::kind($objMandat, 'MndtId', $arrEiner['mandat']);
			self::kind($objMandat, 'DtOfSgntr', $arrEiner['mandatsdatum']);

			self::bank($objPosten, 'DbtrAgt', $arrEiner['bic']);
			self::kind(self::kind($objPosten, 'Dbtr'), 'Nm', $arrEiner['name']);
			self::kind(self::kind(self::kind($objPosten, 'DbtrAcct'), 'Id'), 'IBAN', $arrEiner['iban']);
			self::kind(self::kind($objPosten, 'RmtInf'), 'Ustrd', $arrEiner['zweck']);
		}

		return (string) $objDokument->saveXML();
	}

	/**
	 * Schreibt einen Betrag in Cent so, wie das Format ihn verlangt: mit Punkt und zwei Stellen.
	 *
	 * @param int $intCent Der Betrag in Cent
	 *
	 * @return string Etwa „30.00“
	 */
	public static function betrag(int $intCent): string
	{
		return sprintf('%d.%02d', intdiv($intCent, 100), $intCent % 100);
	}

	/**
	 * Hängt ein Element an.
	 *
	 * @param \DOMElement $objEltern Das Elternelement
	 * @param string      $strName   Der Name des neuen Elements
	 * @param string|null $strText   Sein Text; null für ein Element, das nur weitere Elemente enthält
	 *
	 * @return \DOMElement Das neue Element
	 */
	private static function kind(\DOMElement $objEltern, string $strName, ?string $strText = null): \DOMElement
	{
		$objElement = $objEltern->ownerDocument->createElementNS(self::NAMENSRAUM, $strName);

		if (null !== $strText)
		{
			// Als Textknoten, damit DOM die Zeichen selbst maskiert
			$objElement->appendChild($objEltern->ownerDocument->createTextNode($strText));
		}

		$objEltern->appendChild($objElement);

		return $objElement;
	}

	/**
	 * Hängt die Angabe zu einer Bank an: den BIC oder, wenn keiner da ist, „NOTPROVIDED“.
	 *
	 * @param \DOMElement $objEltern Das Elternelement
	 * @param string      $strName   CdtrAgt oder DbtrAgt
	 * @param string      $strBic    Der BIC; leer, wenn keiner bekannt ist
	 *
	 * @return void
	 */
	private static function bank(\DOMElement $objEltern, string $strName, string $strBic): void
	{
		$objInstitut = self::kind(self::kind($objEltern, $strName), 'FinInstnId');

		if ('' !== $strBic)
		{
			self::kind($objInstitut, 'BICFI', $strBic);

			return;
		}

		self::kind(self::kind($objInstitut, 'Othr'), 'Id', 'NOTPROVIDED');
	}
}
