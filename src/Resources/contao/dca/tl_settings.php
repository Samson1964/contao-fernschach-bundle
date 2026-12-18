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
$GLOBALS['TL_DCA']['tl_settings']['palettes']['__selector__'][] = 'fernschach_morgenmail';
$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{fernschach_legend:hide},fernschach_beitrittsformular,fernschach_resetActive,fernschach_memberDefault,fernschach_memberFernschach,fernschach_newsletter,fernschach_emailVon,fernschach_emailAdresse,fernschach_turnierdirektorName,fernschach_turnierdirektorEmail,fernschach_schatzmeisterName,fernschach_schatzmeisterEmail,fernschach_morgenmail,fernschach_absenderblock,fernschach_hinweis_kontoauszug,fernschach_check_turnieranmeldung';
$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{fernschach_antrag_legend:hide},fernschach_beitragErwachsene,fernschach_beitragErmaessigt,fernschach_mitgliedsnummer,fernschach_zugangSeite';
$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{fernschach_sepa_legend:hide},fernschach_sepa_name,fernschach_sepa_glaeubigerId,fernschach_sepa_iban,fernschach_sepa_bic';
$GLOBALS['TL_DCA']['tl_settings']['subpalettes']['fernschach_resetActive'] = 'fernschach_resetRecords';
$GLOBALS['TL_DCA']['tl_settings']['subpalettes']['fernschach_morgenmail'] = 'fernschach_morgenmailEmpfaenger';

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
// Morgen-E-Mail mit den offenen Anträgen auf Mitgliedschaft ein- und ausschalten
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_morgenmail'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_morgenmail'],
	'inputType'               => 'checkbox',
	'eval'                    => array
	(
		'submitOnChange'      => true,
		'tl_class'            => 'w50 clr m12',
	),
);

// Absenderblock der Serienschreiben (Platzhalter ##absenderblock##), mehrzeilig
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_absenderblock'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_absenderblock'],
	'inputType'               => 'textarea',
	'eval'                    => array
	(
		'decodeEntities'      => true,
		'tl_class'            => 'clr',
	),
);

// Empfänger der Morgen-E-Mail, mehrere durch Komma getrennt
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_morgenmailEmpfaenger'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_morgenmailEmpfaenger'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'rgxp'                => 'emails',
		'mandatory'           => true,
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

// SEPA-Lastschrift: das Vereinskonto, auf das die Beiträge eingezogen werden
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_sepa_name'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_name'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'maxlength'           => 70,
		'tl_class'            => 'w50 clr',
	),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_sepa_glaeubigerId'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_glaeubigerId'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'maxlength'           => 35,
		'tl_class'            => 'w50',
	),
	'save_callback'           => array
	(
		array('tl_settings_fernschach', 'pruefeGlaeubigerId')
	),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_sepa_iban'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_iban'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'maxlength'           => 42,
		'tl_class'            => 'w50',
	),
	'save_callback'           => array
	(
		array('tl_settings_fernschach', 'pruefeIban')
	),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_sepa_bic'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_bic'],
	'inputType'               => 'text',
	'eval'                    => array
	(
		'maxlength'           => 11,
		'tl_class'            => 'w50',
	),
	'save_callback'           => array
	(
		array('tl_settings_fernschach', 'pruefeBic')
	),
);

class tl_settings_fernschach extends Backend
{

	/**
	 * Prüft die IBAN des Vereinskontos und speichert sie in Datenform.
	 *
	 * Gespeichert wird ohne Leerzeichen in Großbuchstaben — so, wie sie in
	 * die Lastschriftdatei gehört. Ein leeres Feld ist erlaubt; dann bietet
	 * die SEPA-Seite keine Datei an.
	 *
	 * @param mixed $varValue Die Eingabe, etwa „DE02 1203 0000 0000 2020 51“
	 *
	 * @return string Die IBAN ohne Leerzeichen, oder leer
	 *
	 * @throws \Exception Wenn Form oder Prüfziffer nicht stimmen; Contao zeigt die Meldung am Feld
	 */
	public function pruefeIban($varValue)
	{
		$strIban = \Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen::iban((string) $varValue);

		if ('' !== $strIban && !\Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen::ibanGueltig($strIban))
		{
			throw new \Exception('Die IBAN ist ungültig: Form oder Prüfziffer stimmt nicht.');
		}

		return $strIban;
	}

	/**
	 * Prüft den BIC des Vereinskontos und speichert ihn in Großbuchstaben.
	 *
	 * @param mixed $varValue Die Eingabe; leer ist erlaubt, im SEPA-Raum genügt die IBAN
	 *
	 * @return string Der BIC ohne Leerzeichen, oder leer
	 *
	 * @throws \Exception Wenn der BIC nicht 8 oder 11 Zeichen der vorgeschriebenen Form hat
	 */
	public function pruefeBic($varValue)
	{
		$strBic = \Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen::bic((string) $varValue);

		if ('' !== $strBic && !\Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen::bicGueltig($strBic))
		{
			throw new \Exception('Der BIC ist ungültig: erwartet werden 8 oder 11 Zeichen.');
		}

		return $strBic;
	}

	/**
	 * Prüft die Gläubiger-Identifikationsnummer und speichert sie in Großbuchstaben ohne Leerzeichen.
	 *
	 * @param mixed $varValue Die Eingabe, etwa „DE98ZZZ09999999999“
	 *
	 * @return string Die Gläubiger-ID, oder leer
	 *
	 * @throws \Exception Wenn Form oder Prüfziffern nicht stimmen
	 */
	public function pruefeGlaeubigerId($varValue)
	{
		$strId = strtoupper((string) preg_replace('/\s+/', '', (string) $varValue));

		if ('' !== $strId && !\Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen::glaeubigerIdGueltig($strId))
		{
			throw new \Exception('Die Gläubiger-ID ist ungültig: Form oder Prüfziffer stimmt nicht.');
		}

		return $strId;
	}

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

// Etappe 3: Jahresbeiträge für die erste Beitragsrechnung, wie im Brief geschrieben („25,00“)
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_beitragErwachsene'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitragErwachsene'],
	'inputType'               => 'text',
	'eval'                    => array('maxlength'=>10, 'tl_class'=>'w50'),
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_beitragErmaessigt'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitragErmaessigt'],
	'inputType'               => 'text',
	'eval'                    => array('maxlength'=>10, 'tl_class'=>'w50'),
);

// Zuletzt vergebene Mitgliedsnummer; schreibt Classes\Aufnahme fort
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_mitgliedsnummer'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_mitgliedsnummer'],
	'inputType'               => 'text',
	'eval'                    => array('rgxp'=>'natural', 'maxlength'=>5, 'tl_class'=>'w50'),
);

// Seite mit dem Modul „Passwort vergessen“: Ziel des Links für den Zugang neuer Mitglieder
$GLOBALS['TL_DCA']['tl_settings']['fields']['fernschach_zugangSeite'] = array
(
	'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['fernschach_zugangSeite'],
	'inputType'               => 'pageTree',
	'eval'                    => array('fieldType'=>'radio', 'tl_class'=>'w50 clr'),
);
