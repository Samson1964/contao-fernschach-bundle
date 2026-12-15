<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 *
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Sepa;

use Contao\Backend;
use Contao\BackendTemplate;
use Contao\BackendUser;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\Environment;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Schachbulle\ContaoFernschachBundle\Classes\Einstellungen;
use Schachbulle\ContaoFernschachBundle\Classes\Scope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend-Seite „SEPA-Lastschrift“ im Modul Spieler (key=exportSEPA).
 *
 * Eingezogen wird wahlweise der Beitrag oder das Nenngeld, jeweils über das
 * eigene Mandat und das eigene Konto des Mitglieds (@see Auswahl).
 *
 * Der Schatzmeister gibt Fälligkeitstag, Betrag und Verwendungszweck an und
 * sieht zuerst eine Vorschau: wie viele Lastschriften, welche Summe, wer
 * übersprungen wird und warum. Erst dann lädt er die Datei herunter und liest
 * sie in StarMoney Business ein (Sammellastschrift → Import → SEPA-XML).
 *
 * Auf Wunsch wird der Lauf auf mehrere Dateien zu je höchstens n
 * Lastschriften aufgeteilt (@see Aufteilung); mehrere Dateien kommen
 * zusammen als ZIP-Archiv.
 *
 * Geschrieben wird dabei nichts: Die Seite bucht nicht auf den Beitrags-
 * oder Nenngeldkonten. Den Zahlungseingang trägt der Schatzmeister wie bisher ein,
 * wenn die Bank die Lastschriften eingezogen hat.
 */
class Seite extends Backend
{
	/**
	 * Kennung des Formulars.
	 */
	public const FORMULAR = 'fernschach_sepa_lastschrift';

	/**
	 * Legt die Seite an.
	 *
	 * Der Konstruktor ist ausdrücklich öffentlich: Contao 4.13 deklariert
	 * Backend::__construct() als protected; Contao ruft die Klasse aber mit
	 * new auf.
	 */
	public function __construct()
	{
		parent::__construct();
	}

