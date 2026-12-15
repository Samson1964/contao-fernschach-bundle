# SEPA-Lastschrift Beitrag und Nenngeld

Seit Version 2.15.0 erzeugt die Fernschach-Verwaltung aus den Mitgliedern mit
SEPA-Mandat eine **Sammellastschrift im Format pain.008.001.08** (SEPA-XML),
seit 2.16.0 wahlweise für den **Beitrag** oder für offene **Nenngelder**,
seit 2.17.0 auf Wunsch aufgeteilt auf mehrere Dateien.
Diese Datei liest der Schatzmeister in **StarMoney Business** ein und gibt sie
dort wie gewohnt an die Bank frei.

Die Version 008.001.08 ist die, die die Banken inzwischen verlangen; Dateien
im alten Format 008.001.02 werden abgelehnt.

## Was die Funktion tut — und was nicht

* Sie **liest** Mitglieder, Bankverbindung und Beitrags- bzw. Nenngeldkonto
  und schreibt eine Datei. In der Datenbank ändert sie nichts.
* Sie **bucht nicht**. Den Zahlungseingang trägt der Schatzmeister wie bisher
  auf den Beitrags- bzw. Nenngeldkonten ein, wenn die Bank die Lastschriften eingezogen hat.
* Sie **sendet nichts an die Bank**. Das bleibt StarMoney vorbehalten.

## Einmalig einrichten

### 1. Vereinskonto in den Einstellungen

*System → Einstellungen*, Legende **Fernschach-Verwaltung: SEPA-Lastschrift**:

| Einstellung | Bedeutung |
| --- | --- |
| Kontoinhaber Vereinskonto | Name des Vereins, wie er auf den Kontoauszügen der Mitglieder erscheint (höchstens 70 Zeichen) |
| Gläubiger-ID | Gläubiger-Identifikationsnummer von der Bundesbank, etwa `DE98ZZZ09999999999` |
| IBAN Vereinskonto | Konto, auf das eingezogen wird. Muss **genau** dem Konto entsprechen, in das die Datei in StarMoney eingelesen wird |
| BIC Vereinskonto | Kann leer bleiben, im SEPA-Raum genügt die IBAN |

IBAN, BIC und Gläubiger-ID werden beim Speichern auf Form und Prüfziffer
geprüft und ohne Leerzeichen gespeichert.

In StarMoney muss beim Vereinskonto ebenfalls die Gläubiger-ID eingetragen
sein.

### 2. Recht vergeben

Benutzer oder Benutzergruppe → **Spielerrechte** → *Global: SEPA-Lastschrift
erzeugen*. Ohne dieses Recht erscheint die Schaltfläche nicht, ein direkter
Aufruf wird abgewiesen. Administratoren dürfen immer.

### 3. Mandate pflegen

Am Spieler, Legende **SEPA-Mandat Beiträge**:

* **SEPA-Mandat Beitrag** — das Häkchen, wie bisher.
* **Datum der Unterschrift** — neu. Jede Lastschrift muss das Datum angeben,
  an dem das Mandat unterschrieben wurde. Fehlt es, bleibt das Mitglied außen
  vor, es sei denn, beim Erstellen wird ein Ersatzdatum angegeben (siehe unten).
* **Bankverbindung** (Legende *Bankverbindung*): Kontoinhaber, IBAN, BIC.
  Ist kein Kontoinhaber eingetragen, wird der Name des Mitglieds verwendet.

Für das Nenngeld gilt dasselbe unter der Legende **SEPA-Mandat Nenngelder**:
Häkchen *SEPA-Mandat Nenngeld* und ein eigenes **Datum der Unterschrift**
(neu in 2.16.0). Die Bankverbindung ist für beide Mandate dieselbe.

