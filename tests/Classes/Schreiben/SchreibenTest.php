<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Tests\Classes\Schreiben;

use PHPUnit\Framework\TestCase;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Beitragsrechnung;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Empfaenger;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Platzhalter;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Versand;

/**
 * Prüft die Regeln der Serienschreiben (Etappe 2): Erkennen der
 * Beitragsrechnung, Einordnen der Empfänger, Platzhalter und Postliste.
 *
 * Alle Personen, Nummern und Bankverbindungen sind erfunden; die IBAN ist die
 * Beispiel-IBAN der Bundesbank.
 */
class SchreibenTest extends TestCase
{
	/**
	 * Gültige Beispiel-IBAN (Prüfziffer stimmt), keine echte Bankverbindung.
	 */
	private const IBAN = 'DE02120300000000202051';

	/**
	 * Einzugsdatum 31.01.2027, 00:00 Uhr Ortszeit.
	 */
	private const EINZUG = 1801350000;

	/**
	 * Setzt die Zeitzone fest, damit Datumsangaben nicht vom Rechner abhängen.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		date_default_timezone_set('Europe/Berlin');
	}

	/**
	 * Das Jahr wird nur aus „Beitragsrechnung JJJJ“ gelesen, nicht aus beliebigen Zahlen.
	 *
	 * @return void
	 */
	public function testJahrAusVerwendungszweck(): void
	{
		self::assertSame(2027, Beitragsrechnung::jahrAus('Beitragsrechnung 2027'));
		self::assertSame(2027, Beitragsrechnung::jahrAus('beitragsrechnung  2027 (anteilig)'));
		self::assertNull(Beitragsrechnung::jahrAus('Beitrag 2027'));
		self::assertNull(Beitragsrechnung::jahrAus('Beitragsrechnung 20270'));
		self::assertNull(Beitragsrechnung::jahrAus('Nenngeld Turnier 2027'));
		self::assertNull(Beitragsrechnung::jahrAus(null));
		self::assertSame('Beitragsrechnung 2027', Beitragsrechnung::zweck(2027));
	}

	/**
	 * Mehrere Rechnungen eines Jahres werden summiert, andere Jahre zählen nicht.
	 *
	 * @return void
	 */
	public function testSammleBetraege(): void
	{
		$arrBetraege = Beitragsrechnung::sammle(array
		(
			array('pid' => 1, 'betrag' => '25.00', 'verwendungszweck' => 'Beitragsrechnung 2027'),
			array('pid' => 2, 'betrag' => '12.50', 'verwendungszweck' => 'Beitragsrechnung 2027'),
			array('pid' => 2, 'betrag' => '6.25', 'verwendungszweck' => 'Beitragsrechnung 2027 Nachtrag'),
			array('pid' => 3, 'betrag' => '25.00', 'verwendungszweck' => 'Beitragsrechnung 2026'),
		), 2027);

		self::assertSame(array(1 => array('cent' => 2500, 'anzahl' => 1), 2 => array('cent' => 1875, 'anzahl' => 2)), $arrBetraege);
	}

	/**
	 * Die förmliche Anrede folgt Anrede, ersatzweise Geschlecht, mit Titel.
	 *
	 * @return void
	 */
	public function testAnrede(): void
	{
		self::assertSame('Sehr geehrter Herr Muster', Platzhalter::anrede(array('anrede' => 'Herr', 'nachname' => 'Muster')));
		self::assertSame('Sehr geehrte Frau Dr. Beispiel', Platzhalter::anrede(array('anrede' => 'Frau', 'titel' => 'Dr.', 'nachname' => 'Beispiel')));
		self::assertSame('Sehr geehrter Herr Erfunden', Platzhalter::anrede(array('sex' => 'm', 'nachname' => 'Erfunden')));
		self::assertSame('Sehr geehrte Frau Erfunden', Platzhalter::anrede(array('sex' => 'w', 'nachname' => 'Erfunden')));
		self::assertSame('Guten Tag Kim Erfunden', Platzhalter::anrede(array('sex' => 'd', 'vorname' => 'Kim', 'nachname' => 'Erfunden')));
		self::assertSame('Sehr geehrte Damen und Herren', Platzhalter::anrede(array()));
	}

