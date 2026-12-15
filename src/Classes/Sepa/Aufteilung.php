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
 * Teilt eine Sammellastschrift auf mehrere Dateien auf und packt sie zusammen.
 *
 * Der Schatzmeister gibt vor, wie viele Lastschriften höchstens in eine Datei
 * kommen (0 = alle in eine). So bleibt jeder Auftrag in StarMoney und bei der
 * Bank überschaubar, und eine zurückgewiesene Datei betrifft nicht gleich alle
 * Mitglieder.
 *
 * Jede Datei ist ein vollständiger, eigener Auftrag mit eigener Kennung. Die
 * Bank weist eine Datei zurück, deren Kennung (MsgId) sie schon kennt — die
 * Teile eines Laufs heißen deshalb „…-01“, „…-02“ usw.
 *
 * Die Klasse kennt weder Datenbank noch Contao.
 */
final class Aufteilung
{
	/**
	 * Vorgabe für die Zahl der Lastschriften je Datei.
	 */
	public const VORGABE = 20;

	/**
	 * Teilt die Posten in Pakete.
	 *
	 * Die Reihenfolge bleibt erhalten: Das erste Paket enthält die ersten
	 * Posten der Vorschau, das zweite die nächsten usw.
	 *
	 * @param array<int, array<string, mixed>> $arrPosten   Die Posten (@see Auswahl::posten())
	 * @param int                              $intJeDatei  Höchstzahl je Datei; 0 oder weniger heißt: alle in eine Datei
	 *
	 * @return array<int, array<int, array<string, mixed>>> Die Pakete, durchgezählt ab 0; leer, wenn es keine Posten gibt
	 */
	public static function teile(array $arrPosten, int $intJeDatei): array
	{
		$arrPosten = array_values($arrPosten);

		if (!$arrPosten)
		{
			return array();
		}

		if ($intJeDatei <= 0)
		{
			return array($arrPosten);
		}

		return array_chunk($arrPosten, $intJeDatei);
	}

	/**
	 * Fasst die Pakete für die Vorschau zusammen.
	 *
	 * @param array<int, array<int, array{betrag: int}>> $arrPakete Die Pakete (@see teile())
	 *
	 * @return array<int, array{anzahl: int, summe: int}> Je Paket die Zahl der Lastschriften und die Summe in Cent
	 */
	public static function uebersicht(array $arrPakete): array
	{
		$arrUebersicht = array();

		foreach ($arrPakete as $arrPaket)
		{
			$arrUebersicht[] = array
			(
				'anzahl' => \count($arrPaket),
				'summe'  => (int) array_sum(array_column($arrPaket, 'betrag')),
			);
		}

		return $arrUebersicht;
	}

	/**
	 * Hängt die laufende Nummer eines Teils an eine Kennung oder einen Namen.
	 *
	 * Ist es nur eine Datei, bleibt alles wie ohne Aufteilung. Die Nummer hat
	 * so viele Stellen wie die Zahl der Teile, mindestens zwei, damit die
	 * Dateien im Ordner in der richtigen Reihenfolge stehen.
	 *
	 * @param string $strBasis   Kennung oder Dateiname ohne Endung
	 * @param int    $intNummer  Nummer des Teils, ab 1
	 * @param int    $intAnzahl  Zahl der Teile
	 *
	 * @return string Etwa „BDF-SEPA-20270105120000-03“; bei nur einem Teil die Basis
	 */
	public static function nummeriere(string $strBasis, int $intNummer, int $intAnzahl): string
	{
		if ($intAnzahl <= 1)
		{
			return $strBasis;
		}

		$intStellen = max(2, \strlen((string) $intAnzahl));

		return $strBasis.'-'.str_pad((string) $intNummer, $intStellen, '0', STR_PAD_LEFT);
	}

	/**
	 * Packt mehrere Dateien in ein ZIP-Archiv.
	 *
	 * ZipArchive schreibt nur in Dateien, deshalb entsteht das Archiv kurz im
	 * temporären Verzeichnis und wird gleich wieder gelöscht, auch wenn etwas
	 * schiefgeht. Die Erweiterung zip ist vorhanden: PhpSpreadsheet verlangt
	 * sie ebenfalls.
	 *
	 * @param array<string, string> $arrDateien Dateiname im Archiv => Inhalt
	 *
	 * @return string Das Archiv
	 *
	 * @throws \RuntimeException Wenn das Archiv nicht angelegt werden kann
	 */
	public static function zip(array $arrDateien): string
	{
		$strTemp = tempnam(sys_get_temp_dir(), 'sepa');

		if (false === $strTemp)
		{
			throw new \RuntimeException('Für das ZIP-Archiv ließ sich keine temporäre Datei anlegen.');
		}

		try
		{
			$objZip = new \ZipArchive();

			if (true !== $objZip->open($strTemp, \ZipArchive::OVERWRITE))
			{
				throw new \RuntimeException('Das ZIP-Archiv ließ sich nicht anlegen.');
			}

			foreach ($arrDateien as $strName => $strInhalt)
			{
				$objZip->addFromString($strName, $strInhalt);
			}

			if (!$objZip->close())
			{
				throw new \RuntimeException('Das ZIP-Archiv ließ sich nicht schreiben.');
			}

			return (string) file_get_contents($strTemp);
		}
		finally
		{
			@unlink($strTemp);
		}
	}
}
