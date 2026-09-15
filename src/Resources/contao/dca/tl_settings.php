<?php

/**
 * Contao Open Source CMS
 *
 * Copyright (C) 2005-2022 Leo Feyer
 *
 * @package   Fernschach-Verwaltung
 * @author    Frank Hoppe
 * @license   GNU/LGPL
 * @copyright Frank Hoppe 2022
 */

use Contao\Backend;


/**
 * Paletten
 */
$GLOBALS['TL_DCA']['tl_settings']['palettes']['__selector__'][] = 'fernschach_resetActive';
$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{fernschach_legend:hide},fernschach_beitrittsformular,fernschach_resetActive,fernschach_memberDefault,fernschach_memberFernschach,fernschach_newsletter,fernschach_emailVon,fernschach_emailAdresse,fernschach_turnierdirektorName,fernschach_turnierdirektorEmail,fernschach_schatzmeisterName,fernschach_schatzmeisterEmail,fernschach_hinweis_kontoauszug,fernschach_check_turnieranmeldung';
$GLOBALS['TL_DCA']['tl_settings']['subpalettes']['fernschach_resetActive'] = 'fernschach_resetRecords';

/**
 * Felder
 */

// Globale Reset-Buchung aktivieren/deaktivieren
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_resetActive'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetActive'],
	'inputType'               => 'checkbox',
	'eval'                    => array
	(
		'tl_class'            => 'w50',
		'submitOnChange'      => true
	)
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_beitrittsformular'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitrittsformular'],
	'exclude'                 => true,
	'inputType'               => 'select',
	'foreignKey'              => 'tl_form.title',
	'eval'                    => array
	(
		'includeBlankOption'  => true,
		'tl_class'            => 'w50'
	),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_resetRecords'] = array
(
	'label'                               => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetRecords'],
	'exclude'                             => true,
	'inputType'                           => 'multiColumnWizard',
	'eval'                                => array
	(
		'tl_class'                        => 'long clr',
		'buttonPos'                       => 'middle',
		'buttons'                         => array
		(
			'copy'                        => false,
			'delete'                      => 'system/themes/flexible/icons/delete.svg',
			'move'                        => false,
			'up'                          => false,
			'down'                        => false
		),
		'columnFields'                    => array
		(
			'nummer' => array
			(
				'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetNumber'],
				'exclude'                 => true,
				'inputType'               => 'text',
				'eval'                    => array
				(
					'rgxp'                => 'digit', 
					'tl_class'            => 'w50', 
					'style'               => 'width:90%',
					'maxlength'           => 1,
					'mandatory'           => true
				),
			),
			'datum' => array
			(
				'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetDate'],
				'exclude'                 => true,
				'inputType'               => 'text',
				'eval'                    => array
				(
					'rgxp'                => 'date', 
					'datepicker'          => true, 
					'tl_class'            => 'w50 wizard', 
					'style'               => 'width:90%',
					'mandatory'           => true
				),
			),
			'saldo' => array
			(
				'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetSaldo'],
				'exclude'                 => true,
				'inputType'               => 'text',
				'eval'                    => array
				(
					// Der Schlüssel 'mandatory' stand hier bis Version 2.1.0
					// zweimal (erst false, dann true). PHP hat den zweiten Wert
					// genommen; das Feld ist also seit jeher ein Pflichtfeld.
					'rgxp'                => 'digit',
					'style'               => 'width:90%',
					'maxlength'           => 6,
					'mandatory'           => true
				),
				'load_callback'           => array
				(
					array('tl_settings_fernschach', 'getBetrag')
				),
				'save_callback' => array
				(
					array('tl_settings_fernschach', 'putBetrag')
				),
			),
			'konten' => array
			(
				'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetKonten'],
				'exclude'                 => true,
				'inputType'               => 'select',
				'options'                 => array('h', 'b', 'n'),
				'reference'               => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetKontenOptions'],
				'eval'                    => array
				(
					'multiple'            => true,
					'tl_class'            => '', 
					'style'               => 'width:100%',
					'mandatory'           => true
				)
			),
		)
	),
);


