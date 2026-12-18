<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Contao\Database;
use Contao\Validator;
use Schachbulle\ContaoFernschachBundle\Classes\Aufnahme;
use Schachbulle\ContaoFernschachBundle\Classes\Helper;
use Schachbulle\ContaoFernschachBundle\Classes\Sepa\Zeichen;

/**
 * Ermittelt, wer ein Serienschreiben bekommt.
 *
 * Grundlage ist die Beitragsrechnung des Jahres (@see Beitragsrechnung): Nur
 * wer eine hat, bekommt Text 1 oder 2, und zwar mit genau diesem Betrag. So
 * stimmen Schreiben und Kontostand im internen Bereich überein — deshalb liest
 * der Präsident die Sollstellung per CSV ein, bevor er versendet.
 *
 * Jeder Kandidat landet in genau einem Zustand:
 * - OFFEN: bekommt das Schreiben beim nächsten Versand;
 * - VERSENDET: hat es laut Protokoll schon bekommen, ein zweiter Versand
 *   überspringt ihn;
 * - FEHLER: der Versand an ihn schlug fehl; er wird nicht von selbst erneut
 *   versucht, damit eine kaputte Adresse nicht jeden Durchlauf blockiert;
 * - OHNE_EMAIL: keine gültige Adresse, er kommt auf die Liste für den
 *   Postversand;
 * - UEBERSPRUNGEN: bekommt nichts, mit Grund (verstorben, archiviert,
 *   beitragsfrei, keine Mitgliedschaft im Beitragsjahr).
 *
 * Hinweise ändern den Zustand nicht, sie zeigen nur, was vor dem Einzug noch
 * zu klären ist — etwa eine ungültige IBAN bei Text 1.
 */
final class Empfaenger
{
	/**
	 * Text 1: Beitragsrechnung des Jahres und SEPA-Mandat Beitrag.
	 */
	public const BEITRAG_SEPA = 'beitrag_sepa';

	/**
	 * Text 2: Beitragsrechnung des Jahres, kein SEPA-Mandat Beitrag.
	 */
	public const BEITRAG_OHNE = 'beitrag_ohne';

	/**
	 * Text 7: erste Beitragsrechnung eines neuen Mitglieds, automatisch bei der Aufnahme.
	 */
	public const ERSTE = 'erste_rechnung';

	/**
	 * Wegbeschreibung ICCF, automatisch bei der Aufnahme, wenn keine ICCF-ID angegeben ist.
	 */
	public const ICCF = 'iccf';

	/**
	 * Die Empfängerregeln mit ihrer Beschreibung für die Auswahl in der Vorlage.
	 */
	public const REGELN = array
	(
		self::BEITRAG_SEPA => 'Beitrag mit SEPA-Mandat (Text 1): alle mit Beitragsrechnung des Jahres und SEPA-Mandat Beitrag',
		self::BEITRAG_OHNE => 'Beitrag ohne SEPA-Mandat (Text 2): alle mit Beitragsrechnung des Jahres ohne SEPA-Mandat Beitrag',
		self::ERSTE        => 'Erste Beitragsrechnung (Text 7): automatisch bei der Aufnahme eines neuen Mitglieds',
		self::ICCF         => 'Wegbeschreibung ICCF: automatisch bei der Aufnahme, wenn keine ICCF-ID angegeben ist',
	);

	/**
	 * Regeln, deren Schreiben Contao selbst verschickt, je an ein Mitglied; ohne Serienversand.
	 */
	public const AUTOMATISCH = array(self::ERSTE, self::ICCF);

	public const OFFEN = 'offen';
	public const VERSENDET = 'versendet';
	public const FEHLER = 'fehler';
	public const OHNE_EMAIL = 'ohne_email';
	public const UEBERSPRUNGEN = 'uebersprungen';

