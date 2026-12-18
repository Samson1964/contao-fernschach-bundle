<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Die Dokumentation der Erweiterung für das Backend-Modul „Dokumentation“.
 *
 * Es gibt nur eine Quelle: README.md, CHANGELOG.md und die Dateien in docs/,
 * dieselben, die GitHub anzeigt. Das Backend wandelt sie beim Aufruf in HTML
 * um, damit die lokale Dokumentation nie hinter der auf GitHub zurückbleibt.
 * Querverweise zwischen den Dateien führen im Backend auf die jeweilige
 * Seite, Verweise auf andere Dateien des Repositorys auf GitHub.
 */
final class Handbuch
{
	/**
	 * Adresse der Dateien auf GitHub, für Verweise auf Dateien ohne eigene Seite.
	 */
	public const GITHUB = 'https://github.com/Samson1964/contao-fernschach-bundle/blob/master/';

	/**
	 * Die Startseite, wenn keine oder eine unbekannte Seite verlangt wird.
	 */
	public const START = 'README.md';

	/**
	 * Dateien im Wurzelverzeichnis mit eigenem Titel für die Übersicht. Die
	 * Überschriften dieser Dateien taugen nicht als Menüpunkt.
	 */
	private const WURZEL = array
	(
		'README.md'    => 'Überblick',
		'CHANGELOG.md' => 'Änderungen je Version',
	);

	/**
	 * Liefert das Wurzelverzeichnis der Erweiterung, in dem README.md liegt.
	 *
	 * @return string Absoluter Pfad ohne abschließenden Schrägstrich
	 */
	public static function wurzel(): string
	{
		return \dirname(__DIR__, 2);
	}

	/**
	 * Sammelt die Dokumente der Erweiterung in der Reihenfolge der Übersicht.
	 *
	 * Erst der Überblick (README.md), dann die Dateien aus docs/ nach ihrem
	 * Titel geordnet, zuletzt das Änderungsprotokoll. Der Titel einer Datei aus
	 * docs/ ist ihre erste Überschrift erster Ordnung, ersatzweise der
	 * Dateiname. Fehlende Dateien werden still übergangen.
	 *
	 * @param string $strWurzel Wurzelverzeichnis der Erweiterung
	 *
	 * @return array<string, string> Relativer Pfad (etwa „docs/SEPA_LASTSCHRIFT.md“) => Titel
	 */
	public static function dokumente(string $strWurzel): array
	{
		$arrDocs = array();

		foreach (glob($strWurzel.'/docs/*.md') ?: array() as $strDatei)
		{
			$strText = (string) file_get_contents($strDatei);
			$arrDocs['docs/'.basename($strDatei)] = preg_match('/^#\s+(.+?)\s*$/m', $strText, $arrTreffer) ? $arrTreffer[1] : basename($strDatei, '.md');
		}

		asort($arrDocs, SORT_NATURAL | SORT_FLAG_CASE);
		$arrDokumente = array();

		foreach (array('README.md') as $strDatei)
		{
			if (is_file($strWurzel.'/'.$strDatei))
			{
				$arrDokumente[$strDatei] = self::WURZEL[$strDatei];
			}
		}

		$arrDokumente += $arrDocs;

		if (is_file($strWurzel.'/CHANGELOG.md'))
		{
			$arrDokumente['CHANGELOG.md'] = self::WURZEL['CHANGELOG.md'];
		}

		return $arrDokumente;
	}

	/**
	 * Liest ein Dokument der Erweiterung als UTF-8.
	 *
	 * Ältere Dateien wurden teils in Windows-1252 gespeichert; die Umwandlung
	 * würde daran mit einer Ausnahme scheitern. Solche Dateien werden deshalb
	 * umkodiert statt abgelehnt.
	 *
	 * @param string $strWurzel Wurzelverzeichnis der Erweiterung
	 * @param string $strPfad   Relativer Pfad aus dokumente()
	 *
	 * @return string Der Inhalt in UTF-8; leer, wenn die Datei nicht lesbar ist
	 */
	public static function lies(string $strWurzel, string $strPfad): string
	{
		$strText = (string) @file_get_contents($strWurzel.'/'.$strPfad);

		return mb_check_encoding($strText, 'UTF-8') ? $strText : (string) mb_convert_encoding($strText, 'UTF-8', 'Windows-1252');
	}

