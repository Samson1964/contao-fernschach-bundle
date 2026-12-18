<?php

/**
 * Legenden
 */
$GLOBALS['TL_LANG']['tl_settings']['fernschach_legend']       = 'Fernschach-Verwaltung';

/**
 * Felder
 */
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetActive'] = array('Globalen Reset-Buchungsdatensatz aktivieren','Aktiviert einen Reset-Buchungsdatensatz bei jedem Spieler. Ist diese Option nicht aktiviert, werden evtl. vorhandene Reset-Buchungsdatensätze beim Aufruf der Buchungen eines Spielers gelöscht.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetRecords'] = array('Reset-Buchungsdatensätze','Sie können beliebig viele Reset-Buchungsdatensätze anlegen. Sie gelten in den ausgewählten Konten immer für alle Spieler.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetNumber'] = array('Nummer','Nummer des Reset-Buchungsdatensatzes.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetDate'] = array('Buchungsdatum','Datum und Uhrzeit des Reset-Buchungsdatensatzes.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetSaldo'] = array('Saldo','Betrag für den Reset-Buchungsdatensatz.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetKonten'] = array('Konten','Konten auswählen, für die der Reset-Buchungsdatensatz gelten soll. Mehrere Konten auswählen: STRG-Taste gedrückt halten beim Anklicken.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitrittsformular'] = array('Beitrittsformular','Beitrittsformular auswählen, damit von dort gesendete Daten automatisch in der Spieler-Verwaltung eingetragen werden können.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_memberDefault'] = array('Standard-Mitgliedergruppe','Mitgliedergruppe, die normalen Mitgliederkonten zugeordnet werden soll (kein Mitglied im BdF). Leerlassen, wenn das nicht gewünscht ist.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_memberFernschach'] = array('BdF-Mitgliedergruppe','Mitgliedergruppe, die Mitgliederkonten von BdF-Mitgliedern zugeordnet werden soll. Leerlassen, wenn das nicht gewünscht ist.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_newsletter'] = array('Serienmail-Verteiler', 'Newsletter-Archiv auswählen, dessen Empfänger für Serienmails verwendet werden sollen.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_emailVon'] = array('E-Mail-Absender','Globaler E-Mail-Absendername, z.B. Deutscher Fernschachbund');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_emailAdresse'] = array('E-Mail-Adresse','Globale E-Mail-Absenderadresse, z.B. info@bdf-fernschachbund.de');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_turnierdirektorName'] = array('Name Turnierdirektor','Name des Turnierdirektors');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_turnierdirektorEmail'] = array('E-Mail-Adresse Turnierdirektor','E-Mail-Adresse des Turnierdirektors');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_schatzmeisterName'] = array('Name Schatzmeister','Name des Schatzmeisters. Er wird angeschrieben, wenn in der Verwaltung ein Todesfall erfasst wird.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_schatzmeisterEmail'] = array('E-Mail-Adresse Schatzmeister','E-Mail-Adresse des Schatzmeisters. Fehlt sie, unterbleibt die Nachricht über einen Todesfall und es entsteht stattdessen ein Eintrag im Systemprotokoll.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_hinweis_kontoauszug'] = array('Hinweis Kontoauszug','Hinweistext statt der Kontoauszug-Ausgabe, wenn Benutzer kein BdF-Mitglied ist.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_morgenmail'] = array('Morgen-E-Mail verschicken', 'Jeden Morgen ab 8 Uhr eine E-Mail mit den offenen Anträgen auf Mitgliedschaft verschicken, aber nur, wenn etwas offen ist. Pünktlich um 8 Uhr nur mit einem Zeitplan für contao:cron auf dem Server.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_absenderblock'] = array('Absenderblock der Serienschreiben', 'Steht unter jedem Serienschreiben (Platzhalter ##absenderblock##): Name, Funktion, Anschrift, Telefon, E-Mail, Webseite, Vereinsregister — je Angabe eine Zeile.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_morgenmailEmpfaenger'] = array('Empfänger der Morgen-E-Mail', 'Präsident und Turnierdirektor, mehrere Adressen durch Komma getrennt. Jeder bekommt eine eigene E-Mail.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_check_turnieranmeldung'] = array('Prüfungen bei Turnieranmeldungen','Welche Voraussetzungen eine Anmeldung oder Bewerbung erfüllen muss. Ohne Auswahl gelten alle Prüfungen. Option 2 wirkt nur zusammen mit Option 1.');

$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_legend'] = 'Fernschach-Verwaltung: SEPA-Lastschrift';
$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_name'] = array('Kontoinhaber Vereinskonto', 'Name des Vereins, wie er auf den Kontoauszügen der Mitglieder als Zahlungsempfänger erscheint, höchstens 70 Zeichen.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_glaeubigerId'] = array('Gläubiger-ID', 'Gläubiger-Identifikationsnummer des Vereins von der Bundesbank, etwa DE98ZZZ09999999999.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_iban'] = array('IBAN Vereinskonto', 'IBAN des Kontos, auf das die Beiträge eingezogen werden. Sie muss genau dem Konto entsprechen, in das die Datei in StarMoney eingelesen wird.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_sepa_bic'] = array('BIC Vereinskonto', 'Kann leer bleiben: Im SEPA-Raum genügt die IBAN.');

$GLOBALS['TL_LANG']['tl_settings']['fernschach_resetKontenOptions'] = array
(
	'h' => 'Hauptkonto',
	'b' => 'Beitragskonto',
	'n' => 'Nenngeldkonto'
);

$GLOBALS['TL_LANG']['tl_settings']['fernschach_check_turnieranmeldung_options'] = array
(
	'1' => 'SEPA-Mandat Beitrag muß vorhanden sein oder Saldo Beitragskonto >= 0 €',
	'2' => 'Saldo Beitragskonto >= 0 € ohne Berücksichtigung Januar (bei fehlendem SEPA-Mandat Beitrag)',
	'3' => 'SEPA-Mandat Nenngeld muß vorhanden sein oder Nenngeld durch das Nenngeldkonto gedeckt (Einzel- und Mannschaftsturniere)',
);

// Etappe 3: Anträge auf Mitgliedschaft
$GLOBALS['TL_LANG']['tl_settings']['fernschach_antrag_legend'] = 'Fernschach-Verwaltung: Anträge auf Mitgliedschaft';
$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitragErwachsene'] = array('Jahresbeitrag Erwachsene', 'In Euro wie im Brief, etwa „25,00“. Grundlage der ersten Beitragsrechnung neuer Mitglieder; bei Beitritt nach dem 30. Juni gilt die Hälfte. Leer = 25,00.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_beitragErmaessigt'] = array('Jahresbeitrag Jugendliche und Auszubildende', 'In Euro, etwa „12,50“. Leer = 12,50.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_mitgliedsnummer'] = array('Zuletzt vergebene Mitgliedsnummer', 'Wird bei jeder Zustimmung fortgeschrieben. Die nächste Nummer ist die größere von dieser und der höchsten im Bestand, plus eins; so kommt keine Nummer zweimal heraus, auch wenn ein Datensatz gelöscht wird. Gezählt werden nur reine Ziffern von 1 bis 89999.');
$GLOBALS['TL_LANG']['tl_settings']['fernschach_zugangSeite'] = array('Seite zum Festlegen des Passworts', 'Seite mit dem Modul „Passwort vergessen“. Neue Mitglieder bekommen nach der Aufnahme einen Link dorthin, der 24 Stunden gilt.');
