# Antrag auf Mitgliedschaft im BdF

Wer dem Deutschen Fernschachbund beitreten will, stellt im Frontend einen
**Antrag auf Mitgliedschaft** (bis Version 2.21 „Beitrittserklärung“). Über die
Aufnahme entscheidet der Vorstand; das Bundle führt durch den ganzen Weg bis
zum spielberechtigten Mitglied.

## Der Weg in Kürze

| Schritt | Wer | Was dabei entsteht | Status |
| --- | --- | --- | --- |
| 1. Antrag absenden | Antragsteller im Frontend | Spielerdatensatz, **unveröffentlicht und ohne Mitgliedsnummer**; Nachricht an den Schatzmeister, Bestätigung an den Antragsteller | *Antrag eingegangen* |
| 2. Zustimmen | zwei Vorstandsmitglieder, je ein Klick | Mit der zweiten Zustimmung die **Mitgliedsnummer** (bei Rückkehrern die alte) | *Vorstand hat zugestimmt (Mandat fehlt)* |
| 3. SEPA-Mandat schicken | Präsident | — (die Vorlage verschickt er vorerst selbst) | unverändert |
| 4. Aufnehmen | wer das Recht hat, ein Klick | Mitgliedschaft ab Beitrittsdatum, **erste Beitragsrechnung**, Mandat eingeschaltet, veröffentlicht; automatisch Text 7, Wegbeschreibung ICCF, Zugang zum internen Bereich, Nachricht an den Turnierdirektor | *Aufgenommen* |
| 5. Erste Anmeldung | neues Mitglied | Nachricht an den Turnierdirektor: „kann jetzt Turniere spielen“ | unverändert |

Kein Schritt lässt sich doppelt auslösen: Wer zweimal klickt, bekommt eine
Meldung, aber keine zweite Nummer, Rechnung oder Zugangsmail.

## Inhalt