	/**
	 * Liest die Kandidaten einer Vorlage aus der Datenbank und ordnet sie ein.
	 *
	 * Bei Text 1 kommt der Stand des Beitragskontos zum Einzugsdatum dazu
	 * (ohne Einzugsdatum: heute). Weicht er vom Rechnungsbetrag ab (alte
	 * Schulden, Guthaben), zieht die Lastschrift nach Saldo einen anderen
	 * Betrag ein, als das Schreiben ankündigt.
	 *
	 * @param array<string, mixed> $arrVorlage Die Vorlage mit id, regel, beitragsjahr und einzugsdatum
	 *
	 * @return array<int, array<string, mixed>> Wie einordnen(); leer, wenn es
	 *         für das Jahr keine Beitragsrechnungen gibt
	 */
	public static function lies(array $arrVorlage): array
	{
		// Automatische Schreiben gehen einzeln bei der Aufnahme hinaus, nicht als Serie
		if (self::automatisch((string) $arrVorlage['regel']))
		{
			return array();
		}

		$intJahr = (int) $arrVorlage['beitragsjahr'];
		$arrRechnungen = Beitragsrechnung::betraege($intJahr);

		if (!$arrRechnungen)
		{
			return array();
		}

		$objDb = Database::getInstance();
		$arrIds = array_map('intval', array_keys($arrRechnungen));
		$arrZeilen = $objDb->execute("SELECT id, memberId, titel, anrede, sex, vorname, nachname, strasse, adresszusatz, plz, ort, email1, email2, sepaBeitrag, sepaBeitragDatum, iban, memberships, death, archived, patron, honor_member, honor_president FROM tl_fernschach_spieler WHERE id IN (".implode(',', $arrIds).") ORDER BY nachname, vorname, id")->fetchAllAssoc();

		// Protokoll dieser Vorlage: je Spieler, ob schon verschickt oder gescheitert
		$arrProtokoll = array();

		foreach ($objDb->prepare("SELECT pid, sent_state FROM tl_fernschach_spieler_mails WHERE schreiben = ?")->execute((int) $arrVorlage['id'])->fetchAllAssoc() as $arrMail)
		{
			$intPid = (int) $arrMail['pid'];
			$arrProtokoll[$intPid] = ($arrProtokoll[$intPid] ?? false) || '1' === (string) $arrMail['sent_state'];
		}

		// Wer die erste Beitragsrechnung (Text 7) für dieses Jahr schon bekommen hat,
		// bekommt nicht noch Text 1 oder 2: Es ist dieselbe Rechnung
		$arrErste = array();

		foreach ($objDb->prepare("SELECT DISTINCT m.pid FROM tl_fernschach_spieler_mails m JOIN tl_fernschach_schreiben s ON s.id = m.schreiben WHERE s.regel = ? AND s.beitragsjahr = ? AND m.sent_state = '1'")->execute(self::ERSTE, $intJahr)->fetchEach('pid') as $intPid)
		{
			$arrErste[(int) $intPid] = true;
		}

		foreach ($arrZeilen as $i => $arrZeile)
		{
			$arrZeilen[$i]['beginn'] = (int) Helper::Mitgliedschaft($arrZeile['memberships'], 1);
			$arrZeilen[$i]['ende'] = (int) Helper::Mitgliedschaft($arrZeile['memberships'], 2);

			if (self::BEITRAG_SEPA === $arrVorlage['regel'] && '1' === (string) $arrZeile['sepaBeitrag'])
			{
				// Saldo zum Einzugstag, wie ihn der SEPA-Export mit diesem Stichtag sieht:
				// Die Sollstellung ist auf den 1. Januar datiert und stünde an einem
				// Dezembertag noch nicht im Saldo. Ohne Sitzung, damit die Filter der
				// Buchungsansicht nicht gelten.
				$intStichtag = (int) $arrVorlage['einzugsdatum'] ?: time();
				$arrSalden = Helper::getSaldo($arrZeile['id'], 'beitrag', date('d.m.Y', $intStichtag), false);
				$arrZeilen[$i]['saldoCent'] = (int) round((float) ($arrSalden ? end($arrSalden) : 0) * 100);
			}
		}

		return self::einordnen($arrZeilen, $arrRechnungen, $arrProtokoll, (string) $arrVorlage['regel'], $intJahr, (int) $arrVorlage['einzugsdatum'], $arrErste);
	}

	/**
	 * Prüft, ob Contao die Schreiben einer Regel selbst verschickt.
	 *
	 * @param string $strRegel Die Regel der Vorlage
	 *
	 * @return bool true für Text 7 und die Wegbeschreibung ICCF
	 */
	public static function automatisch(string $strRegel): bool
	{
		return \in_array($strRegel, self::AUTOMATISCH, true);
	}

