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
use Schachbulle\ContaoFernschachBundle\Classes\Handbuch;

/**
 * Prüft die Dokumentation im Backend: welche Dateien erscheinen, wie sie
 * umgewandelt werden und dass jeder Verweis darin ein Ziel hat.
 */
class HandbuchTest extends TestCase
{
	/**
	 * Überspringt die Tests, wenn league/commonmark nicht geladen werden kann.
	 *
	 * Die Bibliothek kommt mit Contao; ohne den Autoloader einer Installation
	 * (Umgebungsvariable CONTAO_AUTOLOAD) fehlt sie.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		if (!class_exists(\League\CommonMark\MarkdownConverter::class))
		{
			self::markTestSkipped('league/commonmark fehlt');
		}
	}

	/**
	 * Überblick zuerst, Änderungsprotokoll zuletzt, dazwischen docs/.
	 *
	 * @return void
	 */
	public function testDokumente(): void
	{
		$arrDokumente = Handbuch::dokumente(Handbuch::wurzel());
		$arrPfade = array_keys($arrDokumente);

		self::assertSame('README.md', $arrPfade[0]);
		self::assertSame('Überblick', $arrDokumente['README.md']);
		self::assertSame('CHANGELOG.md', end($arrPfade));
		self::assertSame('Serienschreiben zum Mitgliedsbeitrag', $arrDokumente['docs/SERIENSCHREIBEN.md']);
		self::assertSame(\count(glob(Handbuch::wurzel().'/docs/*.md')) + 2, \count($arrDokumente));
	}

	/**
	 * Überschriften bekommen Anker wie bei GitHub, Tabellen werden Tabellen.
	 *
	 * @return void
	 */
	public function testHtml(): void
	{
		$strHtml = Handbuch::html("# Titel\n\n## Anträge verfolgen: Status, Morgen-E-Mail\n\n## Umstieg von 1.9.x auf 2.0.0\n\n| A | B |\n| --- | --- |\n| 1 | 2 |\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))\n");

		self::assertStringContainsString('<h2 id="anträge-verfolgen-status-morgen-e-mail">', $strHtml);
		self::assertStringContainsString('<h2 id="umstieg-von-19x-auf-200">', $strHtml);
		self::assertStringContainsString('<td>1</td>', $strHtml);
		self::assertStringNotContainsString('<script>', $strHtml);
		self::assertStringNotContainsString('javascript:', $strHtml);
	}

	/**
	 * Verweise führen ins Backend, auf GitHub oder bleiben, wie sie sind.
	 *
	 * @return void
	 */
	public function testVerweise(): void
	{
		$arrDokumente = array('README.md' => 'Überblick', 'docs/SEPA_LASTSCHRIFT.md' => 'SEPA');
		$fnAdresse = static function (string $strPfad): string { return 'contao?do=doku&seite='.$strPfad; };
		$strHtml = '<a href="#oben">a</a> <a href="SEPA_LASTSCHRIFT.md#stichtag">b</a> <a href="../README.md">c</a> '
			.'<a href="../src/Classes/Helper.php">d</a> <a href="https://example.org/?a=1&amp;b=2">e</a> <a href="mailto:x@example.org">f</a> '
			.'<a href="../../../geheim.md">g</a>';

		$strNeu = Handbuch::verweise($strHtml, 'docs/WARTUNG.md', $arrDokumente, $fnAdresse);

		self::assertStringContainsString('<a href="#oben">a</a>', $strNeu);
		self::assertStringContainsString('<a href="contao?do=doku&amp;seite=docs/SEPA_LASTSCHRIFT.md#stichtag">b</a>', $strNeu);
		self::assertStringContainsString('<a href="contao?do=doku&amp;seite=README.md">c</a>', $strNeu);
		self::assertStringContainsString('<a href="'.Handbuch::GITHUB.'src/Classes/Helper.php" target="_blank" rel="noopener noreferrer">d</a>', $strNeu);
		self::assertStringContainsString('<a href="https://example.org/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">e</a>', $strNeu);
		self::assertStringContainsString('<a href="mailto:x@example.org">f</a>', $strNeu);
		self::assertStringContainsString('<a href="'.Handbuch::GITHUB.'geheim.md" target="_blank"', $strNeu);
	}

	/**
	 * Jeder Verweis in jedem Dokument hat ein Ziel.
	 *
	 * Sprungmarken müssen im Zieldokument als id stehen, Verweise auf andere
	 * Dokumente auf ein vorhandenes zeigen und Verweise auf GitHub auf eine
	 * Datei, die es im Repository gibt. Ein Fehlschlag nennt alle kaputten
	 * Verweise auf einmal.
	 *
	 * @return void
	 */
	public function testAlleVerweiseHabenEinZiel(): void
	{
		$strWurzel = Handbuch::wurzel();
		$arrDokumente = Handbuch::dokumente($strWurzel);
		$fnAdresse = static function (string $strPfad): string { return 'BACKEND:'.$strPfad; };
		$arrHtml = array();

		foreach (array_keys($arrDokumente) as $strPfad)
		{
			$arrHtml[$strPfad] = Handbuch::verweise(Handbuch::html(Handbuch::lies($strWurzel, $strPfad)), $strPfad, $arrDokumente, $fnAdresse);
		}

		$arrKaputt = array();

		foreach ($arrHtml as $strPfad => $strHtml)
		{
			preg_match_all('/<a href="([^"]*)"/', $strHtml, $arrTreffer);

			foreach ($arrTreffer[1] as $strZiel)
			{
				$strZiel = html_entity_decode($strZiel, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				[$strDatei, $strAnker] = array_pad(explode('#', $strZiel, 2), 2, null);

				if (0 === strpos($strZiel, '#'))
				{
					$strDatei = 'BACKEND:'.$strPfad;
				}

				if (0 === strpos($strDatei, 'BACKEND:'))
				{
					$strZielDokument = substr($strDatei, 8);

					if (null !== $strAnker && false === strpos($arrHtml[$strZielDokument], ' id="'.htmlspecialchars(rawurldecode($strAnker), ENT_QUOTES | ENT_HTML5, 'UTF-8').'"'))
					{
						$arrKaputt[] = $strPfad.': Sprungmarke '.$strZiel;
					}
				}
				elseif (0 === strpos($strDatei, Handbuch::GITHUB) && !file_exists($strWurzel.'/'.substr($strDatei, \strlen(Handbuch::GITHUB))))
				{
					$arrKaputt[] = $strPfad.': Datei '.$strZiel;
				}
			}
		}

		self::assertSame(array(), $arrKaputt);
	}
}
