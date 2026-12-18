<?php

/**
 * Tabelle tl_fernschach_spieler
 */

use Contao\Backend;
use Contao\BackendUser;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\DC_Table;
use Contao\DataContainer;
use Contao\Database;
use Contao\FilesModel;
use Contao\Image;
use Contao\Input;
use Contao\MemberModel;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Schachbulle\ContaoFernschachBundle\Classes\Scope;

$GLOBALS['TL_DCA']['tl_fernschach_spieler'] = array
(

	// Konfiguration
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'enableVersioning'            => true,
		'ctable'                      => array('tl_fernschach_spieler_mails', 'tl_fernschach_spieler_konto_beitrag', 'tl_fernschach_spieler_konto_nenngeld'),
		'onload_callback'             => array
		(
			array('tl_fernschach_spieler', 'checkPermission'),
			array('tl_fernschach_spieler', 'applyAdvancedFilter'),
			array('tl_fernschach_spieler', 'getPruefungen'),
			array('\Schachbulle\ContaoFernschachBundle\Classes\Antraege', 'abschnittOeffnen'),
			array('\Schachbulle\ContaoFernschachBundle\Classes\Helper', 'updateResetbuchungen'),
			//array('\Schachbulle\ContaoFernschachBundle\Classes\Maintenance', 'getMaintenance'),
		),
		'sql'                         => array
		(
			'keys'                    => array
			(
				'id'                    => 'primary',
				'memberId'              => 'index',
				'memberInternationalId' => 'index',
				'email1'                => 'index',
				'email2'                => 'index',
				'nachname'              => 'index'
			)
		),
		'onsubmit_callback' => array
		(
			array('\Schachbulle\ContaoFernschachBundle\Classes\PLZ', 'setBundesland'),
			// Knöpfe „Antrag zustimmen“ und „Mandat liegt vor – aufnehmen“: wirken nach dem Speichern
			array('\Schachbulle\ContaoFernschachBundle\Classes\Aufnahme', 'ausfuehren'),
		),
	),

	// Datensätze auflisten
	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => 2,
			'fields'                  => array('nachname','vorname','memberId'),
			'flag'                    => 1,
			'panelLayout'             => 'myfilter;filter;sort,search,limit',
			'panel_callback'          => array('myfilter' => array('tl_fernschach_spieler', 'generateAdvancedFilter')),
		),
		'label' => array
		(
			'fields'                  => array('memberId','nachname','vorname','birthday','plz','ort','saldo','accountChecked','beitrag','beitragChecked','nenngeld','nenngeldChecked'),
			'showColumns'             => true,
			'format'                  => '%s',
			'label_callback'          => array('tl_fernschach_spieler', 'listMembers')
		),
		'global_operations' => array
		(
			'importSpieler' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['importSpieler'],
				'href'                => 'key=importSpieler',
				'icon'                => 'bundles/contaofernschach/images/import.png',
			),
			'exportXLS' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['exportXLS'],
				'href'                => 'key=exportXLS',
				'icon'                => 'bundles/contaofernschach/images/exportEXCEL.gif',
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
			),
			'exportSEPA' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['exportSEPA'],
				'href'                => 'key=exportSEPA',
				'icon'                => 'bundles/contaofernschach/images/sepa_on.png',
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
			),
			// Vorlagen der Serienschreiben (Text 1 und 2) mit Test-E-Mail und Versand
			'schreiben' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['schreiben'],
				'href'                => 'table=tl_fernschach_schreiben',
				'icon'                => 'bundles/contaofernschach/images/email_senden.png',
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
			),
			'setNewsletter' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['setNewsletter'],
				'icon'                => 'bundles/contaofernschach/images/serienmail.png',
				'href'                => 'key=setNewsletter',
				'attributes'          => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['tl_fernschach_spieler']['setNewsletter_confirm'] ?? null) . '\'))return false;Backend.getScrollOffset()"',
			),
			'pruefeMitgliedschaften' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['pruefeMitgliedschaften'],
				'href'                => 'key=pruefeMitgliedschaften',
				'icon'                => 'bundles/contaofernschach/images/fragezeichen.png',
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
			),
			'pruefeVerstorbene' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['pruefeVerstorbene'],
				'href'                => 'key=pruefeVerstorbene',
				'icon'                => 'bundles/contaofernschach/images/verstorben.png',
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
			),
			// Schickt die Morgen-E-Mail mit den offenen Anträgen sofort, nach Rückfrage
			'morgenmail' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['morgenmail'],
				'href'                => 'key=morgenmail',
				'icon'                => 'bundles/contaofernschach/images/email_senden.png',
				'attributes'          => 'onclick="if(!confirm(\'Morgen-E-Mail mit den offenen Anträgen jetzt an die eingestellten Empfänger senden?\'))return false;Backend.getScrollOffset();"',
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
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['edit'],
				'href'                => 'act=edit',
				'icon'                => 'edit.svg',
				'button_callback'     => array('tl_fernschach_spieler', 'generateEditButton')
			),
			'emailbox' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['emailbox'],
				'href'                => 'table=tl_fernschach_spieler_mails',
				'icon'                => 'bundles/contaofernschach/images/email.png',
				'button_callback'     => array('tl_fernschach_spieler', 'toggleEmail')
			),
			'titel_normen' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['titel_normen'],
				'href'                => 'table=tl_fernschach_spieler_titel',
				'icon'                => 'bundles/contaofernschach/images/titel.png',
			),
			'copy' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['copy'],
				'href'                => 'act=copy',
				'icon'                => 'copy.svg',
				'button_callback'     => array('tl_fernschach_spieler', 'generateCopyButton')
			),
			'delete' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['delete'],
				'href'                => 'act=delete',
				'icon'                => 'delete.svg',
				'attributes'          => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? null) . '\'))return false;Backend.getScrollOffset()"',
				'button_callback'     => array('tl_fernschach_spieler', 'generateDeleteButton')
			),
			'konto' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['konto'],
				'href'                => 'table=tl_fernschach_spieler_konto',
				'icon'                => 'bundles/contaofernschach/images/euro.png',
				'button_callback'     => array('tl_fernschach_spieler', 'generateKontoButton')
			),
			'beitragskonto' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitragskonto'],
				'href'                => 'table=tl_fernschach_spieler_konto_beitrag',
				'icon'                => 'bundles/contaofernschach/images/konto_beitrag.png',
				'button_callback'     => array('tl_fernschach_spieler', 'generateKontoButton')
			),
			'nenngeldkonto' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['nenngeldkonto'],
				'href'                => 'table=tl_fernschach_spieler_konto_nenngeld',
				'icon'                => 'bundles/contaofernschach/images/konto_nenngeld.png',
				'button_callback'     => array('tl_fernschach_spieler', 'generateKontoButton')
			),
			'toggle' => array
			(
				'label'                => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['toggle'],
				'attributes'           => 'onclick="Backend.getScrollOffset()"',
				'href'                => 'act=toggle&amp;field=published',
				'icon'                => 'visible.svg',
			),
			'show' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['show'],
				'href'                => 'act=show',
				'icon'                => 'bundles/contaofernschach/images/show.svg',
				'attributes'          => 'style="margin-right:3px"',
				'button_callback'     => array('tl_fernschach_spieler', 'generateShowButton')
			),
			'sepaBeitragIcon' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragIcon'],
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
				'href'                => 'act=toggle&amp;field=sepaBeitrag',
				'icon'                => 'bundles/contaofernschach/images/sepa_on.png',
			),
			'sepaNenngeldIcon' => array
			(
				'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldIcon'],
				'attributes'          => 'onclick="Backend.getScrollOffset();"',
				'href'                => 'act=toggle&amp;field=sepaNenngeld',
				'icon'                => 'bundles/contaofernschach/images/sepa_on.png',
			),
			//'fertigIcon' => array
			//(
			//	'label'               => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['fertigIcon'],
			//	'attributes'          => 'onclick="Backend.getScrollOffset();"',
			//	'haste_ajax_operation' => array
			//	(
			//		'field'           => 'fertig',
			//		'options'         => array
			//		(
			//			array('value' => '', 'icon' => 'bundles/contaofernschach/images/unfertig.png'),
			//			array('value' => '1', 'icon' => 'bundles/contaofernschach/images/fertig.png'),
			//		)
			//	)
			//),
		)
	),

	// Paletten
	'palettes' => array
	(
		'__selector__'                => array('death', 'honor_25', 'honor_40', 'honor_50', 'honor_60', 'honor_70', 'honor_president', 'honor_member', 'sepaBeitrag', 'sepaNenngeld', 'isDeletion', 'membercheck'),
		'default'                     => '{archived_legend:hide},archived;{assign_legend:hide},memberAssign;{antrag_legend:hide},antragStatus,antragDatum,antragBeitritt,antragBeitrag,antragFrueher,antragVertreter,antragAktionen,antragProtokoll;{person_legend},nachname,vorname,titel,anrede,briefanrede,status;{live_legend},birthday,birthplace,sex,death;{adresse_legend:hide},plz,ort,bundesland,strasse,adresszusatz;{adresse2_legend:hide},plz2,ort2,bundesland2,strasse2,adresszusatz2;{telefon_legend:hide},telefon1,telefon2;{telefax_legend:hide},telefax1,telefax2;{email_legend:hide},email1,email2;{memberships_legend},memberId,memberInternationalId,isDeletion,patron,memberships,verein,membercheck;{alternativ_legend:hide},gastNummer,servertesterNummer,fremdspielerNummer;{zuzug_legend:hide},zuzug;{turnier_legend:hide},spielberechtigungen,klassenberechtigung,turnierAnmeldungenBewerbungen;{qualifikationen_legend:hide},qualifikationen;{iccf_legend:hide},titelinfo;{normen_legend},normen;{honors_legend},honor_25,honor_40,honor_50,honor_60,honor_70,honor_president,honor_member;{bank_legend:hide},inhaber,iban,bic;{beitrag_legend},beitragsschulden,checkBeitrag,contribution_paid,beitrag2026,beitrag2027;{sepaBeitrag_legend:hide},sepaBeitrag;{sepaNenngeld_legend:hide},sepaNenngeld;{download_legend},downloads;{info_legend:hide},info_beitritt,info;{publish_legend},published'
	),

	// Subpalettes
	'subpalettes' => array
	(
		'death'                       => 'deathday,deathplace',
		'honor_25'                    => 'honor_25_date',
		'honor_40'                    => 'honor_40_date',
		'honor_50'                    => 'honor_50_date',
		'honor_60'                    => 'honor_60_date',
		'honor_70'                    => 'honor_70_date',
		'honor_president'             => 'honor_president_date',
		'honor_member'                => 'honor_member_date',
		'sepaNenngeld'                => 'sepaNenngeldDatum,sepaNenngeldDatei,sepaNenngeldbox',
		'sepaBeitrag'                 => 'sepaBeitragDatum,sepaBeitragDatei,sepaBeitragbox',
		'isDeletion'                  => 'streichung',
		'membercheck'                 => 'membercheck_date,membercheck_info',
	),

	// Felder
	'fields' => array
	(
		'id' => array
		(
			'sql'                     => "int(10) unsigned NOT NULL auto_increment"
		),
		'tstamp' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['tstamp'],
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'member' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['member'],
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		// Speichert den Timestamp der letzten Prüfung der Zuordnung BdF-Mitglied
		'memberbridgeTime' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberbridgeTime'],
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'saldo' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['saldo'],
		),
		'beitrag' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitrag'],
		),
		'nenngeld' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['nenngeld'],
		),
		'accountChecked' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['accountChecked'],
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'beitragChecked' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitragChecked'],
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'nenngeldChecked' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['nenngeldChecked'],
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'archived' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['archived'],
			'exclude'                 => true,
			'filter'                  => true,
			'default'                 => false,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		// Information anzeigen, welches FE-Mitglied dem Spieler zugeordnet ist
		'memberAssign' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberAssign'],
			'input_field_callback'    => array('tl_fernschach_spieler', 'getMemberAssign'),
			'exclude'                 => true
		),
		'nachname' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['nachname'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'vorname' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['vorname'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'filter'                  => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'titel' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['titel'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50 clr'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'anrede' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['anrede'],
			'exclude'                 => true,
			'inputType'               => 'select',
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['anrede_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'w50 clr'
			),
			'sql'                     => "varchar(5) NOT NULL default ''"
		),
		'briefanrede' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['briefanrede'],
			'exclude'                 => true,
			'inputType'               => 'select',
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['briefanrede_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'w50'
			),
			'sql'                     => "varchar(30) NOT NULL default ''"
		),
		'birthday' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['birthday'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => true,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'rgxp'                => 'alnum',
				'tl_class'            => 'w50 wizard',
				'datepicker'          => true
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'birthplace' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['birthplace'],
			'exclude'                 => true,
			'search'                  => true,
			'inputType'               => 'text',
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'sex' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sex'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'select',
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sex_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'w50'
			),
			'sql'                     => "varchar(1) NOT NULL default ''"
		),
		'death' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['death'],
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
		'deathday' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['deathday'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 12,
			'inputType'               => 'text',
			// Pflichtfeld: Ohne Todestag endet die Mitgliedschaft nicht und der
			// Beitrag laeuft weiter. Die Angabe wird nur verlangt, wenn
			// "Verstorben" angehakt ist - nur dann steht das Feld in der Palette
			'eval'                    => array
			(
				'mandatory'           => true,
				'maxlength'           => 10,
				'tl_class'            => 'w50 wizard',
				'datepicker'          => true,
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			// Reihenfolge beachten: putDate macht aus der Eingabe erst die Zahl
			// JJJJMMTT, die der zweite Rueckruf mit dem gespeicherten Stand
			// vergleicht, um den Schatzmeister genau einmal zu benachrichtigen
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate'),
				array('\Schachbulle\ContaoFernschachBundle\Classes\Todesfall', 'benachrichtigeSchatzmeister')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'deathplace' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['deathplace'],
			'exclude'                 => true,
			'search'                  => false,
			'inputType'               => 'text',
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'plz' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['plz'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50 clr'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'ort' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['ort'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'bundesland' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['bundesland'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'select',
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['bundesland_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'w50 clr'
			),
			'sql'                     => "varchar(50) NOT NULL default ''"
		),
		'strasse' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['strasse'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array
			(
				'mandatory'           => false,
				'maxlength'           => 255,
				'tl_class'            => 'w50 clr'
			),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'adresszusatz' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['adresszusatz'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'plz2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['plz'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50 clr'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'ort2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['ort'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'bundesland2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['bundesland'],
			'exclude'                 => true,
			'filter'                  => false,
			'inputType'               => 'select',
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['bundesland_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'w50'
			),
			'sql'                     => "varchar(50) NOT NULL default ''"
		),
		'strasse2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['strasse'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array
			(
				'mandatory'           => false,
				'maxlength'           => 255,
				'tl_class'            => 'w50 clr'
			),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'adresszusatz2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['adresszusatz'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'telefon1' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['telefon1'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'telefon2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['telefon2'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'telefax1' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['telefax1'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'telefax2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['telefax2'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => "varchar(64) NOT NULL default ''"
		),
		'email1' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['email1'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50', 'rgxp'=>'email'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'email2' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['email2'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50', 'rgxp'=>'email'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'memberId' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberId'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 11,
			'filter'                  => false,
			'search'                  => true,
			'explanation'             => 'fernschach_spieler_bdfnummer',
			'eval'                    => array
			(
				'helpwizard'          => true,
				'mandatory'           => true,
				'maxlength'           => 20,
				'tl_class'            => 'w50',
				'unique'              => true,
			),
			'sql'                     => "varchar(20) NOT NULL default ''"
		),
		'memberInternationalId' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberInternationalId'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'eval'                    => array
			(
				'mandatory'           => false,
				'maxlength'           => 20,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(20) NOT NULL default ''"
		),
		'patron' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['patron'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50 m12',
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'isDeletion' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['isDeletion'],
			'exclude'                 => true,
			'inputType'               => 'checkbox',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'clr m12',
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'streichung' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['streichung'],
			'exclude'                 => true,
			'filter'                  => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'mandatory'           => true,
				'rgxp'                => 'alnum',
				'maxlength'           => 10,
				'tl_class'            => 'w50 wizard',
				'datepicker'          => true
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'membercheck' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membercheck'],
			'exclude'                 => true,
			'inputType'               => 'checkbox',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'clr m12',
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'membercheck_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membercheck_date'],
			'exclude'                 => true,
			'filter'                  => true,
			'search'                  => false,
			'sorting'                 => false,
			//'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'mandatory'           => true,
				'maxlength'           => 10,
				'tl_class'            => 'w50 wizard',
				'datepicker'          => true
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'membercheck_info' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membercheck_info'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => false,
			'eval'                    => array
			(
				'mandatory'           => false,
				'maxlength'           => 256,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(256) NOT NULL default ''"
		),
		'memberships' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberships'],
			'exclude'                 => true,
			'inputType'               => 'multiColumnWizard',
			'eval'                    => array
			(
				'tl_class'            => 'clr',
				'buttonPos'           => 'top',
				'columnFields'        => array
				(
					'from' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membership_from'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 200px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
					'to' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membership_to'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 200px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
					'status' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['membership_status'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 300px',
						),
					),
				)
			),
			'sql'                   => "blob NULL"
		),
		'verein' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['verein'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => false,
			'eval'                    => array
			(
				'mandatory'           => false,
				'maxlength'           => 80,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(80) NOT NULL default ''"
		),
		'zuzug' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['zuzug'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 12,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'spielberechtigungen' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['spielberechtigungen'],
			'exclude'                 => true,
			'inputType'               => 'multiColumnWizard',
			'eval'                    => array
			(
				'tl_class'            => 'clr',
				'buttonPos'           => 'top',
				'columnFields'        => array
				(
					'datum' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['spielberechtigungen_datum'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 200px',
							'rgxp'                => 'date',
							'default'             => NULL,
							'tl_class'            => 'w50 wizard',
							'datepicker'          => true
						),
					),
					'datei' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['spielberechtigungen_datei'],
						'exclude'                 => true,
						'search'                  => false,
						'inputType'               => 'fileTree',
						'eval'                    => array
						(
							'multiple'            => false,
							'fieldType'           => 'checkbox',
							'files'               => true,
							'mandatory'           => false,
							'style'               => 'width: 200px',
						),
					),
				)
			),
			'sql'                   => "blob NULL"
		),
		'klassenberechtigung' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['klassenberechtigung'],
			'exclude'                 => true,
			'inputType'               => 'select',
			'filter'                  => true,
			'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['klassenberechtigung_options'],
			'eval'                    => array
			(
				'includeBlankOption'  => true,
				'mandatory'           => false,
				'tl_class'            => 'long'
			),
			'sql'                     => "varchar(5) NOT NULL default ''"
		),
		// Gibt die Anmeldungen und Bewerbungen zu Turnieren aus
		'turnierAnmeldungenBewerbungen' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['turnierAnmeldungenBewerbungen'],
			'input_field_callback'    => array('tl_fernschach_spieler', 'getTournaments'),
			'eval'                    => array
			(
				'tl_class'            => 'long',
			),
		),
		'gastNummer' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['gastNummer'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'explanation'             => 'fernschach_spieler_bdfnummer',
			'eval'                    => array
			(
				'helpwizard'          => true,
				'mandatory'           => false,
				'maxlength'           => 20,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(20) NOT NULL default ''"
		),
		'servertesterNummer' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['servertesterNummer'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'explanation'             => 'fernschach_spieler_bdfnummer',
			'eval'                    => array
			(
				'helpwizard'          => true,
				'mandatory'           => false,
				'maxlength'           => 20,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(20) NOT NULL default ''"
		),
		'fremdspielerNummer' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['fremdspielerNummer'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => true,
			'flag'                    => 1,
			'filter'                  => false,
			'search'                  => true,
			'explanation'             => 'fernschach_spieler_bdfnummer',
			'eval'                    => array
			(
				'helpwizard'          => true,
				'mandatory'           => false,
				'maxlength'           => 20,
				'tl_class'            => 'w50',
			),
			'sql'                     => "varchar(20) NOT NULL default ''"
		),
		'qualifikationen' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikationen'],
			'exclude'                 => true,
			'inputType'               => 'multiColumnWizard',
			'eval'                    => array
			(
				'tl_class'            => 'clr',
				'buttonPos'           => 'top',
				'columnFields'        => array
				(
					'fuer' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_fuer'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 200px',
						),
					),
					'im_turnier' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_im_turnier'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 200px',
						),
					),
					'vom' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_vom'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 100px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
					'gueltig_bis' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_gueltig_bis'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 100px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
					'genutzt_fuer' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_genutzt_fuer'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 200px',
						),
					),
					'angemeldet_am' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['qualifikation_angemeldet_am'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 100px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
				)
			),
			'sql'                   => "blob NULL"
		),
		'titelinfo' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['titelinfo'],
			'inputType'               => 'textarea',
			'exclude'                 => true,
			'search'                  => false,
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'long clr'
			),
			'sql'                     => "text NULL"
		),
		'honor_25' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_25'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_25_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_25_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_40' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_40'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_40_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_40_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_50' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_50'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_50_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_50_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_60' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_60'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_60_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_60_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_70' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_70'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_70_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_70_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_president' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_president'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_president_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_president_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'honor_member' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_member'],
			'inputType'               => 'checkbox',
			'exclude'                 => true,
			'default'                 => '',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'w50 clr',
				'isBoolean'           => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'honor_member_date' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['honor_member_date'],
			'exclude'                 => true,
			'search'                  => false,
			'sorting'                 => false,
			'flag'                    => 11,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'maxlength'           => 10,
				'tl_class'            => 'w50 clr',
				'rgxp'                => 'alnum'
			),
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
			),
			'save_callback' => array
			(
				array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
			),
			'sql'                     => "int(8) unsigned NOT NULL default '0'"
		),
		'normen' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen'],
			'exclude'                 => true,
			'inputType'               => 'multiColumnWizard',
			'eval'                    => array
			(
				'tl_class'            => 'clr',
				'buttonPos'           => 'top',
				'columnFields'        => array
				(
					'title' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen_title'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'select',
						'options'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen_title_options'],
						'eval'                    => array
						(
							'includeBlankOption'  => true,
							'style'               => 'width: 280px',
						),
					),
					'date' => array
					(
						'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen_date'],
						'exclude'                 => true,
						'search'                  => false,
						'sorting'                 => true,
						'flag'                    => 12,
						'inputType'               => 'text',
						'eval'                    => array
						(
							'maxlength'           => 10,
							'style'               => 'width: 130px',
							'rgxp'                => 'alnum'
						),
						'load_callback'           => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'getDate')
						),
						'save_callback' => array
						(
							array('\Schachbulle\ContaoHelperBundle\Classes\Helper', 'putDate')
						),
					),
					'tournament' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen_tournament'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 240px',
						),
					),
					'url' => array
					(
						'label'                 => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['normen_url'],
						'exclude'               => true,
						'inputType'             => 'text',
						'eval'                  => array
						(
							'style'             => 'width: 240px',
						),
					),
				)
			),
			'sql'                   => "blob NULL"
		),
		'inhaber' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['inhaber'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => "varchar(255) NOT NULL default ''"
		),
		'iban' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['iban'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>22, 'tl_class'=>'w50 clr'),
			'sql'                     => "varchar(22) NOT NULL default ''"
		),
		'bic' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['bic'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'sorting'                 => false,
			'flag'                    => 1,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'maxlength'=>11, 'tl_class'=>'w50'),
			'sql'                     => "varchar(11) NOT NULL default ''"
		),
		'sepaBeitrag' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitrag'],
			'toggle'                  => true, // Aktiviert den Contao-eigenen Schnellschalter in der Übersicht
			'exclude'                 => true,
			'inputType'               => 'checkbox',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'clr m12',
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		// Tag der Unterschrift unter das Mandat; gehört in jede Lastschrift (DtOfSgntr)
		'sepaBeitragDatum' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragDatum'],
			'exclude'                 => true,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'rgxp'                => 'date',
				'datepicker'          => true,
				'tl_class'            => 'w50 wizard clr'
			),
			'sql'                     => "varchar(10) NOT NULL default ''"
		),
		'sepaBeitragDatei' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragDatei'],
			'exclude'                 => true,
			'inputType'               => 'fileTree',
			'eval'                    => array
			(
				'filesOnly'           => true,
				'fieldType'           => 'radio',
				'mandatory'           => false,
				'tl_class'            => 'clr'
			),
			'sql'                     => "binary(16) NULL"
		),
		'sepaBeitragbox' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragbox'],
			'exclude'                 => true,
			'input_field_callback'    => array('tl_fernschach_spieler', 'getBeitragbox')
		),
		'sepaNenngeld' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeld'],
			'toggle'                  => true, // Aktiviert den Contao-eigenen Schnellschalter in der Übersicht
			'exclude'                 => true,
			'inputType'               => 'checkbox',
			'filter'                  => true,
			'eval'                    => array
			(
				'submitOnChange'      => true,
				'tl_class'            => 'clr m12',
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		// Tag der Unterschrift unter das Nenngeld-Mandat; gehört in jede Lastschrift (DtOfSgntr)
		'sepaNenngeldDatum' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldDatum'],
			'exclude'                 => true,
			'inputType'               => 'text',
			'eval'                    => array
			(
				'rgxp'                => 'date',
				'datepicker'          => true,
				'tl_class'            => 'w50 wizard clr'
			),
			'sql'                     => "varchar(10) NOT NULL default ''"
		),
		'sepaNenngeldDatei' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldDatei'],
			'exclude'                 => true,
			'inputType'               => 'fileTree',
			'eval'                    => array
			(
				'filesOnly'           => true,
				'fieldType'           => 'radio',
				'mandatory'           => false,
				'tl_class'            => 'clr'
			),
			'sql'                     => "binary(16) NULL"
		),
		'sepaNenngeldbox' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldbox'],
			'exclude'                 => true,
			'input_field_callback'    => array('tl_fernschach_spieler', 'getNenngeldbox')
		),
		'downloads' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['downloads'],
			'exclude'                 => true,
			'inputType'               => 'fileTree',
			'eval'                    => array
			(
				'multiple'            => true,
				'fieldType'           => 'checkbox',
				'files'               => true,
				'mandatory'           => false
			),
			'sql'                     => "blob NULL",
		),
		'info_beitritt' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['info_beitritt'],
			'inputType'               => 'textarea',
			'exclude'                 => true,
			'search'                  => false,
			'eval'                    => array('mandatory'=>false, 'tl_class'=>'long'),
			'sql'                     => "text NULL"
		),
		'info' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['info'],
			'inputType'               => 'textarea',
			'exclude'                 => true,
			'search'                  => true,
			'eval'                    => array('mandatory'=>false, 'tl_class'=>'long'),
			'sql'                     => "text NULL"
		),
		// Stand des Antrags auf Mitgliedschaft; leer bei Bestandsmitgliedern.
		// Offen ist ein Antrag, solange er „eingegangen“ ist.
		'antragStatus' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragStatus'],
			'inputType'               => 'select',
			'exclude'                 => true,
			'filter'                  => true,
			'options'                 => array_keys(\Schachbulle\ContaoFernschachBundle\Classes\Antraege::STATUS),
			'reference'               => \Schachbulle\ContaoFernschachBundle\Classes\Antraege::STATUS,
			'eval'                    => array('includeBlankOption'=>true, 'blankOptionLabel'=>'kein Antrag', 'tl_class'=>'w50', 'doNotCopy'=>true),
			'save_callback'           => array
			(
				array('\Schachbulle\ContaoFernschachBundle\Classes\Antraege', 'statusSpeichern')
			),
			'sql'                     => "varchar(16) NOT NULL default ''"
		),
		// Eingang des Antrags; danach richten sich „neu“ und „lange offen“
		'antragDatum' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragDatum'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'eval'                    => array('rgxp'=>'datim', 'datepicker'=>true, 'tl_class'=>'w50 wizard', 'doNotCopy'=>true),
			'save_callback'           => array
			(
				array('\Schachbulle\ContaoFernschachBundle\Classes\Antraege', 'datumVorgeben')
			),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		// Jeder Statuswechsel und jede E-Mail zum Antrag mit Datum. Nur Anzeige:
		// Ein Eingabefeld überschriebe beim Speichern die neue Zeile mit dem alten Stand.
		'antragProtokoll' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragProtokoll'],
			'exclude'                 => true,
			'input_field_callback'    => array('\Schachbulle\ContaoFernschachBundle\Classes\Antraege', 'protokollAnzeigen'),
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "text NULL"
		),
		// Etappe 3: Angaben aus dem Antrag und Stand der Aufnahme (Classes\Aufnahme)
		'antragBeitritt' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragBeitritt'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'load_callback'           => array
			(
				array('\Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Vorlagen', 'datumLeer')
			),
			'eval'                    => array('rgxp'=>'date', 'datepicker'=>true, 'tl_class'=>'w50 wizard clr', 'doNotCopy'=>true),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'antragBeitrag' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragBeitrag'],
			'inputType'               => 'select',
			'exclude'                 => true,
			'options'                 => array_keys(\Schachbulle\ContaoFernschachBundle\Classes\Aufnahme::BEITRAG),
			'reference'               => \Schachbulle\ContaoFernschachBundle\Classes\Aufnahme::BEITRAG,
			'eval'                    => array('includeBlankOption'=>true, 'tl_class'=>'w50', 'doNotCopy'=>true),
			'sql'                     => "varchar(16) NOT NULL default ''"
		),
		// Rückkehrer: früherer Datensatz, in den der Antrag mit der zweiten Zustimmung übernommen wird
		'antragFrueher' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragFrueher'],
			'inputType'               => 'select',
			'exclude'                 => true,
			'options_callback'        => array('\Schachbulle\ContaoFernschachBundle\Classes\Aufnahme', 'kandidaten'),
			'eval'                    => array('includeBlankOption'=>true, 'blankOptionLabel'=>'kein früheres Mitglied', 'tl_class'=>'w50 clr', 'doNotCopy'=>true),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'antragVertreter' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragVertreter'],
			'inputType'               => 'text',
			'exclude'                 => true,
			'eval'                    => array('maxlength'=>128, 'tl_class'=>'w50', 'doNotCopy'=>true),
			'sql'                     => "varchar(128) NOT NULL default ''"
		),
		// Nur Anzeige: Stand, Zustimmungen und Knöpfe; ohne Spalte in der Datenbank
		'antragAktionen' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['antragAktionen'],
			'exclude'                 => false,
			'input_field_callback'    => array('\Schachbulle\ContaoFernschachBundle\Classes\Aufnahme', 'anzeigen'),
		),
		// Intern: Zustimmungen (Benutzer, Name, Zeit), Tag der Aufnahme, erste Anmeldung im internen Bereich
		'antragZustimmungen' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "blob NULL"
		),
		'antragAufnahme' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'antragZugang' => array
		(
			'eval'                    => array('doNotCopy'=>true),
			'sql'                     => "int(10) unsigned NOT NULL default '0'"
		),
		'beitragsschulden' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitragsschulden'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
				'boolean'             => true,
				'doNotCopy'           => false
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'checkBeitrag' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['checkBeitrag'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50 clr',
				'boolean'             => true,
				'doNotCopy'           => false
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'contribution_paid' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['contribution_paid'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
				'boolean'             => true,
				'doNotCopy'           => false
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'beitrag2026' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitrag2026'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
				'boolean'             => true,
				'doNotCopy'           => false
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'beitrag2027' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['beitrag2027'],
			'exclude'                 => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
				'boolean'             => true,
				'doNotCopy'           => false
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		'published' => array
		(
			'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['published'],
			'toggle'                  => true, // Aktiviert den Contao-eigenen Schnellschalter in der Übersicht
			'exclude'                 => true,
			'filter'                  => true,
			'default'                 => 1,
			'inputType'               => 'checkbox',
			'eval'                    => array
			(
				'mandatory'           => false,
				'tl_class'            => 'w50',
				'doNotCopy'           => false,
				'boolean'             => true
			),
			'sql'                     => "char(1) NOT NULL default ''"
		),
		//'fertig' => array
		//(
		//	'label'                   => &$GLOBALS['TL_LANG']['tl_fernschach_spieler']['fertig'],
		//	'exclude'                 => true,
		//	'filter'                  => true,
		//	'default'                 => '',
		//	'inputType'               => 'checkbox',
		//	'eval'                    => array
		//	(
		//		'mandatory'           => false,
		//		'tl_class'            => 'w50',
		//	),
		//	'sql'                     => "char(1) NOT NULL default ''"
		//),
	)
);

