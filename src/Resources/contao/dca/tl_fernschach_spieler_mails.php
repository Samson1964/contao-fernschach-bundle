<?php

use Contao\Backend;
use Contao\BackendUser;
use Contao\Config;
use Contao\DC_Table;
use Contao\DataContainer;
use Contao\Database;
use Contao\Date;
use Contao\StringUtil;


//$this->Template->headline = 'Hallo';

/**
 * Contao Open Source CMS
 *
 * Copyright (c) 2005-2015 Leo Feyer
 *
 * @license LGPL-3.0+
 */

/**
 * Table tl_fernschach_spieler_mails
 */
$GLOBALS['TL_DCA']['tl_fernschach_spieler_mails'] = array
(

	// Config
	'config' => array
	(
		'label'                       => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['main'],
		'dataContainer'               => DC_Table::class,
		'ptable'                      => 'tl_fernschach_spieler',
		'enableVersioning'            => true,
		'markAsCopy'                  => 'subject',
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
				'pid' => 'index'
			)
		)
	),

	// List
	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => 4,
			'fields'                  => array('sent_state ASC', 'sent_date DESC'),
			'headerFields'            => array('nachname', 'vorname', 'memberId'),
			'panelLayout'             => 'filter;sort,search,limit',
			'child_record_callback'   => array('tl_fernschach_spieler_mails', 'listEmails')
		),
		'global_operations' => array
		(
			'templates' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['templates'],
				'href'                => 'table=tl_fernschach_spieler_mailtemplates',
				'icon'                => 'bundles/contaofernschach/images/templates.png',
				'attributes'          => 'onclick="Backend.getScrollOffset();"'
			),
			'all' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['MSC']['all'],
				'href'                => 'act=select',
				'class'               => 'header_edit_all',
				'attributes'          => 'onclick="Backend.getScrollOffset()" accesskey="e"'
			)
		),
		'operations' => array
		(
			'edit' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['edit'],
				'href'                => 'act=edit',
				'icon'                => 'edit.gif'
			),
			'copy' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['copy'],
				'href'                => 'act=paste&amp;mode=copy',
				'icon'                => 'copy.gif'
			),
			'cut' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['cut'],
				'href'                => 'act=paste&amp;mode=cut',
				'icon'                => 'cut.gif'
			),
			'delete' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['delete'],
				'href'                => 'act=delete',
				'icon'                => 'delete.gif',
				'attributes'          => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? null) . '\'))return false;Backend.getScrollOffset()"'
			),
			'show' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['show'],
				'href'                => 'act=show',
				'icon'                => 'show.gif'
			),
			'send' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['send'],
				'href'                => 'key=send',
				'icon'                => 'bundles/contaofernschach/images/email_senden.png'
			)
		)
	),

	// Palettes
	'palettes' => array
	(
		'__selector__'                => array('signatur'),
		'default'                     => '{preview_legend:hide},preview;{template_legend},template;{text_legend},subject,content;{signatur_legend:hide},signatur;{mail_legend},copyBenutzer,send'
	),

	// Subpalettes
	'subpalettes' => array
	(
		'signatur'                    => 'signatur_text',
	),

	// Fields
	'fields' => array
	(
		'id' => array
		(
			'sql'                     => "int(10) unsigned NOT NULL auto_increment"
		),
		'pid' => array
		(
			'foreignKey'              => 'tl_lizenzverwaltung.id',
			'sql'                     => "int(10) unsigned NOT NULL default '0'",
			'relation'                => array('type'=>'belongsTo', 'load'=>'eager')
		),
		'tstamp' => array
		(
			'flag'                    => 11,
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'template' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['template'],
			'exclude'                 => true,
			'inputType'               => 'select',
			'options_callback'        => array('tl_fernschach_spieler_mails', 'getTemplates'),
			'eval'                    => array
			(
				'tl_class'            => 'long',
				'includeBlankOption'  => true,
				'submitOnChange'      => true
			),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'subject' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['subject'],
			'exclude'                 => true,
			'search'                  => true,
			'sorting'                 => true,
			'default'                 => '',
			'flag'                    => 1,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'mandatory'           => true, 
				'decodeEntities'      => true, 
				'maxlength'           => 255, 
				'tl_class'            =>'long clr'
			),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'content' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['content'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'textarea',
			'eval'                    => array
			(
				'mandatory'           => false, 
				'rte'                 => 'tinyMCE',
				'helpwizard'          => true,
				'tl_class'            => 'long clr',
			),
			'explanation'             => 'insertTags',
			'sql'                     => "mediumtext NULL"
		),
		'signatur' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['signatur'],
			'exclude'                 => true,
			'inputType'               => 'checkbox',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'clr'
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'signatur_text' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['signatur_text'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'textarea',
			'load_callback'           => array
			(
				array('tl_fernschach_spieler_mails', 'getSignatur')
			),
			'eval'                    => array
			(
				'mandatory'           => false, 
				'rte'                 => 'tinyMCE',
				'helpwizard'          => true,
				'tl_class'            => 'long clr',
			),
			'explanation'             => 'insertTags',
			'sql'                     => "mediumtext NULL"
		),
		'preview' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['preview'],
			'input_field_callback'    => array('tl_fernschach_spieler_mails', 'getPreview'),
			'exclude'                 => false,
		),
		'copyBenutzer' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['copyBenutzer'],
			'inputType'               => 'checkbox',
			'default'                 => true,
			'exclude'                 => true,
			'eval'                    => array
			(
				'tl_class'            => 'w50',
				'isBoolean'           => false
			),
			'sql'                     => "char(1) NOT NULL default '1'"
		),
		'sent_state' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['sent_state'],
			'eval'                    => array
			(
				'doNotCopy'           => true,
				'isBoolean'           => true,
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		// ID der Vorlage, wenn die E-Mail ein Serienschreiben war (Classes\Schreiben\Versand);
		// daran erkennt der Versand, wer schon bedient ist
		'schreiben' => array
		(
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'sent_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['sent_date'],
			'sorting'                 => true,
			'flag'                    => 6,
			'eval'                    => array
			(
				'rgxp'                => 'date',
				'doNotCopy'           => true,
			),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'sent_text' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['sent_text'],
			'eval'                    => array
			(
				'doNotCopy'           => true,
			),
			'sql'                     => "mediumtext NULL"
		),
	)
);


