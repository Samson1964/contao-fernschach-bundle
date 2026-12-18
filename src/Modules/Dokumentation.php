<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Modules;

use Contao\BackendModule;
use Contao\Input;
use Contao\StringUtil;
use Contao\System;
use Schachbulle\ContaoFernschachBundle\Classes\Handbuch;

/**
 * Backend-Modul „Dokumentation“: zeigt die Dokumentation der Erweiterung.
 *
 * Inhalt sind dieselben Markdown-Dateien wie auf GitHub (README.md,
 * docs/*.md, CHANGELOG.md), siehe Classes\Handbuch. Welche Datei erscheint,
 * steht im Parameter „seite“; ohne ihn kommt der Überblick.
 */
class Dokumentation extends BackendModule
{
	/**
	 * Vorlage mit Zurück-Knopf und freiem Inhalt, wie bei der Systemwartung.
	 *
	 * @var string
	 */
	protected $strTemplate = 'be_maintenance';

	/**
	 * Baut die Seite: Übersicht der Dokumente, dann das gewählte Dokument.
	 *
	 * Nur Dateien aus Handbuch::dokumente() werden gelesen; ein unbekannter
	 * Wert in „seite“ führt auf den Überblick, nie auf eine andere Datei.
	 * Querverweise zwischen den Dokumenten bleiben im Backend, der Verweis
	 * unter der Übersicht öffnet dasselbe Dokument auf GitHub.
	 *
	 * @return void
	 */
	protected function compile()
	{
		System::loadLanguageFile('tl_fernschach_dokumentation');
		$arrSprache = $GLOBALS['TL_LANG']['tl_fernschach_dokumentation'] ?? array();

		$strWurzel = Handbuch::wurzel();
		$arrDokumente = Handbuch::dokumente($strWurzel);
		$strSeite = (string) Input::get('seite');

		if (!isset($arrDokumente[$strSeite]))
		{
			$strSeite = Handbuch::START;
		}

		$fnAdresse = static function (string $strPfad): string {
			// addToUrl() liefert & maskiert, Handbuch::verweise() maskiert selbst
			return str_replace('&amp;', '&', self::addToUrl('seite='.rawurlencode($strPfad)));
		};

		$strUebersicht = '';

		foreach ($arrDokumente as $strPfad => $strTitel)
		{
			$strUebersicht .= $strPfad === $strSeite
				? '<li class="aktiv"><strong>'.StringUtil::specialchars($strTitel).'</strong></li>'
				: '<li><a href="'.StringUtil::specialchars($fnAdresse($strPfad)).'">'.StringUtil::specialchars($strTitel).'</a></li>';
		}

		$strHtml = Handbuch::verweise(Handbuch::html(Handbuch::lies($strWurzel, $strSeite)), $strSeite, $arrDokumente, $fnAdresse);

		$this->Template->href = $this->getReferer(true);
		$this->Template->title = StringUtil::specialchars($GLOBALS['TL_LANG']['MSC']['backBTTitle']);
		$this->Template->button = $GLOBALS['TL_LANG']['MSC']['backBT'];
		$this->Template->content = '<div class="fernschach-doku">'
			.'<nav class="fernschach-doku-uebersicht" aria-label="'.StringUtil::specialchars($arrSprache['inhalt'] ?? 'Inhalt').'"><ul>'.$strUebersicht.'</ul>'
			.'<p><a href="'.StringUtil::specialchars(Handbuch::GITHUB.$strSeite).'" target="_blank" rel="noopener noreferrer">'.($arrSprache['github'] ?? 'Diese Seite auf GitHub').'</a></p></nav>'
			.'<div class="fernschach-doku-text">'.$strHtml.'</div>'
			.'</div>';
	}
}
