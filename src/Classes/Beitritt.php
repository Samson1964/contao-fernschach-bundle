<?php

namespace Schachbulle\ContaoFernschachBundle\Classes;

use Contao\Config;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Database;
use Contao\Email;
use Contao\StringUtil;

/**
 * Die Beitrittserklärung zum BdF.
 *
 * Bis Version 2.12.0 war die Beitrittserklärung ein von Hand gebautes
 * Contao-Formular; das Bundle hat sich über den Hook processFormData nur die
 * abgeschickten Werte abgeholt (@see \Schachbulle\ContaoFernschachBundle\EventListener\Beitrittsformularpuefung).
 * Wer die Erweiterung neu installierte, musste das Formular mit seinen
 * neunzehn Feldern erst nachbauen, und ein umbenanntes Feld fiel niemandem auf
 * — der Datensatz entstand trotzdem, nur eben ohne diesen Wert.
 *
 * Hier steht deshalb alles beisammen: Welche Felder es gibt, was davon Pflicht
 * ist, wie geprüft wird, was in die Datenbank kommt und wer benachrichtigt
 * wird. Das Frontend-Modul @see \Schachbulle\ContaoFernschachBundle\Modules\Beitrittserklaerung
 * bringt nur noch die Ausgabe dazu.
 */
class Beitritt
{
	/**
	 * Beschreibt die Felder der Beitrittserklärung.
	 *
	 * Die Reihenfolge ist die Reihenfolge im Formular. Aus dieser einen Liste
	 * entstehen die Ausgabe, die Prüfung und der Text für die E-Mails — ein
	 * neues Feld ist damit an einer Stelle nachzutragen statt an vieren.
	 *
	 * Bedeutung der Schlüssel:
	 * - label:    Beschriftung im Formular und in den E-Mails
	 * - typ:      text, tel, email, textarea, radio, select, checkbox
	 * - pflicht:  true, wenn ohne diesen Wert nicht abgeschickt werden kann
	 * - spalte:   Zielspalte in tl_fernschach_spieler; fehlt sie, wandert der
	 *             Wert in den Fließtext des Feldes info_beitritt
	 * - hinweis:  Erklärung unter dem Feld
	 * - info:     kurze Beschriftung für Fließtext und Nachricht an den Schatzmeister,
	 *             wenn label zu lang ist (die vier Häkchen) oder abweichen muss
	 * - minderjaehrig: Feld gilt nur für Minderjährige; Pflicht ist es dann,
	 *             wenn das Geburtsdatum unter 18 Jahre ergibt. Das Formular
	 *             blendet es bei Volljährigen aus
	 *
	 * Seit Etappe 3 (Version 2.22.0) nach den Vorgaben des Präsidenten: Antrag
	 * statt Beitrittserklärung, E-Mail als Pflichtfeld, ICCF-ID, Beitragsart,
	 * gesetzlicher Vertreter und vier Häkchen. Die frühere Mitgliedsnummer geht
	 * nicht mehr in die Spalte memberId: Sie ist ungeprüft, und eine Nummer
	 * vergibt erst der Vorstand (@see Aufnahme).
	 *
	 * @return array<string, array<string, mixed>> Feldname => Beschreibung
	 */
	public static function felder()
	{
		$arrBeitraege = Aufnahme::jahresbeitraege();

		return array
		(
			'vorname'             => array('label' => 'Vorname', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'vorname', 'maxlaenge' => 64),
			'nachname'            => array('label' => 'Nachname', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'nachname', 'maxlaenge' => 64),
			'strasse'             => array('label' => 'Straße/Nr.', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'strasse', 'maxlaenge' => 64),
			'plz'                 => array('label' => 'PLZ', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'plz', 'maxlaenge' => 10),
			'ort'                 => array('label' => 'Wohnort', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'ort', 'maxlaenge' => 64),
			'geburtstag'          => array('label' => 'Geburtsdatum', 'typ' => 'text', 'pflicht' => true, 'spalte' => 'birthday', 'hinweis' => 'TT.MM.JJJJ', 'maxlaenge' => 10),
			'staat'               => array('label' => 'Staatsangehörigkeit', 'typ' => 'text', 'pflicht' => true, 'maxlaenge' => 64),
			'telefon'             => array('label' => 'Telefon', 'typ' => 'tel', 'pflicht' => false, 'spalte' => 'telefon1', 'maxlaenge' => 64),
			'email'               => array('label' => 'E-Mail', 'typ' => 'email', 'pflicht' => true, 'spalte' => 'email1', 'hinweis' => 'Über diese Adresse läuft der Schriftwechsel mit dem BdF, auch das SEPA-Mandat und der Zugang zum internen Bereich', 'maxlaenge' => 128),
			'bdf_mitglied'        => array('label' => 'Bereits BdF-Mitglied gewesen?', 'typ' => 'radio', 'pflicht' => true, 'optionen' => array('Ja' => 'Ja', 'Nein' => 'Nein')),
			'mitgliedsnummer'     => array('label' => 'Wenn ja, Mitgliedsnummer', 'info' => 'Frühere Mitgliedsnummer', 'typ' => 'text', 'pflicht' => false, 'maxlaenge' => 10),
			'iccf'                => array('info' => 'ICCF-ID', 'label' => 'ICCF-ID, falls vorhanden', 'typ' => 'text', 'pflicht' => false, 'spalte' => 'memberInternationalId', 'hinweis' => 'Ohne ICCF-ID schicken wir Ihnen nach der Aufnahme eine Anleitung, wie Sie eine bekommen', 'maxlaenge' => 10),
			'fernschach_erfolge'  => array('label' => 'Bisherige Erfolge im Fernschach', 'typ' => 'textarea', 'pflicht' => false),
			'nahschach_erfolge'   => array('label' => 'Bisherige Erfolge im Nahschach', 'typ' => 'textarea', 'pflicht' => false),
			'elo'                 => array('label' => 'Nahschach-Elo', 'typ' => 'text', 'pflicht' => false, 'maxlaenge' => 4),
			'dwz'                 => array('label' => 'Nahschach-DWZ', 'typ' => 'text', 'pflicht' => false, 'maxlaenge' => 4),
			'beitrittsmonat'      => array('label' => 'Beitritt zum 1. des Monats', 'typ' => 'select', 'pflicht' => true),
			'beitrag'             => array('info' => 'Beitrag', 'label' => 'Beitrag', 'typ' => 'radio', 'pflicht' => true, 'spalte' => 'antragBeitrag', 'optionen' => array('erwachsen' => 'Erwachsene: '.Schreiben\Platzhalter::euro($arrBeitraege['erwachsen']).' Euro im Jahr', 'ermaessigt' => 'Jugendliche und Auszubildende: '.Schreiben\Platzhalter::euro($arrBeitraege['ermaessigt']).' Euro im Jahr'), 'hinweis' => 'Bei Beitritt nach dem 30.06. gilt für das erste Jahr der halbe Beitrag.'),
			'vertreter'           => array('info' => 'Gesetzlicher Vertreter', 'label' => 'Name des gesetzlichen Vertreters (nur bei Minderjährigen)', 'typ' => 'text', 'pflicht' => false, 'minderjaehrig' => true, 'spalte' => 'antragVertreter', 'maxlaenge' => 128),
			'aufnahme'            => array('info' => 'Aufnahme beantragt, Satzung und Beitragsordnung zur Kenntnis genommen', 'label' => 'Hiermit beantrage ich die Aufnahme in den Deutschen Fernschachbund e. V. (BdF). Satzung und Beitragsordnung habe ich zur Kenntnis genommen.', 'typ' => 'checkbox', 'pflicht' => true),
			'lastschrift'         => array('info' => 'Beitragseinzug per SEPA-Lastschrift zur Kenntnis genommen', 'label' => 'Mir ist bekannt, dass der Beitrag per SEPA-Lastschrift eingezogen wird. Das Mandat erhalte ich nach dem Absenden. Erst wenn es unterschrieben vorliegt, ist meine Aufnahme abgeschlossen.', 'typ' => 'checkbox', 'pflicht' => true),
			'publikation'         => array('info' => 'Interner Bereich als Publikationsorgan zur Kenntnis genommen', 'label' => 'Mir ist bekannt, dass der interne Bereich der Homepage ein Publikationsorgan des Vereins ist, unter anderem für Mitgliederversammlungen. Ohne meinen eigenen Zugang dort kann ich nicht am Spielbetrieb teilnehmen.', 'typ' => 'checkbox', 'pflicht' => true),
			'datenschutz'         => array('info' => 'Datenschutzerklärung zur Kenntnis genommen', 'label' => 'Die Datenschutzerklärung habe ich zur Kenntnis genommen.', 'typ' => 'checkbox', 'pflicht' => true),
			'vertreterzustimmung' => array('info' => 'Gesetzlicher Vertreter stimmt der Mitgliedschaft zu', 'label' => 'Nur bei Minderjährigen: Als gesetzlicher Vertreter stimme ich der Mitgliedschaft zu.', 'typ' => 'checkbox', 'pflicht' => false, 'minderjaehrig' => true),
		);
	}