/**
 * Provide miscellaneous methods that are used by the data configuration array.
 *
 * @author Leo Feyer <https://github.com/leofeyer>
 */
class tl_fernschach_spieler_mails extends Backend
{

	/**
	 * Import the back end user object
	 */
	public function __construct()
	{
		parent::__construct();
		$this->import(BackendUser::class, 'User');
	}

	/**
	 * List records
	 *
	 * @param array $arrRow
	 *
	 * @return string
	 */
	public function listEmails($arrRow)
	{
		$content = StringUtil::insertTagToSrc($arrRow['content']);
		
		return '
<div class="cte_type '.(($arrRow['sent_state'] && $arrRow['sent_date']) ? 'published' : 'unpublished').'"><strong>'.$arrRow['subject'].'</strong> - '.(($arrRow['sent_state'] && $arrRow['sent_date']) ? 'Versendet am '.Date::parse(Config::get('datimFormat'), $arrRow['sent_date']) : 'Nicht versendet'). '</div>
<div class="limit_height'.(!Config::get('doNotCollapse') ? ' h128' : '').'">'.$content.'<hr></div>'."\n";

	}

	/**
	 * Funktion getSignatur
	 * ============================================
	 * Signatur aus Profil laden, wenn das Feld leer ist
	 *
	 * @param mixed $varValue Der gespeicherte Wert des Feldes
	 *
	 * @return string Der Wert, oder die Signatur aus dem Benutzerprofil, wenn er leer ist
	 */
	public function getSignatur($varValue)
	{
		if($varValue)
		{
			return $varValue;
		}
		else
		{
			return $this->User->fernschach_signatur;
		}
	}

	public function getTemplates(DataContainer $dc)
	{

		// Neue Templates laden
		$result = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler_mailtemplates WHERE published = ?")
		                                  ->execute(1);

		$options = array();
		while($result->next())
		{
			$options[$result->id] = $result->name.($result->description ? ' ('.$result->description.')' : '');
		}
		
		return $options;
	}

	public function getPreview(DataContainer $dc)
	{
		// Template aus Datenbank laden
		$template = '';
		if($dc->activeRecord->template)
		{
			$result = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler_mailtemplates WHERE id=?")
			                                  ->execute($dc->activeRecord->template);
			if($result->numRows)
			{
				$template = $result->template;
			}
		}

		// Spielerdatensatz laden
		$objSpieler = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE id=?")
		                                      ->execute($dc->activeRecord->pid);
		
		// Vorschau generieren
		// Signatur einfügen, wenn aktiviert
		$signatur = '';
		if($dc->activeRecord->signatur)
		{
			if($dc->activeRecord->signatur_text)
			{
				$signatur = $dc->activeRecord->signatur_text;
			}
			else
			{
				$signatur = $this->User->fernschach_signatur;
			}
		}
		$content = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getPreview($template, $dc->activeRecord->content, $signatur, $objSpieler);

		$string = '
<div class="long clr widget">
<h3><label>'.$dc->activeRecord->subject.'</label></h3>
</div>
<div class="tl_preview">
	'.$content.'
</div>
<div class="long clr widget">
<p class="tl_help tl_tip" title="">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler_mails']['preview'][1].'</p>
</div>';

		return $string;
	}

}