* [Einrichtung](#einrichtung)
* [Das Formular](#das-formular)
* [Was geprüft wird](#was-geprüft-wird)
* [Was nach dem Absenden geschieht](#was-nach-dem-absenden-geschieht)
* [Zustimmung des Vorstands](#zustimmung-des-vorstands)
* [Mitgliedsnummer](#mitgliedsnummer)
* [Rückkehrer](#rückkehrer)
* [Aufnahme](#aufnahme)
* [Zugang zum internen Bereich](#zugang-zum-internen-bereich)
* [Status, Protokoll und Morgen-E-Mail](#status-protokoll-und-morgen-e-mail)
* [Rechte](#rechte)
* [Der alte Weg](#der-alte-weg)

## Einrichtung

Frontend-Modul **Beitrittserklärung** anlegen und auf einer Seite einbinden —
der Name des Moduls ist geblieben, es zeigt den Antrag auf Mitgliedschaft. Das
Modul bringt Felder, Prüfung, Aussehen und Versand selbst mit; ein
Contao-Formular wird dafür nicht gebraucht.

Das Aussehen kommt aus `fernschach_formular.css` und setzt sich gegen das Theme
durch. Nötig ist das, weil verbreitete Themes — auf bdf-fernschachbund.de etwa
Materialize — Ankreuz- und Auswahlfelder ausblenden und durch eigene Zeichnungen
ersetzen, die eine bestimmte Markup-Folge voraussetzen. Ist das Betriebssystem
des Besuchers dunkel eingestellt, erscheint das Formular als dunkler Kasten mit
heller Schrift, sonst hell.

In *System → Einstellungen*, Legende **Fernschach-Verwaltung**:

| Einstellung | Wozu |
| --- | --- |
| Name / E-Mail-Adresse Schatzmeister | Empfänger der Nachricht über jeden neuen Antrag. Fehlt die Adresse, unterbleibt die Nachricht und es entsteht ein Eintrag im Systemprotokoll; der Antrag selbst wird trotzdem gespeichert |
| Name / E-Mail-Adresse Turnierdirektor | Empfänger der Nachrichten über neue Mitglieder und ihre erste Anmeldung |
| E-Mail-Absender / E-Mail-Adresse | Absender aller Nachrichten |
| Absenderblock der Serienschreiben | Gruß unter der Zugangsmail |

Und in der Legende **Fernschach-Verwaltung: Anträge auf Mitgliedschaft**:

| Einstellung | Wozu |
| --- | --- |
| Jahresbeitrag Erwachsene | Wie im Brief, etwa „25,00“. Steht im Formular und ist Grundlage der ersten Beitragsrechnung. Leer = 25,00 |
| Jahresbeitrag Jugendliche und Auszubildende | Etwa „12,50“. Leer = 12,50 |
| Zuletzt vergebene Mitgliedsnummer | Schreibt das Bundle bei jeder Vergabe fort, siehe [Mitgliedsnummer](#mitgliedsnummer). Von Hand nur ändern, wer weiß, warum |
| Seite zum Festlegen des Passworts | Seite mit dem Contao-Modul **Passwort vergessen** — dorthin führt der Link in der Zugangsmail. Ohne diese Seite geht keine Zugangsmail hinaus |

Außerdem unter *Spieler → Serienschreiben* zwei Vorlagen, siehe
[SERIENSCHREIBEN.md](SERIENSCHREIBEN.md#automatische-schreiben-bei-der-aufnahme):

* **Erste Beitragsrechnung (Text 7)**, je Beitragsjahr eine;
* **Wegbeschreibung ICCF**, eine genügt.

Beide gehen erst hinaus, wenn ihre Test-E-Mail verschickt ist.

## Das Formular

| Feld | Pflicht | Wohin es geht |
| --- | --- | --- |
| Vorname, Nachname | ja | `vorname`, `nachname` |
| Straße/Nr., PLZ, Wohnort | ja | `strasse`, `plz`, `ort` |
| Geburtsdatum | ja | `birthday`, umgerechnet in die Speicherform `JJJJMMTT` |
| Staatsangehörigkeit | ja | Fließtext *Informationen zum Beitritt* |
| Telefon | nein | `telefon1` |
| E-Mail | **ja** | `email1` — über sie laufen Mandat, Rechnung und Zugang |
| Bereits BdF-Mitglied gewesen? | ja | Fließtext |
| Wenn ja, Mitgliedsnummer | nein | Fließtext als Zeile „Frühere Mitgliedsnummer: N“ — **nicht** mehr `memberId` |
| ICCF-ID, falls vorhanden | nein | `memberInternationalId` |
| Bisherige Erfolge im Fern- und Nahschach | nein | Fließtext |
| Nahschach-Elo, Nahschach-DWZ | nein | Fließtext |
| Beitritt zum 1. des Monats | ja | `antragBeitritt` (Monatserster) und Fließtext |
| Beitrag: Erwachsene oder Jugendliche und Auszubildende | ja | `antragBeitrag`; die Beträge kommen aus den Einstellungen, darunter der Hinweis „Bei Beitritt nach dem 30.06. gilt für das erste Jahr der halbe Beitrag.“ |
| Name des gesetzlichen Vertreters | bei Minderjährigen | `antragVertreter` |
| Vier Häkchen: Aufnahme beantragt, Lastschrift, interner Bereich als Publikationsorgan, Datenschutz | ja | Fließtext, kurz gefasst |
| Zustimmung des gesetzlichen Vertreters | bei Minderjährigen | Fließtext |

Die Liste steht in `Classes\Beitritt::felder()`. Ein neues Feld wird dort
nachgetragen; Ausgabe, Prüfung und E-Mails richten sich danach.

Der **Beitrittsmonat** ist eine Auswahl aus dem laufenden und den drei
folgenden Monaten, nicht ein Textfeld.

Die beiden Felder für **Minderjährige** blendet das Formular aus, solange das
Geburtsdatum 18 Jahre oder mehr ergibt; ohne JavaScript bleiben sie sichtbar.
Ob sie Pflicht sind, entscheidet der Server.

## Was geprüft wird

Geprüft wird auf dem Server. Was ein Formular an Pflichtangaben verlangt, lässt
sich mit den Werkzeugen jedes Browsers in zehn Sekunden abschalten; deshalb
zählt allein, was hinten ankommt.

* Alle Pflichtfelder sind ausgefüllt, alle vier Häkchen gesetzt.
* Das **Geburtsdatum** gibt es wirklich (`31.02.` nicht), liegt nicht in der
  Zukunft und nicht mehr als 120 Jahre zurück.
* Ist der Antragsteller am Tag des Absendens **jünger als 18**, sind Name und
  Zustimmung des gesetzlichen Vertreters Pflicht. Wer an diesem Tag 18 wird,
  ist volljährig.
* Die **E-Mail-Adresse** sieht aus wie eine.
* **ICCF-ID** und **frühere Mitgliedsnummer** bestehen nur aus Ziffern.
* **Elo** und **DWZ** sind, wenn angegeben, Zahlen zwischen 500 und 3500.
* **Auswahl- und Ankreuzfelder** nehmen nur an, was auch angeboten wurde.
* Eine **Sicherheitsfrage** (Rechenaufgabe des Contao-Kerns samt verstecktem
  Lockfeld) hält einfache Maschinen ab. Wer JavaScript eingeschaltet hat,
  bekommt sie nie zu sehen.

Beanstandungen stehen als Sammelmeldung über dem Formular und noch einmal
einzeln am jeweiligen Feld. Alle Eingaben bleiben stehen.

## Was nach dem Absenden geschieht

1. Der **Spielerdatensatz** entsteht — **unveröffentlicht und ohne
   Mitgliedsnummer** (bis Version 2.21 veröffentlicht und mit der eingetippten
   Nummer). Veröffentlicht wird er erst bei der Aufnahme; vorher gehört er in
   keinen Meldestand und keinen Abgleich.
2. Der **Schatzmeister** bekommt alle Angaben, einen Link auf den neuen
   Datensatz und den Antragsteller als Rückantwortadresse.
3. Gibt es bereits einen Datensatz mit **demselben Namen und Geburtsdatum
   oder derselben E-Mail-Adresse**, steht das in der Nachricht, mit dem
   Hinweis, ihn im Antrag als *Früheres Mitglied* zu wählen.
4. Der **Antragsteller** bekommt eine Eingangsbestätigung: Der Vorstand
   entscheidet, das SEPA-Mandat kommt per E-Mail.
5. Der Datensatz bekommt den Status **Antrag eingegangen** mit Eingangsdatum,
   und alles steht mit Uhrzeit in seinem **Protokoll**.

Anschließend wird auf dieselbe Seite mit `send=1` umgeleitet und dort der Dank
gezeigt. Ohne diese Umleitung schickte ein Neuladen der Seite den Antrag ein
zweites Mal ab.

## Zustimmung des Vorstands

Satzung § 8: Über die Aufnahme entscheidet der Vorstand. Im Bundle stimmen
**zwei Vorstandsmitglieder** je mit einem Klick zu.

Am Spieler, Abschnitt **Antrag auf Mitgliedschaft**, steht der Kasten
**Stand des Antrags**: wer schon zugestimmt hat, mit Datum, bei Rückkehrern
der frühere Datensatz mit seinem Beitragskonto, und darunter die Knöpfe.

* **Antrag zustimmen** sieht, wer das Recht hat und noch nicht zugestimmt hat.
  Der Knopf speichert zuerst das Formular und hält dann die Zustimmung fest.
* Wer schon zugestimmt hat, liest „Es fehlt die Zustimmung eines zweiten
  Vorstandsmitglieds“. Zweimal zustimmen geht nicht.
* Mit der **zweiten Zustimmung** bekommt der Antrag seine Mitgliedsnummer und
  den Status *Vorstand hat zugestimmt (Mandat fehlt)*.

Stimmen zwei gleichzeitig zu, wartet die zweite Zustimmung, bis die erste
gespeichert ist; die Nummer kommt nur einmal heraus.

Abgelehnt wird wie bisher von Hand über den Status *Abgelehnt*.

## Mitgliedsnummer

Die nächste Nummer ist **die höchste Mitgliedsnummer im Bestand plus eins**.
Gezählt werden nur Nummern aus reinen Ziffern zwischen 1 und 89999 — Nummern
mit Buchstaben und die Bereiche ab 90000 bleiben außen vor.

Zusätzlich merkt sich das Bundle in den Einstellungen die **zuletzt vergebene
Nummer**. Die nächste ist die größere von beiden plus eins. So kommt eine
Nummer auch dann nicht zweimal heraus, wenn der Datensatz mit der höchsten
Nummer gelöscht wurde, etwa nach einem zurückgezogenen Antrag.

Ist 89999 erreicht, vergibt das Bundle keine Nummer mehr und meldet das.

## Rückkehrer

Wer schon einmal Mitglied war, behält seine **alte Nummer und sein altes
Beitragskonto**. Im Antrag schlägt das Feld **Früheres Mitglied (Rückkehrer)**
passende Datensätze vor — nach Name und Geburtsdatum, E-Mail-Adresse und der
angegebenen früheren Mitgliedsnummer. Der Kasten *Stand des Antrags* zeigt
dazu das Ende der alten Mitgliedschaft und den Stand des Beitragskontos, etwa
offene Beiträge.

Ist ein früheres Mitglied gewählt, wird der Antrag mit der **zweiten
Zustimmung in den alten Datensatz übernommen**:

* Neue Angaben aus dem Antrag (Name, Anschrift, Telefon, E-Mail, ICCF-ID)
  ersetzen die alten; ein fehlendes Geburtsdatum wird ergänzt.
* Das **alte SEPA-Mandat erlischt** — Rückkehrer brauchen ein neues.
* Stand, Zustimmungen, Protokoll und Angaben des Antrags stehen danach im
  alten Datensatz; dort geht es weiter, die Seite springt dorthin.
* Der Antrag selbst wird **archiviert** und bekommt den Status *In früheren
  Datensatz übernommen*.
* Es wird keine neue Nummer verbraucht.

Die alte Mitgliedschaft bleibt in der Liste der Zeiträume stehen; bei der
Aufnahme kommt der neue Zeitraum dazu.

## Aufnahme

Liegt das unterschriebene Mandat vor:

1. Unter **Bankverbindung** Kontoinhaber und IBAN eintragen.
2. Unter **SEPA-Mandat Beitrag** das Häkchen setzen und das Datum der
   Unterschrift eintragen. (Das Häkchen setzt die Aufnahme ohnehin; es öffnet
   hier nur das Datumsfeld.)
3. Im Kasten *Stand des Antrags* **Mandat liegt vor – aufnehmen** klicken.

Bei einem Antrag mit Status *Vorstand hat zugestimmt* sind die Abschnitte
*Bankverbindung* und *SEPA-Mandat Beitrag* gleich aufgeklappt. Der Kasten
nennt vorher den Betrag der ersten Beitragsrechnung. Fehlt etwas, sagt die
Meldung genau was, und es geschieht nichts.

Bei der Aufnahme entstehen in einem Schritt:

* der **Mitgliedschaftszeitraum** ab dem Beitrittsdatum,
* die **erste Beitragsrechnung** im Beitragskonto, Verwendungszweck
  „Beitragsrechnung JJJJ“ — dadurch erkennen sie Lastschrift und
  Serienschreiben —, im Kommentar die Rechnungsnummer `B-JJJJ-Mitgliedsnummer`.
  Gibt es für das Jahr schon eine Beitragsrechnung, kommt keine zweite dazu,
* das eingeschaltete **SEPA-Mandat Beitrag**,
* die **Veröffentlichung** des Datensatzes,
* der Status **Aufgenommen**.

Betrag der ersten Beitragsrechnung nach der Beitragsordnung, bei den Beträgen
aus den Einstellungen:

| Beitritt | Erwachsene | Jugendliche und Auszubildende |
| --- | --- | --- |
| Januar bis Juni | 25,00 Euro | 12,50 Euro |
| Juli bis Dezember | 12,50 Euro | 6,25 Euro |

Danach gehen automatisch hinaus:

| E-Mail | An | Bedingung |
| --- | --- | --- |
| Erste Beitragsrechnung (Text 7) | Mitglied | freigegebene Vorlage für das Beitrittsjahr |
| Wegbeschreibung ICCF | Mitglied | keine ICCF-ID eingetragen, freigegebene Vorlage |
| Zugang zum internen Bereich | Mitglied | Seite zum Festlegen des Passworts eingestellt |
| Neues Mitglied | Turnierdirektor | Adresse in den Einstellungen; nur Name, Nummer, Beginn, ICCF-ID und Link, keine Bank- oder Geburtsdaten |

Scheitert eine dieser E-Mails, bleibt die Aufnahme trotzdem bestehen; die
Meldung nennt den Grund. Für den Fall stehen bei aufgenommenen Mitgliedern die
Knöpfe **Erste Beitragsrechnung (Text 7) senden**, **Wegbeschreibung ICCF
senden**, **Link für den Zugang senden** und **Turnierdirektor informieren** —
zum Nachholen, auch ein zweites Mal. Jeder Versand steht im Protokoll, Text 7
und die Wegbeschreibung außerdem in den E-Mails des Mitglieds.

Wer Text 7 für ein Jahr bekommen hat, wird von **Text 1 und 2** desselben
Jahres übersprungen: Es wäre dieselbe Rechnung ein zweites Mal.

## Zugang zum internen Bereich

Der interne Bereich ist Publikationsorgan des Vereins; ohne Zugang kein
Spielbetrieb. Bei der Aufnahme

* wird ein **Frontend-Mitglied** angelegt — Benutzername ist die
  Mitgliedsnummer, dazu die Mitgliedergruppen aus den Einstellungen. Gibt es zu
  diesem Spieler oder dieser E-Mail-Adresse schon eines (Rückkehrer, frühere
  Registrierung), wird es entsperrt und weiterverwendet, der Benutzername
  bleibt;
* geht ein **Link zum Festlegen des Passworts** hinaus. Ein Passwort steht nie
  in einer E-Mail. Der Link führt auf die eingestellte Seite mit dem Modul
  *Passwort vergessen* und gilt **24 Stunden**. Ist er abgelaufen, fordert das
  Mitglied dort selbst einen neuen an, oder der Präsident schickt ihn über
  *Link für den Zugang senden* noch einmal.

Meldet sich das neue Mitglied zum ersten Mal an, merkt das der tägliche
Cronjob (zusammen mit der Morgen-E-Mail, ab 8 Uhr) und schickt dem
**Turnierdirektor** die Nachricht „kann jetzt Turniere spielen“ — einmal je
Mitglied, auch wenn die Morgen-E-Mail abgeschaltet ist.

## Status, Protokoll und Morgen-E-Mail

Kein Antrag soll liegen bleiben, weil niemand nachschaut.

### Status

Am Spieler steht ganz oben der Abschnitt **Antrag auf Mitgliedschaft**:

| Feld | Bedeutung |
| --- | --- |
| Status des Antrags | Siehe unten; leer bei Bestandsmitgliedern. Auch im Filter der Spielerliste, und von Hand änderbar |
| Eingang des Antrags | Wird beim Absenden gesetzt. Wer einen älteren Antrag von Hand auf *eingegangen* setzt und kein Datum einträgt, bekommt den heutigen Tag |
| Beitritt zum | Gewählter Monatserster; danach richten sich Mitgliedschaft und erste Beitragsrechnung |
| Beitrag laut Antrag | Erwachsene oder Jugendliche und Auszubildende |
| Früheres Mitglied (Rückkehrer) | Siehe [Rückkehrer](#rückkehrer) |
| Gesetzlicher Vertreter | Nur bei Minderjährigen |
| Stand des Antrags | Zustimmungen, Mitgliedsnummer, nächster Schritt und Knöpfe |
| Protokoll | Jeder Statuswechsel mit Benutzer und jede E-Mail zum Antrag, mit Datum und Uhrzeit. Nur Anzeige |

| Status | Bedeutung | Offen? |
| --- | --- | --- |
| Antrag eingegangen | wartet auf zwei Zustimmungen | ja |
| Vorstand hat zugestimmt (Mandat fehlt) | Nummer vergeben, wartet auf das unterschriebene Mandat | ja |
| Aufgenommen | Mitglied | nein |
| Abgelehnt | von Hand gesetzt | nein |
| In früheren Datensatz übernommen | Antrag eines Rückkehrers, archiviert; weiter im alten Datensatz | nein |

Bei offenen Anträgen ist der Abschnitt aufgeklappt, sonst zugeklappt.

Die Felder sind wie die übrigen Spielerfelder nur für Administratoren sofort
sichtbar. Andere Benutzergruppen brauchen sie unter *Erlaubte Felder*.

### Morgen-E-Mail

Einzurichten in *System → Einstellungen → Fernschach-Verwaltung*: Häkchen
**Morgen-E-Mail verschicken** und darunter die **Empfänger**, mehrere Adressen
durch Komma getrennt. Jeder Empfänger bekommt eine eigene E-Mail.

* Verschickt wird täglich ab 8 Uhr, aber **nur, wenn ein Antrag offen ist**.
* Je Antrag stehen darin nur **Name, Eingangsdatum, was fehlt** („Zustimmung
  fehlt (1 von 2)“ oder „SEPA-Mandat fehlt“) und ein **Link** ins Backend,
  keine Bank- oder Geburtsdaten.
* Anträge der letzten 24 Stunden sind als **neu** markiert, Anträge, die
  **länger als drei Tage** offen sind, rot mit der Zahl der Tage.
* Pünktlich um 8 Uhr kommt die E-Mail nur, wenn auf dem Server ein Zeitplan
  `contao:cron` jede Minute aufruft. Sonst löst der erste Seitenaufruf nach
  8 Uhr den Versand aus.
* Über **Morgen-E-Mail senden** in der Spielerliste geht sie sofort hinaus,
  auch wenn das Häkchen in den Einstellungen fehlt — etwa zum Ausprobieren.
* Jeder Versand steht im Systemprotokoll, ein fehlgeschlagener als Fehler.

Die Links in der E-Mail brauchen die Adresse der Webseite. Läuft der Versand
über einen Seitenaufruf, kommt sie aus dieser Anfrage, über die Kommandozeile
aus der Domain des Startpunkts.

### Hinweis im Backend

Auf der Startseite des Backends steht derselbe Stand, etwa „2 offene Anträge
auf Mitgliedschaft, davon 1 neu“, mit Links auf die Anträge. Ihn sehen alle,
die das Modul *Spieler* benutzen dürfen. Ist ein Antrag länger als drei Tage
offen, ist der Hinweis rot.

## Rechte

Administratoren dürfen alles. Andere Benutzer brauchen unter *Spieler-Rechte*
das Recht **Datensatz: Anträge auf Mitgliedschaft entscheiden (zustimmen,
aufnehmen)** — für die Knöpfe *Antrag zustimmen*, *Mandat liegt vor –
aufnehmen* und die Knöpfe zum Nachholen. Ohne es zeigt der Kasten nur den
Stand. Dazu wie immer das Recht, Spieler zu bearbeiten, und die Antragsfelder
unter *Erlaubte Felder*.

## Der alte Weg

Vor Version 2.13.0 war die Beitrittserklärung ein von Hand gebautes
Contao-Formular; das Bundle holte sich die Werte über den Hook
`processFormData` und legte den Datensatz an. Der Weg **funktioniert weiterhin**
— wer in *System → Einstellungen* ein Beitrittsformular hinterlegt hat, muss
nichts umstellen. Seit Version 2.22.0 legt auch er den Datensatz
unveröffentlicht und ohne Mitgliedsnummer an; eine angegebene Nummer steht als
„Frühere Mitgliedsnummer“ im Fließtext.

Neu einrichten sollte man ihn nicht mehr: Er verlangt, die Felder mit genau
den richtigen Feldnamen nachzubauen, und kennt weder Beitrittsdatum noch
Beitragsart, ICCF-ID oder gesetzlichen Vertreter — die müssen dann von Hand
eingetragen werden, bevor aufgenommen werden kann. Auch die Prüfungen, die
Benachrichtigung des Schatzmeisters und die Bestätigung gibt es dort nicht.

Wer umstellt, entfernt das Formular aus den Einstellungen und ersetzt es auf
der Seite durch das Frontend-Modul.