	/**
	 * Beträge und Daten in der Form der Texte des Präsidenten.
	 *
	 * @return void
	 */
	public function testBetragUndDatum(): void
	{
		self::assertSame('25,00', Platzhalter::euro(2500));
		self::assertSame('1.250,50', Platzhalter::euro(125050));
		self::assertSame('31. Januar 2027', Platzhalter::datumLang(self::EINZUG));
		self::assertSame('1. März 2027', Platzhalter::datumLang(1803855600));
		self::assertSame('', Platzhalter::datumLang(0));
	}

	/**
	 * Werte werden maskiert: kein kaputtes HTML, kein Insert-Tag aus einem Namen.
	 *
	 * @return void
	 */
	public function testMaskieren(): void
	{
		$arrHtml = Platzhalter::maskiere(array('nachname' => 'Müller & <Sohn> {{date}}', 'absenderblock' => "Zeile 1\nZeile 2"), true);
		self::assertSame('Müller &amp; &lt;Sohn&gt; &#123;&#123;date&#125;&#125;', $arrHtml['nachname']);
		self::assertSame("Zeile 1<br>\nZeile 2", $arrHtml['absenderblock']);

		$arrBetreff = Platzhalter::maskiere(array('absenderblock' => "Zeile 1\nZeile 2", 'nachname' => 'A & B'), false);
		self::assertSame('Zeile 1 Zeile 2', $arrBetreff['absenderblock']);
		self::assertSame('A & B', $arrBetreff['nachname']);
	}

	/**
	 * Die Textfassung behält Absätze und Zeilenumbrüche.
	 *
	 * @return void
	 */
	public function testAlsText(): void
	{
		$strText = Platzhalter::alsText('<p>Sehr geehrter Herr Muster,</p><p>Ihr Beitrag beträgt 25,00&nbsp;Euro.<br>Mandatsreferenz: BDF-90001</p><p>Webseite: <a href="https://example.org">example.org</a></p>');

		self::assertSame("Sehr geehrter Herr Muster,\n\nIhr Beitrag beträgt 25,00 Euro.\nMandatsreferenz: BDF-90001\n\nWebseite: example.org (https://example.org)", $strText);
	}

