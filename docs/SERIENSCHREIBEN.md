# Serienschreiben zum Mitgliedsbeitrag

Mit den Serienschreiben verschickt der Verband die jährlichen Beitragsschreiben
per E-Mail:

* **Text 1** an alle Mitglieder mit **SEPA-Mandat Beitrag** — Ankündigung der
  Lastschrift mit Betrag, Mandatsreferenz, Gläubiger-ID und Einzugsdatum.
* **Text 2** an alle Mitglieder **ohne** SEPA-Mandat — Zahlungsaufforderung,
  auf Wunsch mit dem Lastschriftmandat als PDF im Anhang.

Dazu zwei Schreiben, die Contao bei der Aufnahme eines neuen Mitglieds selbst
verschickt (seit Version 2.22.0):

* **Text 7** — die erste Beitragsrechnung mit Rechnungsnummer, Rechnungs- und
  Beitrittsdatum.
* **Wegbeschreibung ICCF** — an neue Mitglieder ohne ICCF-ID.

Die Texte selbst stehen nicht im Bundle, sondern als **Vorlagen** in der
Datenbank. Wer sie pflegt, braucht keine neue Version der Erweiterung.

Seit Version 2.20.0.

## Inhalt

* [Grundlage: die Beitragsrechnung](#grundlage-die-beitragsrechnung)
* [Ablauf im Januar](#ablauf-im-januar)
* [Einrichtung](#einrichtung)
* [Vorlagen](#vorlagen)
* [Platzhalter](#platzhalter)
* [Wer ein Schreiben bekommt](#wer-ein-schreiben-bekommt)
* [Test-E-Mail und Freigabe](#test-e-mail-und-freigabe)
* [Versand](#versand)
* [Bericht und Postliste](#bericht-und-postliste)
* [Automatische Schreiben bei der Aufnahme](#automatische-schreiben-bei-der-aufnahme)
* [Rechte](#rechte)

## Grundlage: die Beitragsrechnung

Wer ein Schreiben bekommt und mit welchem Betrag, ergibt sich allein aus dem
**Beitragskonto**: Gesucht werden Soll-Buchungen, deren Verwendungszweck
`Beitragsrechnung 2027` lautet (das Jahr ist das Beitragsjahr der Vorlage;
Groß- und Kleinschreibung zählt nicht, ein Zusatz dahinter ist erlaubt).

Es gilt die Regel **je Mitglied und Beitragsjahr genau eine Rechnung**:

* Der Import über *Buchungen importieren* **überspringt** eine Beitragsrechnung
  für ein Mitglied, das für dieses Jahr schon eine hat — auch wenn die zweite
  aus derselben Datei kommt. Die Übersprungenen stehen nach dem Import mit
  Name und Mitgliedsnummer in der Meldung. Die Sollstellung versehentlich
  zweimal einzulesen, schadet also nicht.
* Landet eine Beitragsrechnung im **Hauptkonto** (Spalte `konto` leer), meldet
  der Import das als Fehler: Die Serienschreiben finden sie dort nicht. Abhilfe:
  in der Datei `konto` auf `b` setzen oder die Buchungen verschieben.
* Hat ein Mitglied trotzdem mehrere Beitragsrechnungen eines Jahres (etwa von
  Hand angelegt), werden sie zusammengezählt; die Versandseite weist darauf hin.

Wer keine Beitragsrechnung hat — Ehrenmitglieder, Gönner, der Ehrenpräsident,
gestundete oder erlassene Beiträge —, bekommt kein Schreiben.

Beispiel einer Sollstellung (erfundene Nummern):

```text
memberid;konto;betrag;datum;verwendungszweck
90001;b;-25,00;01.01.2027;Beitragsrechnung 2027
90002;b;-12,50;01.01.2027;Beitragsrechnung 2027
```

Ein negativer Betrag ohne Spalte `typ` wird als Soll gebucht.

## Ablauf im Januar

1. **Sollstellung einlesen**: *Spieler → Buchungen importieren* mit der
   CSV-Datei (siehe oben). Die Meldung nennt eingelesene und übersprungene
   Rechnungen.
2. **Vorlagen prüfen**: *Spieler → Serienschreiben*, Beitragsjahr und
   Einzugsdatum eintragen.
3. **Test-E-Mail** je Vorlage an den Präsidenten: das Schreiben am ersten
   Empfänger, darüber Anzahl und Summe.
4. **Versand** nach seiner Freigabe — erst Text 1, dann Text 2.
5. Der **Bericht** mit Versanddatum, gescheiterten E-Mails und der Postliste
   geht automatisch an dieselbe Adresse wie die Test-E-Mail.
6. Rückläufer (unzustellbare E-Mails) kommen im Postfach des Absenders an und
   werden dort gesammelt; das System erfährt von ihnen nichts.
7. Danach die **SEPA-Lastschrift** wie gewohnt erzeugen, siehe
   [SEPA_LASTSCHRIFT.md](SEPA_LASTSCHRIFT.md). Anzahl und Summe zeigt ihre
   Vorschau.

## Einrichtung

Unter *System → Einstellungen*, Legende **Fernschach-Verwaltung**:

| Einstellung | Wozu |
| --- | --- |
| E-Mail-Absender / E-Mail-Adresse | Absender jedes Schreibens |
| Absenderblock der Serienschreiben | Text für `##absenderblock##`: Name, Funktion, Anschrift, Telefon, E-Mail, Webseite, Vereinsregister — je Angabe eine Zeile |
| Gläubiger-ID (Legende *SEPA-Lastschrift*) | Text für `##glaeubiger_id##` |

Das Lastschriftmandat für Text 2 wird als PDF in die Dateiverwaltung geladen
und in der Vorlage als Anhang gewählt.

Die Kontaktdaten im Absenderblock stehen nur in der Datenbank der Website,
nicht im Code der Erweiterung.

## Vorlagen

*Spieler → Serienschreiben* listet die Vorlagen, neueste Beitragsjahre zuerst.
Jede Zeile zeigt Empfänger, Beitragsjahr, ob getestet wurde und wie viele
Schreiben schon verschickt sind.

| Feld | Bedeutung |
| --- | --- |
| Bezeichnung | Nur für die Liste, etwa „Text 1: Beitrag 2027 wird eingezogen“ |
| Empfänger | *Beitrag mit SEPA-Mandat (Text 1)*, *Beitrag ohne SEPA-Mandat (Text 2)*, *Erste Beitragsrechnung (Text 7)* oder *Wegbeschreibung ICCF* — die beiden letzten siehe [unten](#automatische-schreiben-bei-der-aufnahme) |
| Beitragsjahr | Jahr der Beitragsrechnung; im Dezember wird das Folgejahr vorgeschlagen |
| Einzugsdatum | Für `##einzugsdatum##`, und Stichtag für die Prüfung des Beitragskontos bei Text 1 |
| Betreff | Mit Platzhaltern |
| Text | Mit Platzhaltern und Formatierung; die Textfassung der E-Mail entsteht daraus |
| Anhang | Eine PDF-Datei, die jedem Schreiben beiliegt |
| Antworten an | Adresse für Antworten, etwa die des Präsidenten; leer = an den Absender |

Wird eine Vorlage gespeichert, verfällt die Freigabe: Vor dem Versand ist eine
neue Test-E-Mail nötig. Für das nächste Jahr kopiert man die Vorlage und ändert
das Beitragsjahr.

## Platzhalter

In Betreff und Text, in der Form `##name##`:

| Platzhalter | Inhalt |
| --- | --- |
| `##anrede##` | Vollständige Anrede ohne Komma: „Sehr geehrter Herr Dr. Muster“, „Sehr geehrte Frau Muster“; ohne Anrede und Geschlecht „Guten Tag Vorname Nachname“ |
| `##vorname##`, `##nachname##` | Name |
| `##mitgliedsnummer##` | Mitgliedsnummer |
| `##mandatsreferenz##` | Mandatsreferenz, genau wie in der Lastschriftdatei (`BDF-` und Mitgliedsnummer) |
| `##beitrag##` | Betrag der Beitragsrechnung, etwa „25,00“ |
| `##beitragsjahr##` | Beitragsjahr der Vorlage |
| `##einzugsdatum##` | Einzugsdatum der Vorlage, etwa „31. Januar 2027“ |
| `##glaeubiger_id##` | Gläubiger-ID aus den Einstellungen |
| `##absenderblock##` | Absenderblock aus den Einstellungen, mit Zeilenumbrüchen |
| `##rechnungsnummer##` | Rechnungsnummer aus Beitragsjahr und Mitgliedsnummer, etwa „B-2027-12345“ |
| `##rechnungsdatum##` | Bei Text 7 der Tag der Aufnahme, sonst der Tag des Versands, etwa „18. Dezember 2026“ |
| `##beitrittsdatum##` | Beginn der Mitgliedschaft, etwa „1. Juli 2027“ |

Werte aus den Spielerdaten werden vor dem Einsetzen maskiert: Ein `&` oder `<`
im Namen zerstört das HTML nicht, und aus geschweiften Klammern wird kein
Insert-Tag.

Bevor sich versenden lässt, prüft die Versandseite, ob alles da ist, was der
Text verlangt: ein Einzugsdatum für `##einzugsdatum##`, ein Absenderblock und
eine Gläubiger-ID in den Einstellungen, die Datei des Anhangs.

## Wer ein Schreiben bekommt

In Frage kommen alle Spieler mit einer Beitragsrechnung des Jahres, bei Text 1
nur die mit SEPA-Mandat Beitrag, bei Text 2 nur die ohne. Jeder landet in genau
einem Zustand:

| Zustand | Bedeutung |
| --- | --- |
| noch offen | Bekommt das Schreiben beim nächsten Versand |
| verschickt | Hat es schon bekommen; bekommt es kein zweites Mal |
| gescheitert | Der Versand an seine Adresse schlug fehl; der Grund steht in seinen E-Mails |
| ohne E-Mail-Adresse | Weder E-Mail 1 noch E-Mail 2 ist eine gültige Adresse — kommt auf die Postliste |
| übersprungen | Bekommt nichts, mit Grund: verstorben, archiviert, beitragsfrei (Gönner, Ehrenmitglied, Ehrenpräsident) und trotzdem eine Rechnung, keine Mitgliedschaft im Beitragsjahr, oder die erste Beitragsrechnung (Text 7) für dieses Jahr schon bekommen — es wäre dieselbe Rechnung ein zweites Mal |

Bei **Text 1** nennt die Versandseite außerdem, was die Lastschrift verhindern
oder verändern würde: keine gültige Mitgliedsnummer (also keine
Mandatsreferenz), keine oder eine ungültige IBAN, kein Datum der
Mandatsunterschrift, Unterschrift erst nach dem Einzugsdatum, und ein
Beitragskonto, das zum Einzugsdatum nicht genau auf dem Rechnungsbetrag steht
(alte Schulden oder Guthaben — die Lastschrift nach Saldo zöge dann einen
anderen Betrag ein als angekündigt). Diese Mitglieder bekommen das Schreiben
trotzdem; die Hinweise sind zum Nacharbeiten vor dem Einzug gedacht.

## Test-E-Mail und Freigabe

*Versenden* (Briefumschlag in der Vorlagenliste) öffnet die Versandseite mit
Stand, Hinweisen und einer Vorschau am ersten Empfänger.

**Test-E-Mail schicken** schickt das Schreiben an die eingetragene Adresse
(vorbelegt mit der eigenen), mit „TEST:“ im Betreff und einem Kasten darüber:
Anzahl und Summe insgesamt, verschickt, offen, gescheitert, ohne E-Mail,
übersprungen.

Erst danach lässt sich versenden. Die Freigabe gilt für genau den getesteten
Stand — **Anzahl und Summe aller Schreiben**. Kommt eine Beitragsrechnung dazu
oder ändert sich ein Betrag, ist eine neue Test-E-Mail nötig; ebenso, wenn die
Vorlage gespeichert wurde. Der Versand selbst ändert den Stand nicht.

## Versand

**An n Empfänger versenden** verschickt jedes Schreiben **einzeln**, an genau
eine Adresse, ohne sichtbare andere Empfänger. Gesendet wird in Paketen
(höchstens 20 E-Mails oder 15 Sekunden je Aufruf); die Seite lädt sich danach
selbst neu und macht weiter, bis niemand mehr offen ist. Bricht der Versand ab
(Fenster geschlossen, Zeitüberschreitung), setzt ein erneutes *Versenden* an der
Stelle fort: Wer schon bedient ist, bekommt nichts doppelt.

Jedes Schreiben steht danach in den **E-Mails** des Spielers, mit Datum und
vollständigem Text, ein gescheitertes mit dem Fehlergrund. Von dort lässt es
sich einzeln noch einmal schicken.

**Fehlgeschlagene erneut senden** macht die gescheiterten Schreiben wieder
offen; der nächste Versand nimmt sie mit. Vorher die Adresse prüfen.

## Bericht und Postliste

Ist niemand mehr offen, geht ein **Bericht** an die Adresse der Test-E-Mail:
Datum und Uhrzeit des Abschlusses, Anzahl und Summe je Zustand, die
gescheiterten Schreiben mit Adresse und die **Postliste** der Mitglieder ohne
E-Mail-Adresse (Name, Anschrift, Mitgliedsnummer, Beitrag, Mandat ja/nein).
Der Versand steht außerdem im Systemprotokoll.

**Postliste als Excel** lädt dieselbe Liste als Tabelle herunter
(Nachname, Vorname, Straße, Adresszusatz, PLZ, Ort, Mitgliedsnummer, Beitrag,
SEPA-Mandat) — für den Briefversand.

## Automatische Schreiben bei der Aufnahme

Zwei Empfängerregeln haben keine Empfängerliste und keinen Serienversand:
Contao verschickt sie je an ein Mitglied, sobald es über *Mandat liegt vor –
aufnehmen* aufgenommen wird (siehe
[BEITRITTSERKLAERUNG.md](BEITRITTSERKLAERUNG.md#aufnahme)).

| Regel | Welche Vorlage | Wann |
| --- | --- | --- |
| Erste Beitragsrechnung (Text 7) | die neueste mit dem **Beitragsjahr des Beitritts** | bei jeder Aufnahme |
| Wegbeschreibung ICCF | die neueste, Beitragsjahr egal | bei der Aufnahme, wenn keine ICCF-ID eingetragen ist |

Für Text 7 also je Jahr eine Vorlage anlegen — wer im Dezember für den Januar
aufgenommen wird, bekommt die des neuen Jahres. Text 7 kennt dieselben
Platzhalter wie Text 1 und 2; `##beitrag##` ist der Betrag der ersten
Beitragsrechnung, also im zweiten Halbjahr der halbe.

Auch hier gilt: **Erst nach der Test-E-Mail** verschickt Contao das Schreiben,
und jede Änderung der Vorlage verlangt eine neue. Die Versandseite zeigt statt
der Empfängerliste nur Freigabe und Test; Vorschau und Test-E-Mail zeigen das
Schreiben an einem erfundenen Mitglied (Beitritt zum 1. Juli, halber Beitrag).
Fehlt die Freigabe bei einer Aufnahme, sagt die Meldung das; nachgeholt wird
am Mitglied über *Erste Beitragsrechnung (Text 7) senden* bzw.
*Wegbeschreibung ICCF senden*.

Was verschickt wurde, steht wie bei Text 1 und 2 in den E-Mails des Mitglieds
und zusätzlich im Protokoll seines Antrags. Wer Text 7 für ein Jahr bekommen
hat, wird von Text 1 und 2 desselben Jahres übersprungen.

## Rechte

Administratoren dürfen alles. Andere Benutzer brauchen unter *Spieler-Rechte*
das Recht **Global: Serienschreiben versenden**; ohne es fehlt die Schaltfläche
*Serienschreiben*, und die Vorlagen und die Versandseite sind gesperrt.