	/**
	 * Liefert ein erfundenes Mitglied, an dem sich ein automatisches Schreiben zeigen lässt.
	 *
	 * Für Vorschau und Test-E-Mail: Automatische Schreiben haben keine
	 * Empfängerliste. Die Daten sind ausgedacht — Beitritt zum 1. Juli des
	 * Beitragsjahres, also mit halbem Beitrag.
	 *
	 * @param array<string, mixed> $arrVorlage Die Vorlage (regel, beitragsjahr)
	 *
	 * @return array<string, mixed>|null Ein Eintrag wie aus einordnen(), dazu rechnung;
	 *                                   null bei Regeln mit Empfängerliste
	 */
	public static function muster(array $arrVorlage): ?array
	{
		if (!self::automatisch((string) ($arrVorlage['regel'] ?? '')))
		{
			return null;
		}

		$intJahr = (int) ($arrVorlage['beitragsjahr'] ?? 0) ?: (int) date('Y');
		$intBeitritt = mktime(0, 0, 0, 7, 1, $intJahr);

		return array
		(
			'spieler'     => array('id' => 0, 'memberId' => '12345', 'anrede' => 'Frau', 'titel' => '', 'sex' => 'w', 'vorname' => 'Erika', 'nachname' => 'Mustermann', 'strasse' => 'Musterweg 1', 'adresszusatz' => '', 'plz' => '12345', 'ort' => 'Musterstadt', 'beginn' => $intJahr * 10000 + 701),
			'name'        => 'Mustermann, Erika (erfundenes Beispiel)',
			'email'       => '',
			'sepa'        => true,
			'beitragCent' => (int) round(Aufnahme::jahresbeitraege()['erwachsen'] / 2),
			'status'      => self::OFFEN,
			'grund'       => '',
			'hinweise'    => array(),
			'rechnung'    => array('nummer' => Beitragsrechnung::nummer($intJahr, '12345'), 'datum' => time(), 'beitritt' => $intBeitritt),
		);
	}

	/**
	 * Ordnet die Kandidaten nach der Regel der Vorlage ein.
	 *
	 * Reine Funktion ohne Datenbank, damit sich alle Regeln testen lassen.
	 *
	 * @param array<int, array<string, mixed>> $arrZeilen     Spieler mit den Spalten aus lies(),
	 *                                                        dazu beginn/ende der Mitgliedschaft
	 *                                                        (JJJJMMTT, 0 = keine) und bei Text 1 saldoCent
	 * @param array<int, array{cent: int, anzahl: int}> $arrRechnungen Beitragsrechnungen je Spieler-ID
	 * @param array<int, bool>                 $arrProtokoll  Je Spieler-ID: true = schon verschickt,
	 *                                                        false = Versand gescheitert; fehlt = noch nichts
	 * @param string                           $strRegel      BEITRAG_SEPA oder BEITRAG_OHNE
	 * @param int                              $intJahr       Das Beitragsjahr
	 * @param int                              $intEinzug     Einzugsdatum als Zeitstempel; 0 = keins
	 * @param array<int, bool>                 $arrErste      Je Spieler-ID true, wenn er die erste
	 *                                                        Beitragsrechnung (Text 7) des Jahres schon
	 *                                                        bekommen hat; er wird übersprungen
	 *
	 * @return array<int, array<string, mixed>> Je Kandidat: spieler (die Zeile), name,
	 *         email, sepa, beitragCent, status, grund (bei UEBERSPRUNGEN) und hinweise
	 *         (Liste von Texten). Spieler, die nach der Regel gar nicht in Frage
	 *         kommen (Text 1 ohne Mandat, Text 2 mit), fehlen ganz
	 */
	public static function einordnen(array $arrZeilen, array $arrRechnungen, array $arrProtokoll, string $strRegel, int $intJahr, int $intEinzug, array $arrErste = array()): array
	{
		$arrListe = array();
		$intJahresbeginn = $intJahr * 10000 + 101;
		$intJahresende = $intJahr * 10000 + 1231;

		foreach ($arrZeilen as $arrZeile)
		{
			$intId = (int) $arrZeile['id'];
			$blnSepa = '1' === (string) ($arrZeile['sepaBeitrag'] ?? '');

			if ((self::BEITRAG_SEPA === $strRegel) !== $blnSepa || !isset($arrRechnungen[$intId]))
			{
				continue;
			}

			$arrEintrag = array
			(
				'spieler'     => $arrZeile,
				'name'        => trim(trim((string) $arrZeile['nachname']).', '.trim((string) $arrZeile['vorname']), ', '),
				'email'       => self::adresse($arrZeile),
				'sepa'        => $blnSepa,
				'beitragCent' => $arrRechnungen[$intId]['cent'],
				'status'      => self::OFFEN,
				'grund'       => '',
				'hinweise'    => array(),
			);

			if ($arrRechnungen[$intId]['anzahl'] > 1)
			{
				$arrEintrag['hinweise'][] = $arrRechnungen[$intId]['anzahl'].' Beitragsrechnungen '.$intJahr.' gebucht, das Schreiben nennt die Summe';
			}

			$strGrund = self::ausschluss($arrZeile, $intJahresbeginn, $intJahresende);

			if ('' !== $strGrund)
			{
				$arrEintrag['status'] = self::UEBERSPRUNGEN;
				$arrEintrag['grund'] = $strGrund;
			}
			elseif (isset($arrProtokoll[$intId]))
			{
				$arrEintrag['status'] = $arrProtokoll[$intId] ? self::VERSENDET : self::FEHLER;
			}
			elseif (isset($arrErste[$intId]))
			{
				$arrEintrag['status'] = self::UEBERSPRUNGEN;
				$arrEintrag['grund'] = 'hat die erste Beitragsrechnung '.$intJahr.' (Text 7) schon bekommen';
			}
			elseif ('' === $arrEintrag['email'])
			{
				$arrEintrag['status'] = self::OHNE_EMAIL;
			}

			if ($blnSepa && self::UEBERSPRUNGEN !== $arrEintrag['status'])
			{
				$arrEintrag['hinweise'] = array_merge($arrEintrag['hinweise'], self::lastschriftHinweise($arrZeile, $arrEintrag['beitragCent'], $intEinzug));
			}

			$arrListe[] = $arrEintrag;
		}

		return $arrListe;
	}