Die **Mandatsreferenz** wird aus der BdF-Nummer gebildet: `BDF-` und die
Nummer, etwa `BDF-12345`. Das Nenngeld-Mandat ist ein eigenes Mandat und trägt
deshalb den Zusatz `-NG`, etwa `BDF-12345-NG` — zwei Mandate desselben
Mitglieds dürfen nicht dieselbe Referenz haben. Die Referenzen müssen dem
Mitglied so mitgeteilt worden sein. Mitglieder ohne BdF-Nummer können nicht
eingezogen werden.

## Lastschrift erstellen

Modul **Spieler** → Schaltfläche **SEPA-Lastschrift**.

| Feld | Bedeutung |
| --- | --- |
| Was wird eingezogen? | **Beitrag** (Vorgabe) oder **Nenngeld**. Bestimmt Mandat, Konto und Mandatsreferenz |
| Fälligkeitstag | Tag, an dem die Bank einzieht. Vorgabe: heute in sieben Tagen. Die Datei muss spätestens einen Bankarbeitstag vorher bei der Bank sein |
| Art der Lastschrift | **Folgelastschrift (RCUR)** passt fast immer; seit 2016 darf auch die erste Lastschrift unter einem Mandat so laufen. Erstlastschrift (FRST) nur, wenn die Bank es verlangt |
| Betrag | **Offener Saldo** des Beitrags- bzw. Nenngeldkontos (Vorgabe) oder **Fester Jahresbeitrag** (nur beim Beitrag) |
| Stichtag des Saldos | Nur beim Saldo: Buchungen bis zu diesem Tag zählen |
| Fester Beitrag in Euro | Nur beim festen Beitrag, etwa `30,00` |
| Verwendungszweck | Steht auf dem Kontoauszug des Mitglieds. Vorgabe: *Mitgliedsbeitrag BdF* und das Jahr der Fälligkeit bzw. *Nenngeld BdF*. Beim Wechsel zwischen Beitrag und Nenngeld wechselt die Vorgabe mit, solange der Text nicht von Hand geändert wurde |
| Ersatzdatum der Mandatsunterschrift | Für Mitglieder ohne eingetragenes Datum, etwa der Tag, an dem der Verein auf SEPA umgestellt hat. Leer lassen, um sie zu überspringen |
| Lastschriften je Datei | Höchstens so viele Lastschriften kommen in eine Datei. Vorgabe: `20`. `0` heißt alle in eine Datei. Siehe *Aufteilen auf mehrere Dateien* |

**Vorschau** zeigt Anzahl und Summe, alle Posten und die übersprungenen
Mitglieder mit Grund. Erst dann erscheint **Datei herunterladen (pain.008)**;
die Datei heißt `SEPA-Lastschrift_BdF_Beitrag_JJJJMMTT-HHMM.xml` bzw.
`SEPA-Lastschrift_BdF_Nenngeld_JJJJMMTT-HHMM.xml`.

### Aufteilen auf mehrere Dateien

Mit **Lastschriften je Datei** wird ein Lauf in mehrere Aufträge zerlegt,
etwa 45 Lastschriften bei 20 je Datei in drei Dateien mit 20, 20 und 5. Die
Reihenfolge ist die der Vorschau.

* Die **Vorschau** nennt dann Anzahl und Summe je Datei, und in der Liste der
  Posten steht vor jedem die Nummer seiner Datei.
* Statt einer Datei gibt es **ein ZIP-Archiv**
  (`SEPA-Lastschrift_BdF_Beitrag_JJJJMMTT-HHMM.zip`) mit den Dateien
  `…_JJJJMMTT-HHMM-01.xml`, `…-02.xml` usw. Die Schaltfläche heißt dann
  **ZIP mit n Dateien herunterladen**.
* Jede Datei ist ein vollständiger Auftrag mit eigener Kennung (`…-01`,
  `…-02`). Die Bank weist eine Datei zurück, deren Kennung sie schon kennt —
  deshalb darf keine Datei doppelt eingereicht werden.
* Passt alles in eine Datei (oder steht `0` im Feld), bleibt es bei einer
  einzelnen XML-Datei ohne Nummer, wie ohne Aufteilung.