$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_memberDefault'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_memberDefault'],
	'exclude'                 => true,
	'inputType'               => 'select',
	'foreignKey'              => 'tl_member_group.name',
	'eval'                    => array
	(
		'includeBlankOption'  => true,
		'tl_class'            => 'w50 clr'
	),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_memberFernschach'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_memberFernschach'],
	'exclude'                 => true,
	'inputType'               => 'select',
	'foreignKey'              => 'tl_member_group.name',
	'eval'                    => array
	(
		'includeBlankOption'  => true,
		'tl_class'            => 'w50'
	),
);

// Auswahl eines Newsletter-Archivs für die Serienmailfunktion
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_newsletter'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_newsletter'],
	'exclude'                 => true,
	'inputType'               => 'select',
	'foreignKey'              => 'tl_newsletter_channel.title',
	'eval'                    => array
	(
		'includeBlankOption'  => true,
		'tl_class'            => 'w50'
	),
);

// Globaler E-Mail-Absendername
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_emailVon'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_emailVon'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'mandatory'           => true, 
		'tl_class'            => 'w50 clr', 
	),
);

// Globale E-Mail-Absenderadresse
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_emailAdresse'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_emailAdresse'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'rgxp'                => 'email', 
		'mandatory'           => true, 
		'tl_class'            => 'w50', 
	),
);

// Name Turnierdirektor
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_turnierdirektorName'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_turnierdirektorName'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'mandatory'           => true, 
		'tl_class'            => 'w50 clr', 
	),
);

// E-Mail-Adresse Turnierdirektor
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_turnierdirektorEmail'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_turnierdirektorEmail'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'rgxp'                => 'email', 
		'mandatory'           => true, 
		'tl_class'            => 'w50', 
	),
);

// Name Schatzmeister
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_schatzmeisterName'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_schatzmeisterName'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'tl_class'            => 'w50 clr',
	),
);

// E-Mail-Adresse Schatzmeister
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_schatzmeisterEmail'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_schatzmeisterEmail'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'rgxp'                => 'email',
		'tl_class'            => 'w50',
	),
);
// Hinweistext im Kontoauszug, wenn Benutzer kein BdF-Mitglied ist
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_hinweis_kontoauszug'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_hinweis_kontoauszug'],
	'inputType'               => 'textarea',
	'eval'                    => array
	(
		'tl_class'            => 'long clr', 
		'rte'                 => 'ace|html', 
		'cols'                => 80,
		'rows'                => 10
	)
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_check_turnieranmeldung'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_check_turnieranmeldung'],
	'inputType'               => 'checkbox',
	'options'                 => array('1', '2', '3'),
	// Ohne Auswahl gelten alle Pruefungen (siehe Classes\Einstellungen). Die
	// Vorbelegung sorgt dafuer, dass in einer neuen Installation dasselbe auch
	// im Feld steht, statt dass man raten muss, was ein leeres Feld bedeutet
	'default'                 => array('1', '2', '3'),
	'reference'               => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_check_turnieranmeldung_options'],
	'eval'                    => array
	(
		'tl_class'            => 'long',
		'multiple'            => true
	)
);

class tl_settings_fernschach extends Backend
{

	/**
	 * Bereitet einen eingegebenen Betrag für die Datenbank auf.
	 *
	 * Aus dem deutschen Komma wird der Punkt, den ein DECIMAL-Feld erwartet.
	 *
	 * @param string $varValue Die Eingabe, zum Beispiel 9,12
	 *
	 * @return string Der Betrag mit Punkt, zum Beispiel 9.12
	 */
	public function putBetrag($varValue)
	{
		$temp = str_replace(',', '.', $varValue); // Komma in Punkt umwandeln
		return $temp;
	}

	/**
	 * Bereitet einen Betrag aus der Datenbank für die Anzeige auf.
	 *
	 * Gespeichert wird mit Punkt als Dezimaltrenner, angezeigt mit Komma.
	 *
	 * @param string $varValue Der gespeicherte Betrag, etwa "9.12"
	 *
	 * @return string Der Betrag in deutscher Schreibweise, etwa "9,12"
	 */
	public function getBetrag($varValue)
	{
		$temp = sprintf("%01.2f", $varValue); // In Wert mit zwei Nachkommastellen umwandeln
		$temp = str_replace('.', ',', $temp); // Punkt in Komma umwandeln
		return $temp;
	}
}