/**
 * Class tl_member_aktivicon
 */
/**
 * Class tl_member_aktivicon
 */
class tl_fernschach_spieler extends Backend
{

	public $Titeltraeger = array();
	
	/**
	 * Import the back end user object
	 */
	public function __construct()
	{
		parent::__construct();
		$this->import(BackendUser::class, 'User');
		$this->Titeltraeger = array
		(
			'500' => 'FSGM',
			'501' => 'SIM',
			'502' => 'FSIM',
			'503' => 'CCM',
			'504' => 'CCE',
			'505' => 'LGM',
			'506' => 'LIM',
			'507' => 'NFMG',
			'508' => 'NFMS',
			'509' => 'NFMB',
			'510' => 'NFM',
			'511' => 'NFFM',
			'512' => 'NSFM',
			'513' => 'NMK',
			'514' => 'NJFM',
		);
	}

	public function getPruefungen()
	{
		if($this->User->hasAccess('viewNegative', 'fernschach_spieler'))
		{
			// Benutzer hat die Erlaubnis, das Ergebnis der letzten Nenngeldprüfung anzusehen
			$file = System::getContainer()->getParameter('kernel.project_dir').'/system/tmp/contao-fernschach-bundle_nenngeld.txt';
			if(file_exists($file))
			{
				$content = file_get_contents($file);
				Message::addConfirmation($content);
			}
		}

		$file = System::getContainer()->getParameter('kernel.project_dir').'/system/tmp/contao-fernschach-bundle_mitgliederpruefung.txt';
		if(file_exists($file))
		{
			$content = file_get_contents($file);
			Message::addConfirmation($content);
		}
	}