### Wer eingezogen wird

In Frage kommt jeder Spieler mit Häkchen *SEPA-Mandat Beitrag* bzw.
*SEPA-Mandat Nenngeld*, der nicht archiviert ist.

* **Saldo:** Eingezogen wird, was das Beitrags- bzw. Nenngeldkonto zum
  Stichtag als offen ausweist (negativer Saldo). Wer nichts schuldet oder Guthaben hat, wird nicht
  belastet; die Vorschau nennt nur die Anzahl.
* **Fester Beitrag:** Jedes Mitglied, dessen Mitgliedschaft am Fälligkeitstag
  läuft, wird mit dem Betrag belastet, gleich, was das Beitragskonto sagt.
  Beim Nenngeld gibt es das nicht — es fällt je Turnier an.

### Wer übersprungen wird

| Grund | Abhilfe |
| --- | --- |
| verstorben | — |
| keine laufende Mitgliedschaft am Fälligkeitstag | nur beim festen Beitrag; Mitgliedschaften prüfen |
| keine BdF-Nummer, daher keine Mandatsreferenz | BdF-Nummer eintragen |
| keine IBAN eingetragen / IBAN ungültig | Bankverbindung berichtigen |
| BIC ungültig | BIC berichtigen oder leeren |
| kein Datum der Mandatsunterschrift eingetragen | Datum am Spieler eintragen oder Ersatzdatum angeben |
| Mandat erst nach dem Fälligkeitstag unterschrieben | Fälligkeitstag oder Datum prüfen |
| kein Kontoinhaber | Kontoinhaber oder Namen eintragen |

Nach der Berichtigung am Spieler einfach die Vorschau wiederholen.

### Zeichensatz

SEPA erlaubt in Namen und Verwendungszweck nur lateinische Grundbuchstaben,
Ziffern und wenige Satzzeichen. Umlaute werden umschrieben (*Müller* →
*Mueller*), Akzente entfernt, `&` wird `+`, alles Übrige ein Leerzeichen.

## In StarMoney Business einlesen

1. *Sammellastschrift → Import → SEPA-XML*, die heruntergeladene Datei wählen.
   Ein ZIP-Archiv vorher auspacken und die Dateien einzeln einlesen.
2. Als Auftraggeberkonto das Vereinskonto wählen. Die IBAN muss mit der aus
   den Einstellungen übereinstimmen.
3. StarMoney zeigt die Sammellastschrift mit allen Einzelposten. Anzahl und
   Summe mit der Vorschau vergleichen (bei Aufteilung je Datei), dann wie
   gewohnt freigeben.

Beitrag und Nenngeld kommen immer in getrennte Dateien. Wer beides einziehen
will, erstellt zwei Dateien nacheinander.

Jede Erstellung wird mit Art, Zahl der Posten und Zahl der Dateien im
Systemprotokoll vermerkt.

## Technik

| Klasse | Aufgabe |
| --- | --- |
| `Classes\Sepa\Seite` | Backend-Seite (`key=exportSEPA`), Formular, Vorschau, Auslieferung |
| `Classes\Sepa\Auswahl` | Liest die Mitglieder und bildet die Posten samt Übersprungenen |
| `Classes\Sepa\Lastschriftdatei` | Schreibt die XML-Datei; kennt weder Datenbank noch Contao |
| `Classes\Sepa\Zeichen` | Zeichensatz, IBAN-, BIC- und Gläubiger-ID-Prüfung, Mandatsreferenz |
| `Classes\Sepa\Aufteilung` | Teilt die Posten auf mehrere Dateien, nummeriert Kennungen und Dateinamen, packt das ZIP-Archiv |

Beträge werden durchgehend in Cent gerechnet, damit die Kontrollsumme auf den
Cent stimmt. Die Tests unter `tests/Classes/Sepa` prüfen jede erzeugte Datei
gegen das amtliche Schema (`tests/Fixtures/pain.008.001.08.xsd`).