	/**
	 * Zählt die Kandidaten je Zustand und summiert ihre Beiträge.
	 *
	 * @param array<int, array<string, mixed>> $arrListe Ergebnis von einordnen()
	 *
	 * @return array<string, array{anzahl: int, cent: int}> Je Zustand, dazu
	 *         „gesamt“ über alle außer UEBERSPRUNGEN — das ist der Stand, den die
	 *         Test-E-Mail meldet und der Präsident mit der Lastschriftdatei vergleicht
	 */
	public static function zaehle(array $arrListe): array
	{
		$arrZahlen = array();

		foreach (array(self::OFFEN, self::VERSENDET, self::FEHLER, self::OHNE_EMAIL, self::UEBERSPRUNGEN, 'gesamt') as $strZustand)
		{
			$arrZahlen[$strZustand] = array('anzahl' => 0, 'cent' => 0);
		}

		foreach ($arrListe as $arrEintrag)
		{
			$arrZahlen[$arrEintrag['status']]['anzahl']++;
			$arrZahlen[$arrEintrag['status']]['cent'] += $arrEintrag['beitragCent'];

			if (self::UEBERSPRUNGEN !== $arrEintrag['status'])
			{
				$arrZahlen['gesamt']['anzahl']++;
				$arrZahlen['gesamt']['cent'] += $arrEintrag['beitragCent'];
			}
		}

		return $arrZahlen;
	}

	/**
	 * Fasst den Stand für die Freigabe in einer Kennung zusammen.
	 *
	 * Ändert sich nach der Test-E-Mail die Empfängerliste — etwa weil die
	 * Sollstellung danach noch einmal eingelesen wurde —, stimmt die Meldung
	 * an den Präsidenten nicht mehr, und die Freigabe verfällt.
	 *
	 * @param array<int, array<string, mixed>> $arrListe Ergebnis von einordnen()
	 *
	 * @return string Etwa „312|780000“: Anzahl und Summe in Cent ohne die Übersprungenen
	 */
	public static function stand(array $arrListe): string
	{
		$arrGesamt = self::zaehle($arrListe)['gesamt'];

		return $arrGesamt['anzahl'].'|'.$arrGesamt['cent'];
	}

	/**
	 * Wählt die Adresse für das Schreiben.
	 *
	 * @param array<string, mixed> $arrZeile Spieler mit email1 und email2
	 *
	 * @return string Die erste gültige der beiden Adressen; leer, wenn keine taugt
	 */
	private static function adresse(array $arrZeile): string
	{
		foreach (array('email1', 'email2') as $strFeld)
		{
			$strAdresse = trim((string) ($arrZeile[$strFeld] ?? ''));

			// isEmail() liefert in Contao 4.13 eine Zahl (preg_match), daher der Vergleich
			if ('' !== $strAdresse && Validator::isEmail($strAdresse) == true)
			{
				return $strAdresse;
			}
		}

		return '';
	}

