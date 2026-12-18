<?php

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

use Contao\DC_Table;

/**
 * Tabelle tl_fernschach_schreiben: Vorlagen der Serienschreiben
 * (Text 1 und 2 des Präsidenten: Beitrag wird eingezogen / bitte überweisen).
 *
 * Erreichbar über „Serienschreiben“ in der Spielerliste. Jede Vorlage hat den
 * Knopf „Versenden“ (key=schreiben, Classes\Schreiben\Seite). Was verschickt
 * wurde, steht nicht hier, sondern in den E-Mails der Spieler
 * (tl_fernschach_spieler_mails.schreiben).
 */
$GLOBALS['TL_DCA']['tl_fernschach_schreiben'] = array
(
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'enableVersioning'            => true,
		'onload_callback'             => array
		(
			array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'pruefeRecht'),
		),
		'onsubmit_callback'           => array
		(
			array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'freigabeAufheben'),
		),
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
			)
		)
	),

	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => 1,
			'fields'                  => array('beitragsjahr DESC', 'name'),
			'flag'                    => 1,
			'panelLayout'             => 'filter;search,limit',
			'disableGrouping'         => true,
		),
		'label' => array
		(
			'fields'                  => array('name'),
			'format'                  => '%s',
			'label_callback'          => array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'zeile'),
		),
		'global_operations' => array
		(
			'back' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['MSC']['backBT'],
				'href'                => 'table=tl_fernschach_spieler',
				'class'               => 'header_back',
				'attributes'          => 'onclick="Backend.getScrollOffset();"'
			),
		),
		'operations' => array
		(
			'edit' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['edit'],
				'href'                => 'act=edit',
				'icon'                => 'edit.svg',
			),
			'copy' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['copy'],
				'href'                => 'act=copy',
				'icon'                => 'copy.svg',
			),
			'delete' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['delete'],
				'href'                => 'act=delete',
				'icon'                => 'delete.svg',
				'attributes'          => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? null) . '\'))return false;Backend.getScrollOffset()"',
			),
			'show' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['show'],
				'href'                => 'act=show',
				'icon'                => 'show.svg',
			),
			'versand' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['versand'],
				'href'                => 'key=schreiben',
				'icon'                => 'bundles/contaofernschach/images/email_senden.png',
			),
		)
	),

	'palettes' => array
	(
		'default'                     => '{name_legend},name,regel,beitragsjahr,einzugsdatum;{text_legend},betreff,text,anhang,antwortAn'
	),

	'fields' => array
	(
		'id' => array
		(
			'sql'                     => "int(10) unsigned NOT NULL auto_increment"
		),
		'tstamp' => array
		(
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'name' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['name'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('mandatory'=>true, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'regel' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['regel'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'select',
			'options_callback'        => array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'regeln'),
			'eval'                    => array('mandatory'=>true, 'includeBlankOption'=>true, 'chosen'=>false, 'tl_class'=>'w50'),
			'sql'                     => "varchar(32) NOT NULL default ''"
		),
		'beitragsjahr' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['beitragsjahr'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'text',
			'load_callback'           => array
			(
				array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'jahrVorschlagen'),
			),
			'eval'                    => array('mandatory'=>true, 'rgxp'=>'natural', 'minlength'=>4, 'maxlength'=>4, 'tl_class'=>'w50 clr'),
			'sql'                     => "int(4) unsigned NOT NULL default '0'"
		),
		'einzugsdatum' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['einzugsdatum'],
			'exclude'                 => true,
			'inputType'               => 'text',
			'load_callback'           => array
			(
				array('Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'datumLeer'),
			),
			'eval'                    => array('rgxp'=>'date', 'datepicker'=>true, 'tl_class'=>'w50 wizard'),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'betreff' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['betreff'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('mandatory'=>true, 'maxlength'=>255, 'decodeEntities'=>true, 'tl_class'=>'long clr'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'text' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['text'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'textarea',
			'eval'                    => array('mandatory'=>true, 'rte'=>'tinyMCE', 'allowHtml'=>true, 'tl_class'=>'clr'),
			'sql'                     => "mediumtext NULL"
		),
		'anhang' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['anhang'],
			'exclude'                 => true,
			'inputType'               => 'fileTree',
			'eval'                    => array('fieldType'=>'radio', 'filesOnly'=>true, 'extensions'=>'pdf', 'tl_class'=>'w50 clr'),
			'sql'                     => "binary(16) NULL"
		),
		'antwortAn' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['antwortAn'],
			'exclude'                 => true,
			'inputType'               => 'text',
			'eval'                    => array('rgxp'=>'email', 'maxlength'=>255, 'decodeEntities'=>true, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		// Freigabe: Zeitpunkt der letzten Test-E-Mail, der Stand (Anzahl|Cent)
		// zu diesem Zeitpunkt und die Adresse; nur intern, kein Eingabefeld
		'testversand' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'testStand' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'testAn' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
	)
);