	/**
	 * Zeigt das Formular, die Vorschau oder liefert die Datei aus.
	 *
	 * @param mixed $dc Der Data Container des Moduls Spieler; wird nicht ausgewertet
	 *
	 * @return string Die Seite als HTML; leer, wenn der Aufruf nicht dieser Seite gilt
	 *
	 * @throws AccessDeniedException Wenn dem Benutzer das Recht „SEPA-Lastschrift erzeugen“ fehlt
	 * @throws ResponseException     Mit der Datei, wenn sie heruntergeladen wird
	 */
	public function exportSEPA($dc = null): string
	{
		if ('exportSEPA' !== Input::get('key'))
		{
			return '';
		}

		$objBenutzer = BackendUser::getInstance();

		if (!$objBenutzer instanceof BackendUser || (!$objBenutzer->isAdmin && !$objBenutzer->hasAccess('sepa', 'fernschach_spieler')))
		{
			throw new AccessDeniedException('Für die SEPA-Lastschrift fehlt das Recht „SEPA-Lastschrift erzeugen“.');
		}

		$arrAuftraggeber = Einstellungen::sepaAuftraggeber();
		$arrFehlerAuftraggeber = self::pruefeAuftraggeber($arrAuftraggeber);
		$arrEingabe = self::eingabe();
		$arrFehler = array();
		$arrErgebnis = null;

		if (self::FORMULAR === Input::post('FORM_SUBMIT') && !$arrFehlerAuftraggeber)
		{
			$arrFehler = self::pruefeEingabe($arrEingabe);

			if (!$arrFehler)
			{
				$arrErgebnis = Auswahl::posten(Auswahl::lies($arrEingabe['stichtag'], $arrEingabe['faelligkeit'], $arrEingabe['konto']), array
				(
					'konto'       => $arrEingabe['konto'],
					'modus'       => $arrEingabe['modus'],
					'betragFest'  => $arrEingabe['betragFest'],
					'ersatzdatum' => $arrEingabe['ersatzdatum'],
					'faelligkeit' => $arrEingabe['faelligkeit'],
					'zweck'       => $arrEingabe['zweck'],
				));

				if (Input::post('datei'))
				{
					if (!$arrErgebnis['posten'])
					{
						$arrFehler[] = 'Es gibt keine Lastschrift einzuziehen — die Datei wäre leer.';
					}
					else
					{
						self::sende($arrAuftraggeber, $arrEingabe, $arrErgebnis['posten']);
					}
				}

				// Für die Vorschau: Lastschriften und Summe je Datei
				$arrErgebnis['dateien'] = Aufteilung::uebersicht(Aufteilung::teile($arrErgebnis['posten'], $arrEingabe['jeDatei']));
			}
		}

		$objVorlage = new BackendTemplate('be_fernschach_sepa');
		$objVorlage->m = static function ($varWert): string { return htmlspecialchars((string) $varWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'); };
		$objVorlage->zurueck = StringUtil::ampersand(str_replace('&key=exportSEPA', '', (string) Environment::get('request')));
		$objVorlage->aktion = StringUtil::ampersand((string) Environment::get('request'));
		$objVorlage->token = Scope::getRequestToken();
		$objVorlage->meldungen = Message::generate();
		$objVorlage->formular = self::FORMULAR;
		$objVorlage->auftraggeber = $arrAuftraggeber;
		$objVorlage->fehlerAuftraggeber = $arrFehlerAuftraggeber;
		$objVorlage->eingabe = $arrEingabe;
		$objVorlage->fehler = $arrFehler;
		$objVorlage->ergebnis = $arrErgebnis;
		$objVorlage->betrag = static function (int $intCent): string { return number_format($intCent / 100, 2, ',', '.').' €'; };

		return $objVorlage->parse();
	}

	/**
	 * Prüft die Angaben zum Vereinskonto aus den Einstellungen.
	 *
	 * @param array{name: string, iban: string, bic: string, glaeubigerId: string} $arrAuftraggeber Die Angaben
	 *
	 * @return array<int, string> Was fehlt oder nicht stimmt; leer, wenn alles passt
	 */
	public static function pruefeAuftraggeber(array $arrAuftraggeber): array
	{
		$arrFehler = array();

		if ('' === Zeichen::text($arrAuftraggeber['name'], 70))
		{
			$arrFehler[] = 'Der Kontoinhaber des Vereinskontos fehlt.';
		}

		if (!Zeichen::ibanGueltig($arrAuftraggeber['iban']))
		{
			$arrFehler[] = '' === $arrAuftraggeber['iban'] ? 'Die IBAN des Vereinskontos fehlt.' : 'Die IBAN des Vereinskontos ist ungültig.';
		}

		if ('' !== $arrAuftraggeber['bic'] && !Zeichen::bicGueltig($arrAuftraggeber['bic']))
		{
			$arrFehler[] = 'Der BIC des Vereinskontos ist ungültig.';
		}

		if (!Zeichen::glaeubigerIdGueltig($arrAuftraggeber['glaeubigerId']))
		{
			$arrFehler[] = '' === $arrAuftraggeber['glaeubigerId'] ? 'Die Gläubiger-ID fehlt.' : 'Die Gläubiger-ID ist ungültig.';
		}

		return $arrFehler;
	}

	/**
	 * Liest die Eingaben des Formulars; ohne Absenden die Vorgaben.
	 *
	 * Vorgabe für den Fälligkeitstag ist heute in sieben Tagen: Eine
	 * Basislastschrift muss spätestens einen Bankarbeitstag vor Fälligkeit
	 * bei der Bank sein, und StarMoney und die Freigabe brauchen ihre Zeit.
	 *
	 * Der Verwendungszweck hat je Konto eine eigene Vorgabe. Wechselt der
	 * Schatzmeister zwischen Beitrag und Nenngeld und hat den Zweck nicht
	 * selbst geändert, wechselt die Vorgabe mit — sonst stünde auf dem
	 * Kontoauszug „Mitgliedsbeitrag“ über einem Nenngeld.
	 *
	 * Die Zahl der Lastschriften je Datei ist mit Aufteilung::VORGABE
	 * vorbelegt. Was keine ganze Zahl ab 0 ist, kommt als -1 an und wird von
	 * pruefeEingabe() bemängelt.
	 *
	 * @return array{konto: string, faelligkeitText: string, faelligkeit: int, sequenz: string, modus: string, stichtag: string, betragText: string, betragFest: int, zweck: string, ersatzdatumText: string, ersatzdatum: int, jeDateiText: string, jeDatei: int}
	 */
	private static function eingabe(): array
	{
		$blnGesendet = self::FORMULAR === Input::post('FORM_SUBMIT');
		$strFaelligkeit = $blnGesendet ? trim((string) Input::post('faelligkeit')) : date('d.m.Y', strtotime('+7 days'));
		$intFaelligkeit = self::tag($strFaelligkeit);
		$strKonto = Auswahl::NENNGELD === Input::post('konto') ? Auswahl::NENNGELD : Auswahl::BEITRAG;
		$strAnderes = Auswahl::NENNGELD === $strKonto ? Auswahl::BEITRAG : Auswahl::NENNGELD;
		$strZweck = $blnGesendet ? trim(StringUtil::decodeEntities((string) Input::post('zweck'))) : '';
		$strJeDatei = $blnGesendet ? trim((string) Input::post('jeDatei')) : (string) Aufteilung::VORGABE;

		if (!$blnGesendet || $strZweck === self::zweckVorgabe($strAnderes, $intFaelligkeit))
		{
			$strZweck = self::zweckVorgabe($strKonto, $intFaelligkeit);
		}

		return array
		(
			'konto'           => $strKonto,
			'faelligkeitText' => $strFaelligkeit,
			'faelligkeit'     => $intFaelligkeit,
			'sequenz'         => Lastschriftdatei::ERST === Input::post('sequenz') ? Lastschriftdatei::ERST : Lastschriftdatei::FOLGE,
			'modus'           => Auswahl::FEST === Input::post('modus') ? Auswahl::FEST : Auswahl::SALDO,
			'stichtag'        => $blnGesendet ? trim((string) Input::post('stichtag')) : date('d.m.Y'),
			'betragText'      => trim((string) Input::post('betragFest')),
			'betragFest'      => Auswahl::centAusEingabe((string) Input::post('betragFest')),
			'zweck'           => $strZweck,
			'ersatzdatumText' => trim((string) Input::post('ersatzdatum')),
			'ersatzdatum'     => self::tag(trim((string) Input::post('ersatzdatum'))),
			'jeDateiText'     => $strJeDatei,
			'jeDatei'         => '' !== $strJeDatei && ctype_digit($strJeDatei) ? (int) $strJeDatei : -1,
		);
	}

	/**
	 * Liefert den vorgeschlagenen Verwendungszweck.
	 *
	 * @param string $strKonto       Auswahl::BEITRAG oder Auswahl::NENNGELD
	 * @param int    $intFaelligkeit Fälligkeitstag als JJJJMMTT; 0, wenn keiner gültig ist
	 *
	 * @return string Beim Beitrag „Mitgliedsbeitrag BdF“ und das Jahr der
	 *                Fälligkeit (ohne gültigen Tag das laufende Jahr), beim
	 *                Nenngeld „Nenngeld BdF“
	 */
	public static function zweckVorgabe(string $strKonto, int $intFaelligkeit): string
	{
		if (Auswahl::NENNGELD === $strKonto)
		{
			return 'Nenngeld BdF';
		}

		return 'Mitgliedsbeitrag BdF '.($intFaelligkeit > 0 ? intdiv($intFaelligkeit, 10000) : date('Y'));
	}

	/**
	 * Prüft die Eingaben des Formulars.
	 *
	 * @param array<string, mixed> $arrEingabe Die Eingaben (@see eingabe())
	 *
	 * @return array<int, string> Die Fehler in ganzen Sätzen; leer, wenn alles stimmt
	 */
	private static function pruefeEingabe(array $arrEingabe): array
	{
		$arrFehler = array();

		if ($arrEingabe['faelligkeit'] <= 0)
		{
			$arrFehler[] = 'Der Fälligkeitstag ist kein Datum. Erwartet wird TT.MM.JJJJ.';
		}
		elseif ($arrEingabe['faelligkeit'] <= (int) date('Ymd'))
		{
			$arrFehler[] = 'Der Fälligkeitstag muss in der Zukunft liegen.';
		}

		if (Auswahl::SALDO === $arrEingabe['modus'] && self::tag($arrEingabe['stichtag']) <= 0)
		{
			$arrFehler[] = 'Der Stichtag des Saldos ist kein Datum. Erwartet wird TT.MM.JJJJ.';
		}

		if (Auswahl::FEST === $arrEingabe['modus'] && Auswahl::NENNGELD === $arrEingabe['konto'])
		{
			$arrFehler[] = 'Einen festen Betrag gibt es nur beim Beitrag. Beim Nenngeld wird der offene Saldo des Nenngeldkontos eingezogen.';
		}
		elseif (Auswahl::FEST === $arrEingabe['modus'] && $arrEingabe['betragFest'] <= 0)
		{
			$arrFehler[] = 'Für den festen Beitrag fehlt ein Betrag, etwa „30,00“.';
		}

		if ('' !== $arrEingabe['ersatzdatumText'] && $arrEingabe['ersatzdatum'] <= 0)
		{
			$arrFehler[] = 'Das Ersatzdatum der Mandatsunterschrift ist kein Datum. Erwartet wird TT.MM.JJJJ.';
		}

		if ('' === Zeichen::text($arrEingabe['zweck'], 140))
		{
			$arrFehler[] = 'Der Verwendungszweck fehlt.';
		}

		if ($arrEingabe['jeDatei'] < 0)
		{
			$arrFehler[] = 'Lastschriften je Datei: Erwartet wird eine ganze Zahl, etwa 20; 0 heißt alle in eine Datei.';
		}

		return $arrFehler;
	}

	/**
	 * Liefert die Datei aus — oder, bei mehreren Teilen, ein ZIP-Archiv.
	 *
	 * Die Posten werden nach der Eingabe „Lastschriften je Datei“ aufgeteilt
	 * (@see Aufteilung::teile()). Jeder Teil ist ein vollständiger Auftrag mit
	 * eigener Kennung (MsgId) „…-01“, „…-02“ usw.; die Bank weist eine Datei
	 * zurück, deren Kennung sie schon kennt. Ergibt sich nur ein Teil, sieht
	 * alles aus wie ohne Aufteilung: eine XML-Datei, Kennung ohne Nummer.
	 *
	 * @param array{name: string, iban: string, bic: string, glaeubigerId: string} $arrAuftraggeber Das Vereinskonto
	 * @param array<string, mixed>                                                 $arrEingabe      Die Eingaben (@see eingabe())
	 * @param array<int, array<string, mixed>>                                     $arrPosten       Die Posten, mindestens einer
	 *
	 * @return void Kehrt nicht zurück
	 *
	 * @throws ResponseException Mit der Datei oder dem Archiv als Antwort
	 */
	private static function sende(array $arrAuftraggeber, array $arrEingabe, array $arrPosten): void
	{
		$intJetzt = time();
		$blnNenngeld = Auswahl::NENNGELD === $arrEingabe['konto'];
		$strKennung = 'BDF-SEPA-'.($blnNenngeld ? 'NG-' : '').date('YmdHis', $intJetzt);
		$strName = 'SEPA-Lastschrift_BdF_'.($blnNenngeld ? 'Nenngeld' : 'Beitrag').'_'.date('Ymd-Hi', $intJetzt);
		$arrPakete = Aufteilung::teile($arrPosten, $arrEingabe['jeDatei']);
		$intAnzahl = \count($arrPakete);
		$arrDateien = array();

		foreach ($arrPakete as $intIndex => $arrPaket)
		{
			$strDatei = Aufteilung::nummeriere($strName, $intIndex + 1, $intAnzahl).'.xml';
			$arrDateien[$strDatei] = Lastschriftdatei::erzeuge(
				array
				(
					'name'         => Zeichen::text($arrAuftraggeber['name'], 70),
					'iban'         => $arrAuftraggeber['iban'],
					'bic'          => $arrAuftraggeber['bic'],
					'glaeubigerId' => $arrAuftraggeber['glaeubigerId'],
					'faelligkeit'  => Auswahl::isoDatum($arrEingabe['faelligkeit']),
					'sequenz'      => $arrEingabe['sequenz'],
					'nachrichtId'  => Aufteilung::nummeriere($strKennung, $intIndex + 1, $intAnzahl),
					'erstellt'     => $intJetzt,
				),
				$arrPaket
			);
		}

		if (1 === $intAnzahl)
		{
			$objAntwort = new Response(reset($arrDateien));
			$objAntwort->headers->set('Content-Type', 'application/xml; charset=UTF-8');
			$objAntwort->headers->set('Content-Disposition', 'attachment; filename="'.key($arrDateien).'"');
		}
		else
		{
			$objAntwort = new Response(Aufteilung::zip($arrDateien));
			$objAntwort->headers->set('Content-Type', 'application/zip');
			$objAntwort->headers->set('Content-Disposition', 'attachment; filename="'.$strName.'.zip"');
		}

		Scope::log('Fernschach-Verwaltung: SEPA-Lastschrift '.($blnNenngeld ? 'Nenngeld' : 'Beitrag').' mit '.\count($arrPosten).' Posten in '.$intAnzahl.(1 === $intAnzahl ? ' Datei' : ' Dateien').' erzeugt', __METHOD__);

		throw new ResponseException($objAntwort);
	}

	/**
	 * Liest ein Datum der Form TT.MM.JJJJ.
	 *
	 * @param string $strEingabe Die Eingabe
	 *
	 * @return int Das Datum als JJJJMMTT; 0, wenn die Eingabe kein gültiges Datum ist
	 */
	public static function tag(string $strEingabe): int
	{
		if (!preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', trim($strEingabe), $arrTeile) || !checkdate((int) $arrTeile[2], (int) $arrTeile[1], (int) $arrTeile[3]))
		{
			return 0;
		}

		return (int) $arrTeile[3] * 10000 + (int) $arrTeile[2] * 100 + (int) $arrTeile[1];
	}
}