	/**
	 * Text 1 nimmt nur Mitglieder mit Mandat, Text 2 nur ohne; ohne Rechnung niemand.
	 *
	 * @return void
	 */
	public function testRegelTrenntNachMandat(): void
	{
		$arrZeilen = array(self::spieler(1, array('sepaBeitrag' => '1')), self::spieler(2), self::spieler(3, array('sepaBeitrag' => '1')));
		$arrRechnungen = array(1 => array('cent' => 2500, 'anzahl' => 1), 2 => array('cent' => 1250, 'anzahl' => 1));

		$arrText1 = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(), Empfaenger::BEITRAG_SEPA, 2027, self::EINZUG);
		$arrText2 = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(), Empfaenger::BEITRAG_OHNE, 2027, self::EINZUG);

		self::assertSame(array(1), array_map(static function (array $e): int { return (int) $e['spieler']['id']; }, $arrText1));
		self::assertSame(array(2), array_map(static function (array $e): int { return (int) $e['spieler']['id']; }, $arrText2));
		self::assertSame(2500, $arrText1[0]['beitragCent']);
		self::assertSame(Empfaenger::OFFEN, $arrText1[0]['status']);
		self::assertSame(array(), $arrText1[0]['hinweise']);
	}

	/**
	 * Jeder Kandidat landet in genau einem Zustand, mit Grund bei den Übersprungenen.
	 *
	 * @return void
	 */
	public function testZustaende(): void
	{
		$arrZeilen = array
		(
			self::spieler(1),
			self::spieler(2, array('email1' => '', 'email2' => 'kein-at-zeichen')),
			self::spieler(3, array('death' => '1')),
			self::spieler(4, array('honor_member' => '1')),
			self::spieler(5, array('ende' => 20261231)),
			self::spieler(6),
			self::spieler(7),
			self::spieler(8, array('email1' => '', 'email2' => 'zweite@example.org')),
		);
		$arrRechnungen = array_fill_keys(range(1, 8), array('cent' => 2500, 'anzahl' => 1));
		$arrListe = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(6 => true, 7 => false), Empfaenger::BEITRAG_OHNE, 2027, 0);
		$arrStatus = array_column(array_map(static function (array $e): array { return array((int) $e['spieler']['id'], $e['status'], $e['grund']); }, $arrListe), null, 0);

		self::assertSame(Empfaenger::OFFEN, $arrStatus[1][1]);
		self::assertSame(Empfaenger::OHNE_EMAIL, $arrStatus[2][1]);
		self::assertSame(array(Empfaenger::UEBERSPRUNGEN, 'verstorben'), array($arrStatus[3][1], $arrStatus[3][2]));
		self::assertSame(Empfaenger::UEBERSPRUNGEN, $arrStatus[4][1]);
		self::assertStringContainsString('Ehrenmitglied', $arrStatus[4][2]);
		self::assertSame(array(Empfaenger::UEBERSPRUNGEN, 'keine Mitgliedschaft im Beitragsjahr'), array($arrStatus[5][1], $arrStatus[5][2]));
		self::assertSame(Empfaenger::VERSENDET, $arrStatus[6][1]);
		self::assertSame(Empfaenger::FEHLER, $arrStatus[7][1]);
		self::assertSame(Empfaenger::OFFEN, $arrStatus[8][1]);
		self::assertSame('zweite@example.org', $arrListe[7]['email']);

		$arrZahlen = Empfaenger::zaehle($arrListe);
		self::assertSame(array('anzahl' => 5, 'cent' => 12500), $arrZahlen['gesamt']);
		self::assertSame(array('anzahl' => 2, 'cent' => 5000), $arrZahlen[Empfaenger::OFFEN]);
		self::assertSame(3, $arrZahlen[Empfaenger::UEBERSPRUNGEN]['anzahl']);
		self::assertSame('5|12500', Empfaenger::stand($arrListe));
	}

	/**
	 * Der Stand ändert sich beim Versand nicht, wohl aber, wenn eine Rechnung dazukommt.
	 *
	 * @return void
	 */
	public function testStandBleibtBeimVersand(): void
	{
		$arrZeilen = array(self::spieler(1), self::spieler(2));
		$arrRechnungen = array(1 => array('cent' => 2500, 'anzahl' => 1), 2 => array('cent' => 2500, 'anzahl' => 1));

		$strVorher = Empfaenger::stand(Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(), Empfaenger::BEITRAG_OHNE, 2027, 0));
		$strNachher = Empfaenger::stand(Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(1 => true), Empfaenger::BEITRAG_OHNE, 2027, 0));
		self::assertSame($strVorher, $strNachher);

		$arrRechnungen[2]['cent'] = 1250;
		self::assertNotSame($strVorher, Empfaenger::stand(Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(1 => true), Empfaenger::BEITRAG_OHNE, 2027, 0)));
	}

	/**
	 * Bei Text 1 meldet die Liste, was die Lastschrift verhindern oder verändern würde.
	 *
	 * @return void
	 */
	public function testLastschriftHinweise(): void
	{
		$arrZeilen = array
		(
			self::spieler(1, array('sepaBeitrag' => '1', 'saldoCent' => -2500)),
			self::spieler(2, array('sepaBeitrag' => '1', 'iban' => 'DE00123', 'sepaBeitragDatum' => 0, 'saldoCent' => -2500)),
			self::spieler(3, array('sepaBeitrag' => '1', 'saldoCent' => -4000, 'sepaBeitragDatum' => self::EINZUG + 86400)),
			self::spieler(4, array('sepaBeitrag' => '1', 'memberId' => '', 'saldoCent' => -2500)),
		);
		$arrRechnungen = array_fill_keys(range(1, 4), array('cent' => 2500, 'anzahl' => 1));
		$arrListe = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(), Empfaenger::BEITRAG_SEPA, 2027, self::EINZUG);

		self::assertSame(array(), $arrListe[0]['hinweise']);
		self::assertSame(array('IBAN ungültig', 'kein Datum der Mandatsunterschrift eingetragen'), $arrListe[1]['hinweise']);
		self::assertCount(2, $arrListe[2]['hinweise']);
		self::assertSame('Mandat erst nach dem Einzugsdatum unterschrieben', $arrListe[2]['hinweise'][0]);
		self::assertStringContainsString('-40,00 Euro', $arrListe[2]['hinweise'][1]);
		self::assertSame(array('keine gültige Mitgliedsnummer, daher keine Mandatsreferenz'), $arrListe[3]['hinweise']);
	}

	/**
	 * Die Werte für ein Schreiben: Mandatsreferenz wie in der Lastschriftdatei.
	 *
	 * @return void
	 */
	public function testWerte(): void
	{
		$arrEintrag = array('spieler' => self::spieler(1, array('anrede' => 'Herr')), 'beitragCent' => 1250);
		$arrWerte = Platzhalter::werte($arrEintrag, array('beitragsjahr' => 2027, 'einzugsdatum' => self::EINZUG), array('glaeubigerId' => 'DE98ZZZ09999999999', 'absenderblock' => 'Vorstand'));

		self::assertSame('Sehr geehrter Herr Erfunden1', $arrWerte['anrede']);
		self::assertSame('90001', $arrWerte['mitgliedsnummer']);
		self::assertSame('BDF-90001', $arrWerte['mandatsreferenz']);
		self::assertSame('12,50', $arrWerte['beitrag']);
		self::assertSame('2027', $arrWerte['beitragsjahr']);
		self::assertSame('31. Januar 2027', $arrWerte['einzugsdatum']);
		self::assertSame('DE98ZZZ09999999999', $arrWerte['glaeubiger_id']);
	}

	/**
	 * Die Postliste nennt Name, Anschrift, Nummer, Beitrag und Mandat; Beispiel ist der erste offene.
	 *
	 * @return void
	 */
	public function testPostlisteUndBeispiel(): void
	{
		$arrZeilen = array(self::spieler(1, array('email1' => '')), self::spieler(2, array('death' => '1')), self::spieler(3));
		$arrRechnungen = array_fill_keys(range(1, 3), array('cent' => 2500, 'anzahl' => 1));
		$arrListe = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(), Empfaenger::BEITRAG_OHNE, 2027, 0);

		$strHtml = Versand::postliste($arrListe);
		self::assertStringContainsString('Ohne E-Mail-Adresse (1)', $strHtml);
		self::assertStringContainsString('<td>Erfunden1, Testa</td><td>Musterweg 1, 99999 Musterstadt</td><td>90001</td><td align="right">25,00 Euro</td><td>nein</td>', $strHtml);
		self::assertSame('', Versand::postliste(array()));
		self::assertSame(3, (int) Versand::beispiel($arrListe)['spieler']['id']);
		self::assertSame('Musterweg 1, c/o Muster, 99999 Musterstadt', Versand::anschrift(array('strasse' => 'Musterweg 1', 'adresszusatz' => 'c/o Muster', 'plz' => '99999', 'ort' => 'Musterstadt')));
	}

	/**
	 * Wer die erste Beitragsrechnung (Text 7) des Jahres schon bekommen hat,
	 * bekommt nicht noch Text 1 oder 2 — es wäre dieselbe Rechnung ein zweites Mal.
	 *
	 * Ein schon verschicktes Schreiben derselben Vorlage geht vor: Es bleibt als
	 * versendet stehen.
	 *
	 * @return void
	 */
	public function testErsteRechnungWirdUebersprungen(): void
	{
		$arrZeilen = array(self::spieler(1), self::spieler(2), self::spieler(3));
		$arrRechnungen = array_fill_keys(range(1, 3), array('cent' => 1250, 'anzahl' => 1));
		$arrListe = Empfaenger::einordnen($arrZeilen, $arrRechnungen, array(3 => true), Empfaenger::BEITRAG_OHNE, 2027, 0, array(2 => true, 3 => true));

		self::assertSame(Empfaenger::OFFEN, $arrListe[0]['status']);
		self::assertSame(Empfaenger::UEBERSPRUNGEN, $arrListe[1]['status']);
		self::assertSame('hat die erste Beitragsrechnung 2027 (Text 7) schon bekommen', $arrListe[1]['grund']);
		self::assertSame(Empfaenger::VERSENDET, $arrListe[2]['status']);
	}

	/**
	 * Text 7 und die Wegbeschreibung ICCF verschickt Contao selbst; sie haben
	 * keine Empfängerliste, aber ein erfundenes Beispiel für Vorschau und Test.
	 *
	 * @return void
	 */
	public function testAutomatischeSchreiben(): void
	{
		self::assertTrue(Empfaenger::automatisch(Empfaenger::ERSTE));
		self::assertTrue(Empfaenger::automatisch(Empfaenger::ICCF));
		self::assertFalse(Empfaenger::automatisch(Empfaenger::BEITRAG_SEPA));
		self::assertArrayHasKey(Empfaenger::ERSTE, Empfaenger::REGELN);
		self::assertSame(array(), Empfaenger::lies(array('regel' => Empfaenger::ERSTE, 'beitragsjahr' => 2027)));

		self::assertNull(Empfaenger::muster(array('regel' => Empfaenger::BEITRAG_OHNE, 'beitragsjahr' => 2027)));

		$arrMuster = Empfaenger::muster(array('regel' => Empfaenger::ERSTE, 'beitragsjahr' => 2027));
		self::assertNotNull($arrMuster);
		self::assertSame(1250, $arrMuster['beitragCent'], 'Beitritt zum 1. Juli: halber Beitrag.');
		self::assertSame('B-2027-12345', $arrMuster['rechnung']['nummer']);
		self::assertStringContainsString('erfunden', $arrMuster['name']);
	}

	/**
	 * Rechnungsnummer, Rechnungs- und Beitrittsdatum für Text 7.
	 *
	 * Ohne Angaben zur Rechnung bildet Platzhalter die Nummer aus Jahr und
	 * Mitgliedsnummer und das Beitrittsdatum aus dem Beginn der Mitgliedschaft.
	 *
	 * @return void
	 */
	public function testRechnungsangaben(): void
	{
		self::assertSame('B-2027-12345', Beitragsrechnung::nummer(2027, ' 12345 '));

		$arrVorlage = array('beitragsjahr' => 2027, 'einzugsdatum' => 0);
		$arrEintrag = array
		(
			'spieler'     => self::spieler(1, array('beginn' => 20270701)),
			'beitragCent' => 1250,
			'rechnung'    => array('nummer' => 'B-2027-90001', 'datum' => mktime(12, 0, 0, 6, 25, 2027), 'beitritt' => mktime(0, 0, 0, 7, 1, 2027)),
		);
		$arrWerte = Platzhalter::werte($arrEintrag, $arrVorlage, array());
		self::assertSame('B-2027-90001', $arrWerte['rechnungsnummer']);
		self::assertSame('25. Juni 2027', $arrWerte['rechnungsdatum']);
		self::assertSame('1. Juli 2027', $arrWerte['beitrittsdatum']);

		unset($arrEintrag['rechnung']);
		$arrWerte = Platzhalter::werte($arrEintrag, $arrVorlage, array());
		self::assertSame('B-2027-90001', $arrWerte['rechnungsnummer']);
		self::assertSame('1. Juli 2027', $arrWerte['beitrittsdatum']);

		foreach (array('rechnungsnummer', 'rechnungsdatum', 'beitrittsdatum') as $strName)
		{
			self::assertArrayHasKey($strName, Platzhalter::NAMEN);
		}
	}

	/**
	 * Baut einen erfundenen Spieler mit laufender Mitgliedschaft.
	 *
	 * @param int                  $intId      ID und Unterscheidungsmerkmal im Namen
	 * @param array<string, mixed> $arrAnders  Abweichende Spalten
	 *
	 * @return array<string, mixed> Die Zeile, wie Empfaenger::lies() sie liefert
	 */
	private static function spieler(int $intId, array $arrAnders = array()): array
	{
		return array_merge(array
		(
			'id'               => (string) $intId,
			'memberId'         => (string) (90000 + $intId),
			'titel'            => '',
			'anrede'           => '',
			'sex'              => '',
			'vorname'          => 'Testa',
			'nachname'         => 'Erfunden'.$intId,
			'strasse'          => 'Musterweg 1',
			'adresszusatz'     => '',
			'plz'              => '99999',
			'ort'              => 'Musterstadt',
			'email1'           => 'test'.$intId.'@example.org',
			'email2'           => '',
			'sepaBeitrag'      => '',
			'sepaBeitragDatum' => 1704067200,
			'iban'             => self::IBAN,
			'death'            => '',
			'archived'         => '',
			'patron'           => '',
			'honor_member'     => '',
			'honor_president'  => '',
			'beginn'           => 20100101,
			'ende'             => 0,
		), $arrAnders);
	}
}
