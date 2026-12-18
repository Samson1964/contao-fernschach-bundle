<?php

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

/**
 * Vorlagen der Serienschreiben (tl_fernschach_schreiben)
 */
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['name_legend'] = 'Vorlage und Empfänger';
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['text_legend'] = 'Schreiben';

$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['name'] = array('Bezeichnung', 'Nur für die Liste, etwa „Text 1: Beitrag 2027 wird eingezogen“.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['regel'] = array('Empfänger', 'Wer das Schreiben bekommt. Grundlage ist immer die Beitragsrechnung des Beitragsjahres im Beitragskonto: Wer keine hat (Ehrenmitglieder, Gönner, Stundung, Erlass), bekommt nichts.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['beitragsjahr'] = array('Beitragsjahr', 'Das Jahr der Beitragsrechnung, etwa 2027. Gesucht werden Soll-Buchungen im Beitragskonto mit dem Verwendungszweck „Beitragsrechnung 2027“.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['einzugsdatum'] = array('Einzugsdatum', 'Für ##einzugsdatum## (Text 1), etwa der 31. Januar. Fällt der Tag auf ein Wochenende, bucht die Bank am nächsten Bankarbeitstag.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['betreff'] = array('Betreff', 'Platzhalter wie im Text erlaubt, etwa „Ihr Mitgliedsbeitrag ##beitragsjahr## – Mitgliedsnummer ##mitgliedsnummer##“.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['text'] = array('Text', 'Platzhalter: ##anrede## (etwa „Sehr geehrter Herr Muster“, ohne Komma), ##vorname##, ##nachname##, ##mitgliedsnummer##, ##mandatsreferenz## (wie in der Lastschriftdatei), ##beitrag## (Betrag der Beitragsrechnung, etwa „25,00“), ##beitragsjahr##, ##einzugsdatum## (etwa „31. Januar 2027“), ##glaeubiger_id## und ##absenderblock## (beide aus den Einstellungen).');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['anhang'] = array('Anhang', 'Eine PDF-Datei aus der Dateiverwaltung, die jedem Schreiben beiliegt — bei Text 2 das SEPA-Lastschriftmandat.');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['antwortAn'] = array('Antworten an', 'Adresse, an die Antworten der Mitglieder gehen, etwa die des Präsidenten. Leer: an den Absender aus den Einstellungen.');

$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['new'] = array('Neue Vorlage', 'Eine neue Vorlage für ein Serienschreiben anlegen');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['edit'] = array('Vorlage bearbeiten', 'Vorlage ID %s bearbeiten');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['copy'] = array('Vorlage kopieren', 'Vorlage ID %s kopieren, etwa für das nächste Jahr');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['delete'] = array('Vorlage löschen', 'Vorlage ID %s löschen');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['show'] = array('Details', 'Details der Vorlage ID %s anzeigen');
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['versand'] = array('Versenden', 'Empfänger, Test-E-Mail und Versand der Vorlage ID %s');

// Überschrift der Versandseite (key=schreiben); %s ist die ID der Vorlage
$GLOBALS['TL_LANG']['tl_fernschach_schreiben']['schreiben'] = array('Versand', 'Versand der Vorlage ID %s');