	/**
	 * Liefert die Monate, zu denen beigetreten werden kann.
	 *
	 * Angeboten werden der laufende Monat und die folgenden. Der Beitritt gilt
	 * immer zum Ersten, deshalb steht als Schlüssel JJJJMM.
	 *
	 * @param int      $intAnzahl   Wie viele Monate angeboten werden
	 * @param int|null $intZeitpunkt Stichtag als Zeitstempel; ohne Angabe gilt heute.
	 *                              Gebraucht wird das für die Prüfstände, sonst
	 *                              hinge der Test am Datum des Rechners
	 *
	 * @return array<int|string, string> JJJJMM => „1. Oktober 2026"
	 */
	public static function monate($intAnzahl = 4, $intZeitpunkt = null)
	{
		$arrMonate = array();
		$intZeit = $intZeitpunkt ?: time();
		$intJahr = (int) date('Y', $intZeit);
		$intMonat = (int) date('n', $intZeit);

		$arrNamen = array(1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember');

		for ($i = 0; $i < $intAnzahl; ++$i)
		{
			$intAktuell = $intMonat + $i;
			$intVersatz = (int) floor(($intAktuell - 1) / 12);
			$intSpalte = $intAktuell - 12 * $intVersatz;

			$arrMonate[sprintf('%04d%02d', $intJahr + $intVersatz, $intSpalte)] = '1. '.$arrNamen[$intSpalte].' '.($intJahr + $intVersatz);
		}

		return $arrMonate;
	}

	/**
	 * Prüft die eingegebenen Werte.
	 *
	 * Geprüft wird auf dem Server, nicht im Browser: Was ein Formular an
	 * Pflichtangaben verlangt, lässt sich mit den Werkzeugen jedes Browsers in
	 * zehn Sekunden abschalten.
	 *
	 * @param array<string, mixed> $arrWerte Die eingegebenen Werte, Feldname => Wert
	 * @param int|null $intZeitpunkt Stichtag für die Monatsauswahl, siehe monate()
	 *
	 * @return array<string, string> Feldname => Fehlertext. Leer, wenn alles in Ordnung ist
	 */
	public static function pruefe($arrWerte, $intZeitpunkt = null)
	{
		$arrFehler = array();

		foreach (self::felder() as $strName => $arrFeld)
		{
			$strWert = trim((string) ($arrWerte[$strName] ?? ''));

			if (!empty($arrFeld['pflicht']) && '' === $strWert)
			{
				$arrFehler[$strName] = 'checkbox' === $arrFeld['typ']
					? 'Ohne diese Bestätigung ist der Antrag nicht möglich.'
					: 'Bitte ausfüllen.';

				continue;
			}

			if ('' === $strWert)
			{
				continue;
			}

			// Auswahlfelder: nur anbieten heißt nicht, dass auch nur das ankommt
			if (isset($arrFeld['optionen']) && !isset($arrFeld['optionen'][$strWert]))
			{
				$arrFehler[$strName] = 'Bitte wählen Sie eine der angebotenen Möglichkeiten.';

				continue;
			}

			if (isset($arrFeld['maxlaenge']) && mb_strlen($strWert) > $arrFeld['maxlaenge'])
			{
				$arrFehler[$strName] = 'Höchstens '.$arrFeld['maxlaenge'].' Zeichen.';
			}
		}

		// Geburtsdatum
		if (!isset($arrFehler['geburtstag']) && '' !== trim((string) ($arrWerte['geburtstag'] ?? '')))
		{
			$intGeburtstag = self::datum($arrWerte['geburtstag']);

			if (!$intGeburtstag)
			{
				$arrFehler['geburtstag'] = 'Bitte in der Form TT.MM.JJJJ angeben, zum Beispiel 24.03.1968.';
			}
			elseif ($intGeburtstag > (int) date('Ymd'))
			{
				$arrFehler['geburtstag'] = 'Das Geburtsdatum liegt in der Zukunft.';
			}
			elseif ($intGeburtstag < ((int) date('Y') - 120) * 10000)
			{
				$arrFehler['geburtstag'] = 'Bitte prüfen Sie das Geburtsdatum.';
			}
		}

		// Minderjährige: Vertreter mit Namen und Zustimmung
		$intGeburtstag = isset($arrFehler['geburtstag']) ? 0 : self::datum($arrWerte['geburtstag'] ?? '');

		if (Aufnahme::minderjaehrig($intGeburtstag, (int) date('Ymd', $intZeitpunkt ?: time())))
		{
			if ('' === trim((string) ($arrWerte['vertreter'] ?? '')))
			{
				$arrFehler['vertreter'] = 'Bei Minderjährigen bitte den Namen des gesetzlichen Vertreters angeben.';
			}

			if ('' === trim((string) ($arrWerte['vertreterzustimmung'] ?? '')))
			{
				$arrFehler['vertreterzustimmung'] = 'Bei Minderjährigen muss der gesetzliche Vertreter zustimmen.';
			}
		}

		// E-Mail-Adresse
		$strEmail = trim((string) ($arrWerte['email'] ?? ''));

		if ('' !== $strEmail && !isset($arrFehler['email']) && !filter_var($strEmail, FILTER_VALIDATE_EMAIL))
		{
			$arrFehler['email'] = 'Diese E-Mail-Adresse sieht nicht richtig aus.';
		}

		// ICCF-ID und frühere Mitgliedsnummer sind reine Zahlen
		foreach (array('iccf' => 'Die ICCF-ID', 'mitgliedsnummer' => 'Die Mitgliedsnummer') as $strName => $strTitel)
		{
			$strWert = trim((string) ($arrWerte[$strName] ?? ''));

			if ('' !== $strWert && !isset($arrFehler[$strName]) && !ctype_digit($strWert))
			{
				$arrFehler[$strName] = $strTitel.' besteht nur aus Ziffern.';
			}
		}

		// Wertungszahlen
		foreach (array('elo' => 'Elo-Zahl', 'dwz' => 'DWZ') as $strName => $strTitel)
		{
			$strWert = trim((string) ($arrWerte[$strName] ?? ''));

			if ('' === $strWert || isset($arrFehler[$strName]))
			{
				continue;
			}

			if (!ctype_digit($strWert) || (int) $strWert < 500 || (int) $strWert > 3500)
			{
				$arrFehler[$strName] = 'Bitte die '.$strTitel.' als Zahl zwischen 500 und 3500 angeben oder das Feld leer lassen.';
			}
		}

		// Beitrittsmonat: es zählt nur, was auch angeboten wurde
		$strMonat = trim((string) ($arrWerte['beitrittsmonat'] ?? ''));

		if ('' !== $strMonat && !isset($arrFehler['beitrittsmonat']) && !isset(self::monate(4, $intZeitpunkt)[$strMonat]))
		{
			$arrFehler['beitrittsmonat'] = 'Bitte wählen Sie einen der angebotenen Monate.';
		}

		return $arrFehler;
	}

	/**
	 * Wandelt ein eingegebenes Datum in die Speicherform JJJJMMTT.
	 *
	 * Angenommen werden TT.MM.JJJJ und, weil manche Browser das aus einem
	 * Datumsfeld schicken, JJJJ-MM-TT. Ein Datum, das es nicht gibt — der
	 * 31.02. etwa —, gilt als ungültig.
	 *
	 * @param string $strWert Die Eingabe
	 *
	 * @return int Das Datum als JJJJMMTT, oder 0 bei einer unbrauchbaren Eingabe
	 */
	public static function datum($strWert)
	{
		$strWert = trim((string) $strWert);

		if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $strWert, $arrTreffer))
		{
			list(, $intTag, $intMonat, $intJahr) = $arrTreffer;
		}
		elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $strWert, $arrTreffer))
		{
			list(, $intJahr, $intMonat, $intTag) = $arrTreffer;
		}
		else
		{
			return 0;
		}

		if (!checkdate((int) $intMonat, (int) $intTag, (int) $intJahr))
		{
			return 0;
		}

		return (int) sprintf('%04d%02d%02d', $intJahr, $intMonat, $intTag);
	}

	/**
	 * Baut den Fließtext für das Feld *Informationen zum Beitritt*.
	 *
	 * Hier landet alles, wofür es in tl_fernschach_spieler keine eigene Spalte
	 * gibt — die Staatsangehörigkeit etwa oder die bisherigen Erfolge. Der Text
	 * geht außerdem als Zusammenfassung an den Schatzmeister.
	 *
	 * @param array<string, mixed> $arrWerte Die geprüften Werte
	 *
	 * @return string Der fertige Text, Zeile für Zeile
	 */
	public static function infotext($arrWerte)
	{
		$arrZeilen = array();
		$arrMonate = self::monate(12);

		foreach (self::felder() as $strName => $arrFeld)
		{
			// Was eine eigene Spalte hat, steht schon im Datensatz
			if (isset($arrFeld['spalte']))
			{
				continue;
			}

			$strWert = trim((string) ($arrWerte[$strName] ?? ''));

			if ('' === $strWert)
			{
				continue;
			}

			if ('beitrittsmonat' === $strName)
			{
				$strWert = $arrMonate[$strWert] ?? $strWert;
			}

			if ('checkbox' === $arrFeld['typ'])
			{
				$strWert = 'ja';
			}

			// Auswahl im Klartext, etwa „Jugendliche und Auszubildende: …“ statt „ermaessigt“
			if (isset($arrFeld['optionen'][$strWert]))
			{
				$strWert = $arrFeld['optionen'][$strWert];
			}

			$arrZeilen[] = ($arrFeld['info'] ?? $arrFeld['label']).': '.$strWert;
		}

		$arrZeilen[] = 'Eingegangen am: '.date('d.m.Y H:i').' Uhr';

		return implode("\n", $arrZeilen);
	}

	/**
	 * Legt aus einem Antrag auf Mitgliedschaft den Spielerdatensatz an.
	 *
	 * Seit Version 2.22.0 wird der Datensatz unveröffentlicht angelegt (bis
	 * dahin veröffentlicht, wie es der Hook auf das alte Contao-Formular tat).
	 * Er ist noch keine Mitgliedschaft und hat keine Mitgliedsnummer: Die
	 * vergibt der Vorstand mit der zweiten Zustimmung, Mitgliedschaft,
	 * Veröffentlichung und erste Beitragsrechnung entstehen bei der Aufnahme
	 * (@see Aufnahme). Der gewählte Beitrittsmonat landet als Zeitstempel des
	 * Monatsersten in antragBeitritt.
	 *
	 * @param array<string, mixed> $arrWerte Die geprüften Werte
	 *
	 * @return int Die ID des neuen Datensatzes; 0, wenn das Anlegen scheiterte
	 */
	public static function speichere($arrWerte)
	{
		// Unveröffentlicht, bis der Vorstand aufnimmt (Aufnahme::aufnehmen()): Wer nur
		// einen Antrag gestellt hat, gehört nicht in Meldestände und Abgleiche
		$arrSatz = array('tstamp' => time(), 'published' => '');

		foreach (self::felder() as $strName => $arrFeld)
		{
			if (!isset($arrFeld['spalte']))
			{
				continue;
			}

			$strWert = trim((string) ($arrWerte[$strName] ?? ''));

			$arrSatz[$arrFeld['spalte']] = 'birthday' === $arrFeld['spalte'] ? self::datum($strWert) : $strWert;
		}

		// Beitritt zum Ersten des gewählten Monats (JJJJMM)
		$strMonat = trim((string) ($arrWerte['beitrittsmonat'] ?? ''));

		if (preg_match('/^(\d{4})(\d{2})$/', $strMonat, $arrMonat))
		{
			$arrSatz['antragBeitritt'] = mktime(0, 0, 0, (int) $arrMonat[2], 1, (int) $arrMonat[1]);
		}

		$arrSatz['info_beitritt'] = self::infotext($arrWerte);
		// Offen, bis jemand im Backend den Status ändert (Etappe 1 des Mitgliederablaufs)
		$arrSatz['antragStatus'] = Antraege::EINGEGANGEN;
		$arrSatz['antragDatum'] = time();
		$arrSatz['antragProtokoll'] = Antraege::protokollzeile('Antrag über das Formular eingegangen');

		$objNeu = Database::getInstance()->prepare('INSERT INTO tl_fernschach_spieler %s')
		                                  ->set($arrSatz)
		                                  ->execute();

		$intId = (int) $objNeu->insertId;

		Scope::log(
			'[Fernschach-Verwaltung] Beitrittserklärung von '.$arrSatz['nachname'].', '.$arrSatz['vorname'].' übernommen (ID '.$intId.')',
			__METHOD__,
			ContaoContext::GENERAL
		);

		return $intId;
	}

	/**
	 * Sucht Datensätze, die zu derselben Person gehören könnten.
	 *
	 * Gesucht wird nach Name und Geburtsdatum und nach der E-Mail-Adresse. Ein
	 * Treffer hindert niemanden am Beitritt — wer schon einmal Mitglied war,
	 * tritt zu Recht ein zweites Mal ein. Er steht aber in der Nachricht an den
	 * Schatzmeister, damit dort nicht zwei Datensätze nebeneinander
	 * weiterlaufen. Im Backend schlägt das Feld „Früheres Mitglied“ dieselben
	 * Treffer vor (@see Aufnahme::frueheMitglieder()).
	 *
	 * @param array<string, mixed> $arrWerte Die geprüften Werte
	 *
	 * @return list<array{id: mixed, memberId: mixed, name: string}> Liste mit 'id', 'memberId' und 'name'
	 */
	public static function doppelgaenger($arrWerte)
	{
		$arrTreffer = array();

		$strEmail = trim((string) ($arrWerte['email'] ?? ''));
		$objSpieler = Database::getInstance()->prepare("SELECT id, memberId, nachname, vorname FROM tl_fernschach_spieler WHERE (nachname = ? AND vorname = ? AND birthday = ?) OR (? != '' AND (email1 = ? OR email2 = ?))")
		                                      ->execute(
			                                      trim((string) ($arrWerte['nachname'] ?? '')),
			                                      trim((string) ($arrWerte['vorname'] ?? '')),
			                                      self::datum($arrWerte['geburtstag'] ?? ''),
			                                      $strEmail,
			                                      $strEmail,
			                                      $strEmail
		                                      );

		while ($objSpieler->next())
		{
			$arrTreffer[] = array
			(
				'id'       => (int) $objSpieler->id,
				'memberId' => $objSpieler->memberId,
				'name'     => $objSpieler->nachname.', '.$objSpieler->vorname,
			);
		}

		return $arrTreffer;
	}

	/**
	 * Schickt die Beitrittserklärung an den Schatzmeister.
	 *
	 * Die Nachricht enthält alle eingegebenen Werte, einen Link auf den neuen
	 * Datensatz und den Hinweis auf mögliche Doppelgänger.
	 *
	 * @param int   $intId       ID des neuen Spielerdatensatzes
	 * @param array<string, mixed>                                   $arrWerte   Die geprüften Werte
	 * @param list<array{id: mixed, memberId: mixed, name: string}> $arrDoppelt Ergebnis von doppelgaenger()
	 *
	 * @return bool True, wenn die Nachricht auf den Weg gebracht wurde. False,
	 *              wenn keine Adresse hinterlegt ist oder der Versand scheiterte;
	 *              in beiden Fällen steht der Grund im Systemprotokoll
	 */
	public static function meldeSchatzmeister($intId, $arrWerte, $arrDoppelt = array())
	{
		$strName = trim((string) ($arrWerte['nachname'] ?? '')).', '.trim((string) ($arrWerte['vorname'] ?? ''));
		$strEmpfaenger = trim((string) Config::get('fernschach_schatzmeisterEmail'));

		if ('' === $strEmpfaenger)
		{
			Scope::log(
				'[Fernschach-Verwaltung] Beitrittserklärung von '.$strName.' (ID '.$intId.'): Der Schatzmeister konnte nicht benachrichtigt werden, weil in den Einstellungen keine E-Mail-Adresse hinterlegt ist.',
				__METHOD__,
				ContaoContext::ERROR
			);

			return false;
		}

		$strSchatzmeister = trim((string) Config::get('fernschach_schatzmeisterName'));
		$strLink = Scope::replaceInsertTags('{{env::url}}').'/contao?do=fernschach-spieler&amp;act=edit&amp;id='.$intId;

		$strText = '<html><body>';
		$strText .= '<p>Hallo'.($strSchatzmeister ? ' '.StringUtil::specialchars($strSchatzmeister) : '').',</p>';
		$strText .= '<p>es ist ein Antrag auf Mitgliedschaft eingegangen:</p>';
		$strText .= '<ul>';

		foreach (self::felder() as $strFeld => $arrFeld)
		{
			$strWert = trim((string) ($arrWerte[$strFeld] ?? ''));

			if ('' === $strWert)
			{
				continue;
			}

			if ('beitrittsmonat' === $strFeld)
			{
				$strWert = self::monate(12)[$strWert] ?? $strWert;
			}

			if ('checkbox' === $arrFeld['typ'])
			{
				$strWert = 'ja';
			}

			if (isset($arrFeld['optionen'][$strWert]))
			{
				$strWert = $arrFeld['optionen'][$strWert];
			}

			$strText .= '<li>'.StringUtil::specialchars($arrFeld['info'] ?? $arrFeld['label']).': <b>'.nl2br(StringUtil::specialchars($strWert)).'</b></li>';
		}

		$strText .= '</ul>';

		if ($arrDoppelt)
		{
			$strText .= '<p><b>Achtung:</b> Zu diesem Namen und Geburtsdatum oder dieser E-Mail-Adresse gibt es bereits '.\count($arrDoppelt).' Datensatz/Datensätze. Ist es ein Rückkehrer, im Antrag unter „Früheres Mitglied“ wählen:</p><ul>';

			foreach ($arrDoppelt as $arrEintrag)
			{
				$strText .= '<li>'.StringUtil::specialchars($arrEintrag['name']).' (ID '.$arrEintrag['id'].', BdF-Nr. '.StringUtil::specialchars((string) $arrEintrag['memberId']).')</li>';
			}

			$strText .= '</ul>';
		}

		$strText .= '<p><a href="'.$strLink.'">Antrag im Backend öffnen</a> – dort stimmen zwei Vorstandsmitglieder je mit einem Klick zu.</p>';
		$strText .= '<p><i>Diese E-Mail wurde automatisch erstellt.</i></p>';
		$strText .= '</body></html>';

		try
		{
			$objEmail = new Email();
			$objEmail->charset = 'utf-8';
			$objEmail->from = Config::get('fernschach_emailAdresse');
			$objEmail->fromName = Config::get('fernschach_emailVon');
			$objEmail->subject = 'Antrag auf Mitgliedschaft '.$strName;
			$objEmail->html = $strText;

			if ('' !== trim((string) ($arrWerte['email'] ?? '')))
			{
				$objEmail->replyTo(trim((string) $arrWerte['email']));
			}

			$objEmail->sendTo(array($strSchatzmeister ? $strSchatzmeister.' <'.$strEmpfaenger.'>' : $strEmpfaenger));
			Antraege::protokolliere((int) $intId, 'Meldung an '.($strSchatzmeister ?: $strEmpfaenger).' verschickt');
		}
		catch (\Throwable $objFehler)
		{
			Scope::log(
				'[Fernschach-Verwaltung] Beitrittserklärung von '.$strName.' (ID '.$intId.'): Die Nachricht an den Schatzmeister ließ sich nicht verschicken: '.$objFehler->getMessage(),
				__METHOD__,
				ContaoContext::ERROR
			);

			return false;
		}

		return true;
	}

	/**
	 * Bestätigt dem Antragsteller den Eingang.
	 *
	 * Ohne E-Mail-Adresse — sie ist kein Pflichtfeld — unterbleibt die
	 * Bestätigung; der Antrag ist trotzdem gestellt.
	 *
	 * Der Versand wird im Protokoll des Antrags vermerkt, sofern die ID des
	 * neuen Datensatzes mitkommt.
	 *
	 * @param array<string, mixed> $arrWerte Die geprüften Werte
	 * @param int   $intId    ID des neuen Spielerdatensatzes; 0, wenn unbekannt
	 *
	 * @return bool True, wenn die Bestätigung verschickt wurde
	 */
	public static function bestaetigeAntragsteller($arrWerte, $intId = 0)
	{
		$strEmpfaenger = trim((string) ($arrWerte['email'] ?? ''));

		if ('' === $strEmpfaenger)
		{
			return false;
		}

		$strName = trim((string) ($arrWerte['vorname'] ?? '')).' '.trim((string) ($arrWerte['nachname'] ?? ''));
		$strMonat = self::monate(12)[$arrWerte['beitrittsmonat'] ?? ''] ?? '';

		$strText = '<html><body>';
		$strText .= '<p>Hallo '.StringUtil::specialchars($strName).',</p>';
		$strText .= '<p>vielen Dank für Ihren Antrag auf Mitgliedschaft im Deutschen Fernschachbund e. V.'.($strMonat ? ' zum '.StringUtil::specialchars($strMonat) : '').'.</p>';
		$strText .= '<p>Über die Aufnahme entscheidet der Vorstand. Wir melden uns per E-Mail bei Ihnen und schicken Ihnen das SEPA-Lastschriftmandat zu; erst wenn es unterschrieben vorliegt, ist Ihre Aufnahme abgeschlossen. Sollten Sie sich vertan haben oder etwas nachtragen wollen, antworten Sie einfach auf diese E-Mail.</p>';
		$strText .= '<p><i>Diese E-Mail wurde automatisch erstellt.</i></p>';
		$strText .= '</body></html>';

		try
		{
			$objEmail = new Email();
			$objEmail->charset = 'utf-8';
			$objEmail->from = Config::get('fernschach_emailAdresse');
			$objEmail->fromName = Config::get('fernschach_emailVon');
			$objEmail->subject = 'Ihr Antrag auf Mitgliedschaft im BdF';
			$objEmail->html = $strText;
			$objEmail->sendTo(array($strName.' <'.$strEmpfaenger.'>'));
			Antraege::protokolliere((int) $intId, 'Eingangsbestätigung an den Antragsteller verschickt');
		}
		catch (\Throwable $objFehler)
		{
			Scope::log(
				'[Fernschach-Verwaltung] Beitrittserklärung von '.$strName.': Die Bestätigung an den Antragsteller ließ sich nicht verschicken: '.$objFehler->getMessage(),
				__METHOD__,
				ContaoContext::ERROR
			);

			return false;
		}

		return true;
	}
}