	/**
	 * Prüfe Zugangsrechte für tl_fernschach_spieler
	 *
	 * @return void
	 */
	public function checkPermission()
	{
		if($this->User->isAdmin)
		{
			return;
		}

		// Zugriff auf globale Operationen prüfen
		if(!$this->User->hasAccess('import', 'fernschach_spieler')) unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['global_operations']['importSpieler']);
		if(!$this->User->hasAccess('export', 'fernschach_spieler')) unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['global_operations']['exportXLS']);
		if(!$this->User->hasAccess('sepa', 'fernschach_spieler')) unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['global_operations']['exportSEPA']);
		if(!$this->User->hasAccess('schreiben', 'fernschach_spieler')) unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['global_operations']['schreiben']);
		if(!$this->User->hasAccess('all', 'fernschach_spieler')) unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['global_operations']['all']);
		if(!$this->User->hasAccess('create', 'fernschach_spieler')) $GLOBALS['TL_DCA']['tl_fernschach_spieler']['config']['closed'] = true;

		// Aktuelle Aktion von act prüfen
		switch (Input::get('act'))
		{
			case 'create': // Spieler anlegen
				if(!$this->User->hasAccess('create', 'fernschach_spieler'))
				{
					Scope::log('Fernschach-Verwaltung: Keine Rechte, um einen neuen Spieler anzulegen.', __METHOD__, ContaoContext::ERROR);
					$this->redirect('contao/main.php?act=error');
				}
				break;

			case 'copy': // Spieler kopieren
				if(!$this->User->hasAccess('copy', 'fernschach_spieler'))
				{
					Scope::log('Fernschach-Verwaltung: Keine Rechte, um einen Spieler zu kopieren.', __METHOD__, ContaoContext::ERROR);
					$this->redirect('contao/main.php?act=error');
				}
				break;

			case 'toggle': // Spieler aktivieren/deaktivieren
				if(!$this->User->hasAccess('toggle', 'fernschach_spieler'))
				{
					Scope::log('Fernschach-Verwaltung: Keine Rechte, um eine Spieler zu (de)aktivieren.', __METHOD__, ContaoContext::ERROR);
					$this->redirect('contao/main.php?act=error');
				}
				break;

			case 'show': // Infobox
				if(!$this->User->hasAccess('show', 'fernschach_spieler'))
				{
					Scope::log('Fernschach-Verwaltung: Keine Rechte, um eine Spieler-Infobox anzuzeigen.', __METHOD__, ContaoContext::ERROR);
					$this->redirect('contao/main.php?act=error');
				}
				break;

			case 'edit': // Spieler bearbeiten
				if(!$this->User->hasAccess('edit', 'fernschach_spieler'))
				{
					Scope::log('Fernschach-Verwaltung: Keine Rechte, um einen Spieler zu bearbeiten.', __METHOD__, ContaoContext::ERROR);
					$this->redirect('contao/main.php?act=error');
				}
				break;

			default:
				// Aktuelle Aktion von key prüfen
				switch (Input::get('key'))
				{
					case 'importSpieler': // Spieler importieren
						if(!$this->User->hasAccess('import', 'fernschach_spieler'))
						{
							Scope::log('Fernschach-Verwaltung: Keine Rechte, um Spieler zu importieren.', __METHOD__, ContaoContext::ERROR);
							$this->redirect('contao/main.php?act=error');
						}
						break;

					case 'exportXLS': // Spieler exportieren
						if(!$this->User->hasAccess('export', 'fernschach_spieler'))
						{
							Scope::log('Fernschach-Verwaltung: Keine Rechte, um Spieler zu exportieren.', __METHOD__, ContaoContext::ERROR);
							$this->redirect('contao/main.php?act=error');
						}
						break;

					case 'exportSEPA': // SEPA-Lastschrift erzeugen
						if(!$this->User->hasAccess('sepa', 'fernschach_spieler'))
						{
							Scope::log('Fernschach-Verwaltung: Keine Rechte, um eine SEPA-Lastschrift zu erzeugen.', __METHOD__, ContaoContext::ERROR);
							$this->redirect('contao/main.php?act=error');
						}
						break;

					default:
				}

				// Buchungen eines Spielers aufgerufen?
				if(Input::get('do') == 'fernschach-spieler' && Input::get('table') == 'tl_fernschach_spieler_konto' && Input::get('id') > 0 && !Input::get('act'))
				{
					if(!$this->User->hasAccess('konto', 'fernschach_spieler'))
					{
						Scope::log('Fernschach-Verwaltung: Keine Rechte, um die Buchungen eines Spieler anzusehen.', __METHOD__, ContaoContext::ERROR);
						$this->redirect('contao/main.php?act=error');
					}
				}
		}

		// Berechtigungen Infobox setzen
		foreach($GLOBALS['TL_DCA']['tl_fernschach_spieler']['fields'] as $key => $value)
		{
			if(!$this->User->hasAccess('tl_fernschach_spieler::'.$key, 'alexf'))
			{
				// Benutzer Zugriff auf dieses Feld sperren
				$GLOBALS['TL_DCA']['tl_fernschach_spieler']['fields'][$key]['eval']['doNotShow'] = true;

				// Zusätzlich Toggle abschalten, wenn published nicht erlaubt ist
				if($key == 'published')
				{
					unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['operations']['toggle']);
				}

				// Zusätzlich FertigIcon abschalten, wenn fertig nicht erlaubt ist
				if($key == 'fertig')
				{
					unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['operations']['fertigIcon']);
				}

				// Zusätzlich sepaBeitragIcon abschalten, wenn Feld sepaBeitrag nicht erlaubt ist
				if($key == 'sepaBeitrag')
				{
					unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['operations']['sepaBeitragIcon']);
				}
				// Zusätzlich sepaNenngeldIcon abschalten, wenn Feld sepaNenngeld nicht erlaubt ist
				if($key == 'sepaNenngeld')
				{
					unset($GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['operations']['sepaNenngeldIcon']);
				}
			}
		}

	}

	/**
	 * Datensätze auflisten
	 *
	 * @param mixed $row
	 * @param mixed $label
	 * @param DataContainer $dc
	 * @param mixed $args
	 *
	 * @return string
	 */
	public function listMembers($row, $label, DataContainer $dc, $args)
	{
		//echo "<pre>";
		//print_r($args);
		//echo "</pre>";
		$args[3] = \Schachbulle\ContaoHelperBundle\Classes\Helper::getDate($args[3]); // Geburtstag von JJJJMMTT umwandeln in TT.MM.JJJJ

		if($row['archived'])
		{
			for($x = 0; $x < count($args); $x++)
			{
				$args[$x] = '<span style="color:#B6B6B6;">'.$args[$x].'</span>';
			}
		}

		// Kontostand (tl_fernschach_spieler_konto, was bald gelöscht wird) ausgeben
		$salden = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getSaldo($row['id']);
		if($salden)
		{
			$value = end($salden);
			$wert = str_replace('.', ',', sprintf('%0.2f', $value));
			if($value > 0)
			{
				$html = '<span style="color:green;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			elseif($value < 0)
			{
				$html = '<span style="color:red;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			else
			{
				$html = $wert.'&nbsp;€';
			}
			$args[6] = $html;
		}
		else $args[6] = '0,00&nbsp;€';

		// Resetbuchung 01.04.2023 prüfen
		$reset = new \Schachbulle\ContaoFernschachBundle\Classes\Konto\Resetbuchung_2023($row['id']);
		$checked = $reset->getResetbuchung();
		if($checked) $args[7] = '<img title="Das Konto wurde geprüft (Resetbuchung ab 01.04.2023 vorhanden)." src="bundles/contaofernschach/images/ja.png" width="12" align="middle">';
		else $args[7] = '<img title="Das Konto wurde noch nicht geprüft (Resetbuchung ab 01.04.2023 nicht vorhanden)." src="bundles/contaofernschach/images/nein.png" width="12" align="middle">';

		// Kontostand (tl_fernschach_spieler_konto_beitrag) ausgeben
		$salden = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getSaldo($row['id'], '_beitrag');
		if($salden)
		{
			$value = end($salden);
			$wert = str_replace('.', ',', sprintf('%0.2f', $value));
			if($value > 0)
			{
				$html = '<span style="color:green;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			elseif($value < 0)
			{
				$html = '<span style="color:red;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			else
			{
				$html = $wert.'&nbsp;€';
			}
			$args[8] = $html;
		}
		else $args[8] = '0,00&nbsp;€';

		// Kontoprüfung ausgeben
		$reset = new \Schachbulle\ContaoFernschachBundle\Classes\Konto\Resetbuchung_2023($row['id'], 'b');
		$checked = $reset->getResetbuchung();
		if($checked) $args[9] = '<img title="Das Beitragskonto wurde geprüft (Resetbuchung ab 01.04.2023 vorhanden)." src="bundles/contaofernschach/images/ja.png" width="12" align="middle">';
		else $args[9] = '<img title="Das Beitragskonto wurde noch nicht geprüft (Resetbuchung ab 01.04.2023 nicht vorhanden)." src="bundles/contaofernschach/images/nein.png" width="12" align="middle">';

		// Kontostand (tl_fernschach_spieler_konto_nenngeld) ausgeben
		$salden = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getSaldo($row['id'], '_nenngeld');
		if($salden)
		{
			$value = end($salden);
			$wert = str_replace('.', ',', sprintf('%0.2f', $value));
			if($value > 0)
			{
				$html = '<span style="color:green;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			elseif($value < 0)
			{
				$html = '<span style="color:red;">';
				$html .= $wert.'&nbsp;€';
				$html .= '<span>';
			}
			else
			{
				$html = $wert.'&nbsp;€';
			}
			$args[10] = $html;
		}
		else $args[10] = '0,00&nbsp;€';

		// Kontoprüfung ausgeben
		$reset = new \Schachbulle\ContaoFernschachBundle\Classes\Konto\Resetbuchung_2023($row['id'], 'n');
		$checked = $reset->getResetbuchung();
		if($checked) $args[11] = '<img title="Das Nenngeldkonto wurde geprüft (Resetbuchung ab 01.04.2023 vorhanden)." src="bundles/contaofernschach/images/ja.png" width="12" align="middle">';
		else $args[11] = '<img title="Das Nenngeldkonto wurde noch nicht geprüft (Resetbuchung ab 01.04.2023 nicht vorhanden)." src="bundles/contaofernschach/images/nein.png" width="12" align="middle">';

		// Zugriffsrechte auf Felder prüfen
		if(!$this->User->hasAccess('tl_fernschach_spieler::memberId', 'alexf')) $args[0] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('tl_fernschach_spieler::nachname', 'alexf')) $args[1] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('tl_fernschach_spieler::vorname', 'alexf')) $args[2] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('tl_fernschach_spieler::birthday', 'alexf')) $args[3] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('tl_fernschach_spieler::plz', 'alexf')) $args[4] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('tl_fernschach_spieler::ort', 'alexf')) $args[5] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('saldo', 'fernschach_spieler')) $args[6] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('accountChecked', 'fernschach_spieler')) $args[7] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('saldo', 'fernschach_spieler')) $args[8] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('accountChecked', 'fernschach_spieler')) $args[9] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('saldo', 'fernschach_spieler')) $args[10] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
		if(!$this->User->hasAccess('accountChecked', 'fernschach_spieler')) $args[11] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';

		// Zugriffsrechte auf weitere Sortierfelder prüfen
		$session = Scope::getBackendSession();
		switch(isset($session['sorting']['tl_fernschach_spieler']))
		{
			case 'fremdspielerNummer':
			case 'gastNummer':
			case 'memberInternationalId':
			case 'servertesterNummer':
				if(!$this->User->hasAccess('tl_fernschach_spieler::'.$session['sorting']['tl_fernschach_spieler'], 'alexf')) $args[8] = '<span title="Kein Zugriff">&bull;&bull;&bull;</span>';
				break;
			default:
		}

		// Datensatz komplett zurückgeben
		return $args;
	}

	public function generateAdvancedFilter(DataContainer $dc)
	{

		if(Input::get('id') > 0) return '';

		$session = Scope::getBackendSession();

		// Filters
		$arrFilters = array
		(
			'tfs_filter'   => array
			(
				'name'    => 'tfs_filter',
				'label'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_extended'],
				'options' => array
				(
					'2'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_birthday_failed'],
					'3'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_iccf_failed'],
					'4'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_mail_failed'],
					'6'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_mail_multiple'],
					'5'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_beitrag_minus'],
					'8'   => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_none_members'],
					'101' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearNext'],
					'100' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearThis'],
					'99'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus1'],
					'98'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus2'],
					'97'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus3'],
					'96'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus4'],
					'95'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus5'],
					'94'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus6'],
					'93'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus7'],
					'92'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus8'],
					'91'  => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_active_members_yearMinus9'],
					'201' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearNext'],
					'200' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearThis'],
					'199' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus1'],
					'198' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus2'],
					'197' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus3'],
					'196' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus4'],
					'195' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus5'],
					'194' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus6'],
					'193' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus7'],
					'192' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus8'],
					'191' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus9'],
					'190' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus10'],
					'189' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus11'],
					'188' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus12'],
					'187' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus13'],
					'186' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus14'],
					'185' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus15'],
					'184' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_members_yearMinus16'],
					'301' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearNext'],
					'300' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearThis'],
					'299' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus1'],
					'298' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus2'],
					'297' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus3'],
					'296' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus4'],
					'295' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus5'],
					'294' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus6'],
					'293' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus7'],
					'292' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus8'],
					'291' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_is_members_yearMinus9'],
					'406' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_nenngeld_month6'],
					'412' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_nenngeld_month12'],
					'424' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_no_nenngeld_month24'],
					'500' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_fsgm'],
					'501' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_sim'],
					'502' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_fsim'],
					'503' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_ccm'],
					'504' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_cce'],
					'505' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_lgm'],
					'506' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_lim'],
					'507' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nfmg'],
					'508' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nfms'],
					'509' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nfmb'],
					'510' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nfm'],
					'511' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nffm'],
					'512' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nsfm'],
					'513' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_nmk'],
					'514' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_titel_njfm'],
					'600' => $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter_emails'],
				)
			),
		);

		$strBuffer = '<div class="tl_filter tfs_filter tl_subpanel"><strong>' . $GLOBALS['TL_LANG']['tl_fernschach_spieler']['filter'] . ':</strong> ' . "\n";

		// Generate filters
		foreach ($arrFilters as $arrFilter)
		{
			$strOptions = '<option value="' . $arrFilter['name'] . '">' . $arrFilter['label'] . '</option>' . "\n";
			$strOptions .= '<option value="' . $arrFilter['name'] . '">---</option>' . "\n";

			// Prüfen ob ein Filter gesetzt ist
			if(isset($session['filter']['tl_fernschach_spielerFilter']['tfs_filter']))
			{
				$filterwert = $session['filter']['tl_fernschach_spielerFilter']['tfs_filter'];
			}
			else $filterwert = '';

			// Generate options
			foreach($arrFilter['options'] as $k => $v)
			{
				$strOptions .= '<option value="' . $k . '"' . (((string)$filterwert === (string)$k) ? ' selected' : '') . '>' . $v . '</option>' . "\n";
			}

		}

		$strBuffer .= '<select name="' . $arrFilter['name'] . '" id="' . $arrFilter['name'] . '" class="tl_select' . (isset($session['filter']['tl_fernschach_spielerFilter'][$arrFilter['name']]) ? ' active' : '') . '">'.$strOptions.'</select>' . "\n";

		return $strBuffer . '</div>';

	}


	public function applyAdvancedFilter()
	{

		$session = Scope::getBackendSession();

		// Filterwerte in der Sitzung speichern
		foreach($_POST as $k => $v)
		{
			if(substr($k, 0, 4) != 'tfs_')
			{
				continue;
			}

			// Filter zurücksetzen
			if($k == Input::post($k))
			{
				unset($session['filter']['tl_fernschach_spielerFilter'][$k]);
			}
			// Filter zuweisen
			else
			{
				$session['filter']['tl_fernschach_spielerFilter'][$k] = Input::post($k);
			}
		}

		Scope::setBackendSession($session);

		if(Input::get('id') > 0 || !isset($session['filter']['tl_fernschach_spielerFilter']))
		{
			return;
		}

		$arrPlayers = null;

		if(isset($session['filter']['tl_fernschach_spielerFilter']['tfs_filter']))
		{
			switch($session['filter']['tl_fernschach_spielerFilter']['tfs_filter'])
			{
				case '2': // Geburtsdatum fehlt
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE birthday = ? OR birthday = ?")
					                                      ->execute(0, '');
					$arrPlayers = is_array($arrPlayers) ? array_intersect($arrPlayers, $objPlayers->fetchEach('id')) : $objPlayers->fetchEach('id');
					break;

				case '3': // ICCF-Nummer fehlt
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE memberInternationalId = ?")
					                                      ->execute('');
					$arrPlayers = is_array($arrPlayers) ? array_intersect($arrPlayers, $objPlayers->fetchEach('id')) : $objPlayers->fetchEach('id');
					break;

				case '4': // E-Mail fehlt
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE email1 = ? AND email2 = ?")
					                                      ->execute('', '');
					$arrPlayers = is_array($arrPlayers) ? array_intersect($arrPlayers, $objPlayers->fetchEach('id')) : $objPlayers->fetchEach('id');
					break;

				case '6': // Doppelte 1. E-Mail-Adressen suchen
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE email1 != ? AND email1 IN (SELECT email1 FROM tl_fernschach_spieler GROUP BY email1 HAVING COUNT(*) > 1) ORDER BY email1")
					                                      ->execute('');
					if($objPlayers->numRows)
					{
						while($objPlayers->next())
						{
							$arrPlayers[] = $objPlayers->id;
						}
					}
					$arrPlayers = is_array($arrPlayers) ? array_intersect($arrPlayers, $objPlayers->fetchEach('id')) : $objPlayers->fetchEach('id');
					break;

				case '5': // Spieler mit Beitrag im Minus
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler")
					                                      ->execute();
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						while($objPlayers->next())
						{
							// Salden des Spielers laden, wenn letzter Saldo unter 0, dann Spieler auswählen
							$salden = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getSaldo($objPlayers->id, 'beitrag');
							if(end($salden) < 0) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '101': // Mitgliedsende 31.12. nächstes Jahr
				case '100': // Mitgliedsende 31.12. dieses Jahr
				case '99': // Mitgliedsende 31.12. letztes Jahr
				case '98': // Mitgliedsende 31.12. minus 2 Jahre
				case '97': // Mitgliedsende 31.12. minus 3 Jahre
				case '96': // Mitgliedsende 31.12. minus 4 Jahre
				case '95': // Mitgliedsende 31.12. minus 5 Jahre
				case '94': // Mitgliedsende 31.12. minus 6 Jahre
				case '93': // Mitgliedsende 31.12. minus 7 Jahre
				case '92': // Mitgliedsende 31.12. minus 8 Jahre
				case '91': // Mitgliedsende 31.12. minus 9 Jahre
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler")
					                                      ->execute();
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						$datum = (date('Y') + $session['filter']['tl_fernschach_spielerFilter']['tfs_filter'] - 100).'1231';
						while($objPlayers->next())
						{
							// Ende einer Mitgliedschaft suchen (memberships)
							$found = \Schachbulle\ContaoFernschachBundle\Classes\Helper::searchMembership($objPlayers->memberships, $datum);
							if($found) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '201': // Nicht Mitglied nach 31.12. nächstes Jahr
				case '200': // Nicht Mitglied nach 31.12. dieses Jahr
				case '199': // Nicht Mitglied nach 31.12. letztes Jahr
				case '198': // Nicht Mitglied nach 31.12. minus 2 Jahre
				case '197': // Nicht Mitglied nach 31.12. minus 3 Jahre
				case '196': // Nicht Mitglied nach 31.12. minus 4 Jahre
				case '195': // Nicht Mitglied nach 31.12. minus 5 Jahre
				case '194': // Nicht Mitglied nach 31.12. minus 6 Jahre
				case '193': // Nicht Mitglied nach 31.12. minus 7 Jahre
				case '192': // Nicht Mitglied nach 31.12. minus 8 Jahre
				case '191': // Nicht Mitglied nach 31.12. minus 9 Jahre
				case '190': // Nicht Mitglied nach 31.12. minus 10 Jahre
				case '189': // Nicht Mitglied nach 31.12. minus 11 Jahre
				case '188': // Nicht Mitglied nach 31.12. minus 12 Jahre
				case '187': // Nicht Mitglied nach 31.12. minus 13 Jahre
				case '186': // Nicht Mitglied nach 31.12. minus 14 Jahre
				case '185': // Nicht Mitglied nach 31.12. minus 15 Jahre
				case '184': // Nicht Mitglied nach 31.12. minus 16 Jahre
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler")
					                                      ->execute();
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						$datum = (date('Y') + $session['filter']['tl_fernschach_spielerFilter']['tfs_filter'] - 200).'1231';
						while($objPlayers->next())
						{
							// Ende einer Mitgliedschaft suchen (memberships)
							$found = \Schachbulle\ContaoFernschachBundle\Classes\Helper::searchNoMembership($objPlayers->memberships, $datum);
							if($found) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '301': // Mitgliedsbeginn nächstes Jahr
				case '300': // Mitgliedsbeginn dieses Jahr
				case '299': // Mitgliedsbeginn letztes Jahr
				case '298': // Mitgliedsbeginn minus 2 Jahre
				case '297': // Mitgliedsbeginn minus 3 Jahre
				case '296': // Mitgliedsbeginn minus 4 Jahre
				case '295': // Mitgliedsbeginn minus 5 Jahre
				case '294': // Mitgliedsbeginn minus 6 Jahre
				case '293': // Mitgliedsbeginn minus 7 Jahre
				case '292': // Mitgliedsbeginn minus 8 Jahre
				case '291': // Mitgliedsbeginn minus 9 Jahre
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler")
					                                      ->execute();
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						$jahr = (date('Y') + $session['filter']['tl_fernschach_spielerFilter']['tfs_filter'] - 300);
						while($objPlayers->next())
						{
							// Beginn einer Mitgliedschaft suchen (memberships)
							$found = \Schachbulle\ContaoFernschachBundle\Classes\Helper::isMemberBegin($objPlayers->memberships, $jahr);
							if($found) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '406': // Keine Nenngeldzahlungen letzte 6 Monate
				case '412': // Keine Nenngeldzahlungen letzte 12 Monate
				case '424': // Keine Nenngeldzahlungen letzte 24 Monate
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler")
					                                      ->execute();
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						$monate = $session['filter']['tl_fernschach_spielerFilter']['tfs_filter'] - 400;
						while($objPlayers->next())
						{
							// Keine Nenngeldzahlungen in den letzten $monate suchen
							$found = \Schachbulle\ContaoFernschachBundle\Classes\Helper::KeineNenngeldzahlung($objPlayers->id, $monate);
							if($found) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '8': // Alle Nichtmitglieder
					$objPlayers = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE archived = ?")
					                                      ->execute('');
					$arrPlayers = array();
					if($objPlayers->numRows)
					{
						while($objPlayers->next())
						{
							// Mitgliedschaften prüfen (memberships)
							$aktiv = \Schachbulle\ContaoFernschachBundle\Classes\Helper::checkMembership($objPlayers);
							if(!$aktiv) $arrPlayers[] = $objPlayers->id;
						}
					}
					break;

				case '500': // Alle Titelträger FSGM = Großmeister (Fernschach)
				case '501': // Alle Titelträger SIM  = Internationaler Seniorenmeister (SIM)
				case '502': // Alle Titelträger FSIM = Internationaler Meister (Fernschach)
				case '503': // Alle Titelträger CCM  = Fernschachmeister (CCM)
				case '504': // Alle Titelträger CCE  = Fernschachexperte (CCE)
				case '505': // Alle Titelträger LGM  = Großmeisterin (Fernschach)
				case '506': // Alle Titelträger LIM  = Internationale Meisterin (Fernschach)
				case '507': // Alle Titelträger NFMG = Nationaler Fernschachmeister (Gold)
				case '508': // Alle Titelträger NFMS = Nationaler Fernschachmeister (Silber)
				case '509': // Alle Titelträger NFMB = Nationaler Fernschachmeister (Bronze)
				case '510': // Alle Titelträger NFM  = Nationaler Fernschachmeister
				case '511': // Alle Titelträger NFFM = Nationale Fernschachmeisterin
				case '512': // Alle Titelträger NSFM = Nationaler Senioren-Fernschachmeister
				case '513': // Alle Titelträger NMK  = Nationaler Fernschachmeisterkandidat
				case '514': // Alle Titelträger NJFM = Nationaler Junioren-Fernschachmeister
					$objTitel = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler_titel WHERE titel = ?")
					                                    ->execute($this->Titeltraeger[$session['filter']['tl_fernschach_spielerFilter']['tfs_filter']]);
					$arrPlayers = array();
					if($objTitel->numRows)
					{
						while($objTitel->next())
						{
							$arrPlayers[] = $objTitel->pid;
						}
					}
					break;

				case '600': // Alle Spieler mit E-Mails (unbearbeitet und versendet)
					$objMails = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler_mails")
					                                    ->execute();
					$arrPlayers = array();
					if($objMails->numRows)
					{
						while($objMails->next())
						{
							$arrPlayers[] = $objMails->pid;
						}
					}
					$arrPlayers = array_unique($arrPlayers);
					break;

				default:

			}
		}

		if(is_array($arrPlayers) && empty($arrPlayers))
		{
			$arrPlayers = array(0);
		}

		$log = print_r($arrPlayers, true);
		//Scope::logToFile($log, 'fernschachverwaltung.log');

		$GLOBALS['TL_DCA']['tl_fernschach_spieler']['list']['sorting']['root'] = $arrPlayers;

	}

	/**
	 * Zugeordnete Frontend-Mitglieder anzeigen
	 * @param DataContainer $dc
	 *
	 * @return string HTML-Code
	 */
	public function getMemberAssign(DataContainer $dc)
	{
		if($dc->activeRecord->id)
		{
			// Spieler-ID in tl_member.fernschach_memberId suchen
			$objMembers = MemberModel::findBy('fernschach_memberId', $dc->activeRecord->id);
			$status = '';
			$zaehler = 0;
			if($objMembers)
			{
				foreach($objMembers as $objMember)
				{
					$zaehler++;
					$status .= '['.$zaehler.'] <b>'.$objMember->username.'</b><br>';
				}
			}
			else
			{
				$status = $GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberAssign_Failed'][0];
			}

			return '
			<div class="tl_listing_container list_view" id="tl_listing">
				<table class="tl_listing">
					<tbody>
						<tr class="even click2edit toggle_select hover-row">
							<td class="tl_file_list" width="50%">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['memberAssign_Headline'][0].'</td>
							<td class="tl_file_list">'.$status.'</td>
						</tr>
					</tbody>
				</table>
			</div>';
		}


		// Ohne Datensatz gibt es nichts anzuzeigen; Contao erwartet eine Zeichenkette
		return '';
	}

	/**
	 * Gibt den Edit-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateEditButton($row, $href, $label, $title, $icon, $attributes)
	{
		return($this->User->isAdmin || $this->User->hasAccess('edit', 'fernschach_spieler')) ? '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ' : Image::getHtml(preg_replace('/\.svg$/i', '_.svg', $icon)).' ';
	}

	/**
	 * Gibt den Copy-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateCopyButton($row, $href, $label, $title, $icon, $attributes)
	{
		return($this->User->isAdmin || $this->User->hasAccess('copy', 'fernschach_spieler')) ? '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ' : Image::getHtml(preg_replace('/\.svg$/i', '_.svg', $icon)).' ';
	}

	/**
	 * Gibt den Delete-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateDeleteButton($row, $href, $label, $title, $icon, $attributes)
	{
		return($this->User->isAdmin || $this->User->hasAccess('delete', 'fernschach_spieler')) ? '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ' : Image::getHtml(preg_replace('/\.svg$/i', '_.svg', $icon)).' ';
	}

	/**
	 * Gibt den Toggle-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateToggleButton($row, $href, $label, $title, $icon, $attributes)
	{
		return($this->User->isAdmin || $this->User->hasAccess('toggle', 'fernschach_spieler')) ? '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ' : Image::getHtml(preg_replace('/\.svg$/i', '_.svg', $icon)).' ';
	}

	/**
	 * Gibt den Show-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateShowButton($row, $href, $label, $title, $icon, $attributes)
	{
		return($this->User->isAdmin || $this->User->hasAccess('show', 'fernschach_spieler')) ? '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'&amp;popup=1" title="'.StringUtil::specialchars($title).'"'.$attributes.' onclick="Backend.openModalIframe({\'title\':\''.str_replace('%s', $row['id'], $GLOBALS['TL_LANG']['tl_fernschach_spieler']['show'][1]).'\',\'url\':this.href});return false" >'.Image::getHtml($icon, $label).'</a> ' : Image::getHtml(preg_replace('/\.svg$/i', '_.svg', $icon)).' ';


	}

	/**
	 * Gibt den Konto-Button zurück
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function generateKontoButton($row, $href, $label, $title, $icon, $attributes)
	{
		if($this->User->isAdmin || $this->User->hasAccess('konto', 'fernschach_spieler'))
		{
			// Benutzer ist Admin oder berechtigter Benutzer, dann normales verlinktes Icon anzeigen
			// Vorher prüfen, ob überhaupt Buchungen vorliegen
			$tabelle = substr($href, 6); // Ermitteln anhand Tabellenname, welches Icon gerade geprüft wird
			$anzahlBuchungen = 0;

			if($row['id'])
			{
				$objBuchungen = Database::getInstance()->prepare("SELECT * FROM ".$tabelle." WHERE pid = ?")
				                                        ->execute($row['id']);
				$anzahlBuchungen = $objBuchungen->numRows;
				$title .= ' ('.$anzahlBuchungen.' Buchungen)';
			}

			if($anzahlBuchungen)
				$string = '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ';
			else
				$string = '<a href="'.$this->addToUrl($href.'&amp;id='.$row['id']).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml(preg_replace('/\.png$/i', '_.png', $icon), $label).'</a> ';
		}
		else
		{
			// Benutzer kein Admin oder berechtigter Benutzer, dann graues unverlinktes Icon anzeigen
			$string = Image::getHtml(preg_replace('/\.png$/i', '_.png', $icon)).' ';
		}
		return $string;
	}

	/**
	 * Vorschau und Link auf die Datei mit dem Sepa-Mandat Beiträge
	 *
	 * @param DataContainer $dc
	 *
	 * @return string
	 */
	public function getBeitragbox(DataContainer $dc)
	{

		$ausgabe = '';
		if($dc->activeRecord->sepaBeitragDatei)
		{
			$file = FilesModel::findByUuid($dc->activeRecord->sepaBeitragDatei);
			// Vorschau anzeigen
			if($file)
			{
				if($file->extension == 'pdf')
				{
					//$ausgabe .= self::PDFtoJPG($file->path);
				}
				elseif($file->extension == 'jpg' || $file->extension == 'png' || $file->extension == 'gif')
				{
					$ausgabe .= '<a href="'.$file->path.'" target="_blank">';
					$ausgabe .= '<img src="'.$file->path.'" style="max-width:800px;">';
					$ausgabe .= '</a><br>';
				}
				// Link anzeigen
				$ausgabe .= 'Download: <a href="'.$file->path.'" target="_blank">'.$file->name.'</a>';
			}
		}

		$string = '
<div class="widget long clr">
  <h3 style="margin-bottom:10px;"><label for="ctrl_sepaBeitragbox">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragbox'][0].'</label></h3>
  <p><b>'.$ausgabe.'</b></p>
  <p class="tl_help tl_tip" title="">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaBeitragbox'][1].'</p>
</div>';

		return $string;
	}

	/**
	 * Vorschau und Link auf die Datei mit dem Sepa-Mandat Nenngelder
	 *
	 * @param DataContainer $dc
	 *
	 * @return string
	 */
	public function getNenngeldbox(DataContainer $dc)
	{

		$ausgabe = '';
		if($dc->activeRecord->sepaNenngeldDatei)
		{
			$file = FilesModel::findByUuid($dc->activeRecord->sepaNenngeldDatei);
			// Vorschau anzeigen
			if($file)
			{
				if($file->extension == 'pdf')
				{
					//$ausgabe .= self::PDFtoJPG($file->path);
				}
				elseif($file->extension == 'jpg' || $file->extension == 'png' || $file->extension == 'gif')
				{
					$ausgabe .= '<a href="'.$file->path.'" target="_blank">';
					$ausgabe .= '<img src="'.$file->path.'" style="max-width:800px;">';
					$ausgabe .= '</a><br>';
				}
				// Link anzeigen
				$ausgabe .= 'Download: <a href="'.$file->path.'" target="_blank">'.$file->name.'</a>';
			}
		}

		$string = '
<div class="widget long clr">
  <h3 style="margin-bottom:10px;"><label for="ctrl_sepaNenngeldbox">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldbox'][0].'</label></h3>
  <p><b>'.$ausgabe.'</b></p>
  <p class="tl_help tl_tip" title="">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['sepaNenngeldbox'][1].'</p>
</div>';

		return $string;
	}

	function PDFtoJPG($file)
	{
		$content = '';

		if (!extension_loaded('imagick'))
		{
			$content = $GLOBALS['TL_LANG']['tl_fernschach_spieler']['imagickNotInstalled'];
			return $content;
		}

		$pdf = new \Imagick($file);
		$anzahlDerSeiten = $pdf->getNumberImages();

		for ($i = 0; $i < $anzahlDerSeiten; $i++) {

			$image = new \Imagick();

			$image->setResolution(400,400);
			$image->readImage($file."[".$i."]" );

			$image->setBackgroundColor('white');
			$image->setImageAlphaChannel(imagick::ALPHACHANNEL_DEACTIVATE );
			$image->setImageFormat('jpg');
			$image->scaleImage(1200, 1200, true);


			$thumbnail = base64_encode($image->getImage());
			$content .= 'Seite '.($i+1).'<br>';
			$content .= '<a href="'.$file.'" target="_blank">';
			$content .= '<img src="data:image/jpg;base64,'.$thumbnail.'">';
			$content .= '</a><br>';

			$image->clear();
			$image->destroy();

		}
		return $content;
	}

	public function getTournaments(DataContainer $dc)
	{

		// Die Datensammlung stand hier früher noch einmal Zeile für Zeile — mit dem
		// Ergebnis, dass sich in der Fassung des Helpers ein Vertipper einnisten
		// konnte, den hier niemand sah: Dort las die Bewerbungsschleife die
		// Turniernummer der Anmeldung. Im Frontend stand deshalb bei jeder
		// Bewerbung das falsche Turnier. Beide Ansichten holen die Liste jetzt aus
		// derselben Quelle.
		$records = \Schachbulle\ContaoFernschachBundle\Classes\Helper::getAnmeldungenBewerbungen($dc->activeRecord->id);

		$ausgabe = '<div class="long widget" style="margin-top:10px;">'; // Wichtig damit das Auf- und Zuklappen funktioniert
		$ausgabe .= '<h3><label>'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['turnierAnmeldungenBewerbungen'][0].'</label></h3>';
		$ausgabe .= '<table class="tl_listing showColumns" style="margin-top:5px;">';
		$ausgabe .= '<tbody><tr>';
		$ausgabe .= '<th class="tl_folder_tlist">Typ</th>';
		$ausgabe .= '<th class="tl_folder_tlist">Turnier</th>';
		$ausgabe .= '<th class="tl_folder_tlist">Datum</th>';
		//$ausgabe .= '<th class="tl_folder_tlist">Status</th>';
		$ausgabe .= '<th class="tl_folder_tlist tl_right_nowrap">&nbsp;</th>';
		$ausgabe .= '</tr>';
		$oddeven = 'odd';


		$row = 0;
		foreach($records as $item)
		{
			$row++;
			if($row == 31) break;
			// Farbmarkierung festlegen
			if($item['status'] == 0) $style = '';
			elseif($item['status'] == 1) $style = ' style="color:green"';
			else $style = ' style="color:red"';
			$oddeven = $oddeven == 'odd' ? 'even' : 'odd';
			$ausgabe .= '<tr class="'.$oddeven.'" onmouseover="Theme.hoverRow(this,1)" onmouseout="Theme.hoverRow(this,0)">';
			$ausgabe .= '<td class="tl_file_list"'.$style.'>'.$item['typ'].'</td>';
			$ausgabe .= '<td class="tl_file_list"'.$style.'>'.$item['turnier'].'</td>';
			$ausgabe .= '<td class="tl_file_list"'.$style.'>'.date('d.m.Y', $item['datum']).'</td>';
			//$ausgabe .= '<td class="tl_file_list"'.$style.'>'.$item['status'].'</td>';
			$ausgabe .= '<td class="tl_file_list tl_right_nowrap">'.$item['link'].'</td>';
			$ausgabe .= '</tr>';
		}
		$ausgabe .= '</tbody></table>';
		$ausgabe .= '<p style="margin: 18px 0 10px 5px;">'.count($records).' Datensätze gefunden</p>';
		$ausgabe .= '<p class="tl_help tl_tip" title="">'.$GLOBALS['TL_LANG']['tl_fernschach_spieler']['turnierAnmeldungenBewerbungen'][1].'</p>';
		$ausgabe .= '</div>';
		return $ausgabe;

	}

	/**
	 * Funktion toogleEmail (noch ohne Funktion, d.h. gibt nur den Standard-Button zurück)
	 * ===================================================================
	 * Gibt den E-Mail-Button zurück, aufgrund der vorhandenen E-Mails des Spielers
	 *
	 * @param mixed $row
	 * @param mixed $href
	 * @param mixed $label
	 * @param mixed $title
	 * @param mixed $icon
	 * @param mixed $attributes
	 *
	 * @return string
	 */
	public function toggleEmail($row, $href, $label, $title, $icon, $attributes)
	{
		$this->import(BackendUser::class, 'User');

		$href .= '&amp;id='.$row['id'];

		$mail = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler_mails WHERE pid = ?")
		                                ->execute($row['id']);

		$icon = 'bundles/contaofernschach/images/email_grau.png';
		$title .= ' | '.$mail->numRows.' gefunden';

		if($mail->numRows)
		{
			$icon = 'bundles/contaofernschach/images/email.png';
		}

		return '<a href="'.$this->addToUrl($href).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ';
	}

}