	/**
	 * Prüft, ob ein Kandidat trotz Beitragsrechnung kein Schreiben bekommt.
	 *
	 * Wer beitragsfrei ist, sollte gar keine Rechnung haben; steht doch eine
	 * im Konto, soll der Präsident das sehen statt eines Schreibens an ein
	 * Ehrenmitglied.
	 *
	 * @param array<string, mixed> $arrZeile        Der Spieler
	 * @param int                  $intJahresbeginn 1. Januar des Beitragsjahres als JJJJMMTT
	 * @param int                  $intJahresende   31. Dezember des Beitragsjahres als JJJJMMTT
	 *
	 * @return string Der Grund; leer, wenn nichts dagegen spricht
	 */
	private static function ausschluss(array $arrZeile, int $intJahresbeginn, int $intJahresende): string
	{
		if ('1' === (string) ($arrZeile['death'] ?? ''))
		{
			return 'verstorben';
		}

		if ('1' === (string) ($arrZeile['archived'] ?? ''))
		{
			return 'archiviert';
		}

		$arrFrei = array_filter(array
		(
			'Gönner'        => '1' === (string) ($arrZeile['patron'] ?? ''),
			'Ehrenmitglied' => '1' === (string) ($arrZeile['honor_member'] ?? ''),
			'Ehrenpräsident' => '1' === (string) ($arrZeile['honor_president'] ?? ''),
		));

		if ($arrFrei)
		{
			return 'beitragsfrei ('.implode(', ', array_keys($arrFrei)).'), hat aber eine Beitragsrechnung';
		}

		$intBeginn = (int) ($arrZeile['beginn'] ?? 0);
		$intEnde = (int) ($arrZeile['ende'] ?? 0);

		if (0 === $intBeginn)
		{
			return 'keine Mitgliedschaft eingetragen';
		}

		if ($intBeginn > $intJahresende || (0 !== $intEnde && $intEnde < $intJahresbeginn))
		{
			return 'keine Mitgliedschaft im Beitragsjahr';
		}

		return '';
	}

	/**
	 * Sucht, was bei Text 1 vor dem Einzug noch zu klären ist.
	 *
	 * Das Schreiben kündigt eine Lastschrift an. Kann die Lastschriftdatei das
	 * Mitglied nicht einziehen oder zieht sie einen anderen Betrag ein, soll
	 * der Präsident das vor dem Versand wissen.
	 *
	 * @param array<string, mixed> $arrZeile    Der Spieler mit memberId, iban, sepaBeitragDatum und saldoCent
	 * @param int                  $intBeitrag  Betrag der Beitragsrechnung in Cent
	 * @param int                  $intEinzug   Einzugsdatum als Zeitstempel; 0 = keins
	 *
	 * @return array<int, string> Die Hinweise; leer, wenn alles passt
	 */
	private static function lastschriftHinweise(array $arrZeile, int $intBeitrag, int $intEinzug): array
	{
		$arrHinweise = array();

		if ('' === Zeichen::mandatsreferenz(trim((string) ($arrZeile['memberId'] ?? ''))))
		{
			$arrHinweise[] = 'keine gültige Mitgliedsnummer, daher keine Mandatsreferenz';
		}

		$strIban = Zeichen::iban((string) ($arrZeile['iban'] ?? ''));

		if (!Zeichen::ibanGueltig($strIban))
		{
			$arrHinweise[] = '' === $strIban ? 'keine IBAN eingetragen' : 'IBAN ungültig';
		}

		$intMandat = (int) ($arrZeile['sepaBeitragDatum'] ?? 0);

		if ($intMandat <= 0)
		{
			$arrHinweise[] = 'kein Datum der Mandatsunterschrift eingetragen';
		}
		elseif ($intEinzug > 0 && $intMandat > $intEinzug)
		{
			$arrHinweise[] = 'Mandat erst nach dem Einzugsdatum unterschrieben';
		}

		if (isset($arrZeile['saldoCent']) && -$intBeitrag !== (int) $arrZeile['saldoCent'])
		{
			$arrHinweise[] = 'Beitragskonto steht auf '.Platzhalter::euro((int) $arrZeile['saldoCent']).' Euro; die Lastschrift nach Saldo zieht einen anderen Betrag ein als angekündigt';
		}

		return $arrHinweise;
	}
}