	/**
	 * Wandelt Markdown so in HTML um, wie GitHub es anzeigt.
	 *
	 * Mit Tabellen, Aufgabenlisten und automatischen Verweisen (GitHub
	 * Flavored Markdown). Jede Überschrift bekommt eine id nach den Regeln
	 * von GitHub, damit Inhaltsverzeichnisse wie „#serienschreiben-zum-beitrag“
	 * auch im Backend springen. HTML im Markdown wird maskiert statt
	 * übernommen, unsichere Verweise (javascript:) werden entfernt.
	 *
	 * @param string $strMarkdown Der Inhalt einer Markdown-Datei
	 *
	 * @return string Das HTML
	 */
	public static function html(string $strMarkdown): string
	{
		$objUmgebung = new Environment(array
		(
			'html_input'         => 'escape',
			'allow_unsafe_links' => false,
			'heading_permalink'  => array
			(
				'insert'              => 'none',
				'apply_id_to_heading' => true,
				'id_prefix'           => '',
				'fragment_prefix'     => '',
			),
		));
		$objUmgebung->addExtension(new CommonMarkCoreExtension());
		$objUmgebung->addExtension(new GithubFlavoredMarkdownExtension());
		$objUmgebung->addExtension(new HeadingPermalinkExtension());

		return (string) (new MarkdownConverter($objUmgebung))->convert($strMarkdown);
	}

	/**
	 * Biegt die Verweise eines umgewandelten Dokuments für das Backend um.
	 *
	 * - Sprungmarken in derselben Datei („#abschnitt“) bleiben, wie sie sind.
	 * - Verweise auf ein anderes Dokument („docs/SEPA_LASTSCHRIFT.md#stichtag“,
	 *   aus docs/ heraus auch „../README.md“) führen auf dessen Backend-Seite.
	 *   Aufgelöst wird relativ zum Verzeichnis des aktuellen Dokuments.
	 * - Verweise auf andere Dateien des Repositorys (Quelltext, LICENSE)
	 *   führen auf GitHub, in einem neuen Fenster.
	 * - Adressen nach außen (http, https) öffnen in einem neuen Fenster;
	 *   mailto: und Ähnliches bleiben unverändert.
	 *
	 * @param string                  $strHtml       Das HTML aus html()
	 * @param string                  $strAktuell    Relativer Pfad des angezeigten Dokuments
	 * @param array<string, string>   $arrDokumente  Die Dokumente aus dokumente()
	 * @param callable(string):string $fnAdresse     Liefert zum relativen Pfad die Backend-Adresse (ohne HTML-Maskierung)
	 *
	 * @return string Das HTML mit umgeschriebenen Verweisen
	 */
	public static function verweise(string $strHtml, string $strAktuell, array $arrDokumente, callable $fnAdresse): string
	{
		$strVerzeichnis = \dirname($strAktuell);

		return (string) preg_replace_callback('/<a href="([^"]*)"/', static function (array $arrTreffer) use ($strVerzeichnis, $arrDokumente, $fnAdresse): string {
			$strZiel = html_entity_decode($arrTreffer[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$strNeuesFenster = '';

			if ('' === $strZiel || '#' === $strZiel[0])
			{
				return $arrTreffer[0];
			}

			if (preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $strZiel))
			{
				if (!preg_match('#^(https?:)?//#i', $strZiel))
				{
					return $arrTreffer[0];
				}

				$strNeuesFenster = ' target="_blank" rel="noopener noreferrer"';
			}
			else
			{
				[$strPfad, $strAnker] = array_pad(explode('#', $strZiel, 2), 2, null);
				$strPfad = self::normalisiere(('.' === $strVerzeichnis ? '' : $strVerzeichnis.'/').$strPfad);
				$strAnker = null === $strAnker ? '' : '#'.$strAnker;

				if (isset($arrDokumente[$strPfad]))
				{
					$strZiel = $fnAdresse($strPfad).$strAnker;
				}
				else
				{
					$strZiel = self::GITHUB.$strPfad.$strAnker;
					$strNeuesFenster = ' target="_blank" rel="noopener noreferrer"';
				}
			}

			return '<a href="'.htmlspecialchars($strZiel, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"'.$strNeuesFenster;
		}, $strHtml);
	}

	/**
	 * Löst „.“ und „..“ in einem relativen Pfad auf.
	 *
	 * Ein „..“ über die Wurzel hinaus fällt weg: Kein Verweis kann aus dem
	 * Repository hinausführen, und erst recht keine Datei außerhalb gelesen
	 * werden — gelesen wird ohnehin nur, was dokumente() aufzählt.
	 *
	 * @param string $strPfad Pfad mit Schrägstrichen, etwa „docs/../README.md“
	 *
	 * @return string Der bereinigte Pfad, etwa „README.md“
	 */
	private static function normalisiere(string $strPfad): string
	{
		$arrTeile = array();

		foreach (explode('/', $strPfad) as $strTeil)
		{
			if ('' === $strTeil || '.' === $strTeil)
			{
				continue;
			}

			if ('..' === $strTeil)
			{
				array_pop($arrTeile);
				continue;
			}

			$arrTeile[] = $strTeil;
		}

		return implode('/', $arrTeile);
	}
}
