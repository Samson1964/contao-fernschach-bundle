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
 * Backend-Seite „SEPA-Lastschrift Beitrag“ im Modul Spieler (key=exportSEPA).
 *
 * Der Schatzmeister gibt Fälligkeitstag, Betrag und Verwendungszweck an und
 * sieht zuerst eine Vorschau: wie viele Lastschriften, welche Summe, wer
 * übersprungen wird und warum. Erst dann lädt er die Datei herunter und liest
 * sie in StarMoney Business ein (Sammellastschrift → Import → SEPA-XML).
 *
 * Geschrieben wird dabei nichts: Die Seite bucht nicht auf den
 * Beitragskonten. Den Zahlungseingang trägt der Schatzmeister wie bisher ein,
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
				$arrErgebnis = Auswahl::posten(Auswahl::lies($arrEingabe['stichtag'], $arrEingabe['faelligkeit']), array
				(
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
	 * @return array{faelligkeitText: string, faelligkeit: int, sequenz: string, modus: string, stichtag: string, betragText: string, betragFest: int, zweck: string, ersatzdatumText: string, ersatzdatum: int}
	 */
	private static function eingabe(): array
	{
		$blnGesendet = self::FORMULAR === Input::post('FORM_SUBMIT');
		$strFaelligkeit = $blnGesendet ? trim((string) Input::post('faelligkeit')) : date('d.m.Y', strtotime('+7 days'));
		$intFaelligkeit = self::tag($strFaelligkeit);

		return array
		(
			'faelligkeitText' => $strFaelligkeit,
			'faelligkeit'     => $intFaelligkeit,
			'sequenz'         => Lastschriftdatei::ERST === Input::post('sequenz') ? Lastschriftdatei::ERST : Lastschriftdatei::FOLGE,
			'modus'           => Auswahl::FEST === Input::post('modus') ? Auswahl::FEST : Auswahl::SALDO,
			'stichtag'        => $blnGesendet ? trim((string) Input::post('stichtag')) : date('d.m.Y'),
			'betragText'      => trim((string) Input::post('betragFest')),
			'betragFest'      => Auswahl::centAusEingabe((string) Input::post('betragFest')),
			'zweck'           => $blnGesendet ? trim(StringUtil::decodeEntities((string) Input::post('zweck'))) : 'Mitgliedsbeitrag BdF '.($intFaelligkeit > 0 ? intdiv($intFaelligkeit, 10000) : date('Y')),
			'ersatzdatumText' => trim((string) Input::post('ersatzdatum')),
			'ersatzdatum'     => self::tag(trim((string) Input::post('ersatzdatum'))),
		);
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

		if (Auswahl::FEST === $arrEingabe['modus'] && $arrEingabe['betragFest'] <= 0)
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

		return $arrFehler;
	}

	/**
	 * Liefert die Datei aus.
	 *
	 * @param array{name: string, iban: string, bic: string, glaeubigerId: string} $arrAuftraggeber Das Vereinskonto
	 * @param array<string, mixed>                                                 $arrEingabe      Die Eingaben
	 * @param array<int, array<string, mixed>>                                     $arrPosten       Die Posten
	 *
	 * @return void Kehrt nicht zurück
	 *
	 * @throws ResponseException Mit der Datei als Antwort
	 */
	private static function sende(array $arrAuftraggeber, array $arrEingabe, array $arrPosten): void
	{
		$intJetzt = time();
		$strXml = Lastschriftdatei::erzeuge(
			array
			(
				'name'         => Zeichen::text($arrAuftraggeber['name'], 70),
				'iban'         => $arrAuftraggeber['iban'],
				'bic'          => $arrAuftraggeber['bic'],
				'glaeubigerId' => $arrAuftraggeber['glaeubigerId'],
				'faelligkeit'  => Auswahl::isoDatum($arrEingabe['faelligkeit']),
				'sequenz'      => $arrEingabe['sequenz'],
				'nachrichtId'  => 'BDF-SEPA-'.date('YmdHis', $intJetzt),
				'erstellt'     => $intJetzt,
			),
			$arrPosten
		);

		$objAntwort = new Response($strXml);
		$objAntwort->headers->set('Content-Type', 'application/xml; charset=UTF-8');
		$objAntwort->headers->set('Content-Disposition', 'attachment; filename="SEPA-Lastschrift_BdF_'.date('Ymd-Hi', $intJetzt).'.xml"');

		Scope::log('Fernschach-Verwaltung: SEPA-Lastschriftdatei mit '.\count($arrPosten).' Posten erzeugt', __METHOD__);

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
