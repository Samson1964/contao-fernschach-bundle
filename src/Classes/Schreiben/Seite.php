<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Contao\Backend;
use Contao\BackendTemplate;
use Contao\BackendUser;
use Contao\Controller;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\Database;
use Contao\Environment;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\Validator;
use Schachbulle\ContaoFernschachBundle\Classes\Scope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend-Seite „Serienschreiben versenden“ (Modul Spieler, key=schreiben).
 *
 * Aufgerufen aus der Liste der Vorlagen. Die Seite zeigt, wer das Schreiben
 * bekommt, mit Anzahl und Summe, die Hinweise vor dem Einzug, die
 * Übersprungenen und die Liste für den Postversand. Dazu die Vorschau des
 * Schreibens am ersten Empfänger.
 *
 * Ablauf nach dem Auftrag des Präsidenten:
 * 1. Test-E-Mail an den Präsidenten, mit Anzahl und Summe.
 * 2. Erst danach lässt sich versenden — und nur, solange sich die
 *    Empfängerliste seit dem Test nicht geändert hat und die Vorlage nicht
 *    bearbeitet wurde (sonst verfällt die Freigabe).
 * 3. Der Versand läuft in Paketen; die Seite ruft das nächste Paket von
 *    selbst auf. Wer die Seite verlässt, hält den Versand an; ein neuer Klick
 *    macht weiter, ohne jemandem doppelt zu schreiben.
 * 4. Am Ende geht ein Bericht mit Versanddatum und Postliste an die Adresse
 *    der Test-E-Mail.
 */
class Seite extends Backend
{
	/**
	 * Kennung des Formulars.
	 */
	public const FORMULAR = 'fernschach_schreiben_versand';

	/**
	 * Legt die Seite an.
	 *
	 * Öffentlich, weil Contao 4.13 Backend::__construct() als protected
	 * deklariert, die Klasse aber mit new aufruft.
	 */
	public function __construct()
	{
		parent::__construct();
	}

	/**
	 * Zeigt die Seite, verarbeitet die Knöpfe oder liefert die Postliste aus.
	 *
	 * @param mixed $dc Der Data Container; wird nicht ausgewertet
	 *
	 * @return string Die Seite als HTML; leer, wenn der Aufruf nicht dieser Seite gilt
	 *
	 * @throws AccessDeniedException Wenn dem Benutzer das Recht „Serienschreiben versenden“ fehlt
	 * @throws ResponseException     Mit der Excel-Datei, wenn die Postliste heruntergeladen wird
	 */
	public function versand($dc = null): string
	{
		if ('schreiben' !== Input::get('key'))
		{
			return '';
		}

		self::pruefeRecht();

		$strZurueck = self::zurueck();
		$arrVorlage = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_schreiben WHERE id = ?")->execute((int) Input::get('id'))->fetchAssoc();

		if (!$arrVorlage)
		{
			Message::addError('Die Vorlage gibt es nicht (mehr).');
			Controller::redirect($strZurueck);
		}

		$arrMaengel = self::maengel($arrVorlage);
		$arrListe = $arrMaengel ? array() : Empfaenger::lies($arrVorlage);
		$strStand = Empfaenger::stand($arrListe);
		$blnFreigegeben = (int) $arrVorlage['testversand'] > 0 && $arrVorlage['testStand'] === $strStand;
		$blnWeiter = false;

		if (self::FORMULAR === Input::post('FORM_SUBMIT') && !$arrMaengel)
		{
			switch (Input::post('aktion'))
			{
				case 'test':
					self::test($arrVorlage, $arrListe, $strStand);
					Controller::reload();

				case 'senden':
					if (Empfaenger::automatisch((string) $arrVorlage['regel']))
					{
						Message::addError('Diese Vorlage verschickt Contao bei der Aufnahme selbst; einen Serienversand gibt es dafür nicht.');
						Controller::reload();
					}

					if (!$blnFreigegeben)
					{
						Message::addError('Erst die Test-E-Mail schicken: Ohne sie, oder wenn sich die Empfänger seitdem geändert haben, lässt sich nicht versenden.');
						Controller::reload();
					}

					$arrPaket = Versand::paket($arrVorlage, $arrListe);
					$arrListe = Empfaenger::lies($arrVorlage);

					if ($arrPaket['offen'] > 0)
					{
						$blnWeiter = true;
						Message::addInfo($arrPaket['gesendet'].' Schreiben verschickt'.($arrPaket['fehler'] ? ', '.$arrPaket['fehler'].' gescheitert' : '').'; noch '.$arrPaket['offen'].' offen. Es geht von selbst weiter.');
						break;
					}

					self::abschliessen($arrVorlage, $arrListe);
					Controller::reload();

				case 'wiederholen':
					$intGeloescht = Database::getInstance()->prepare("DELETE FROM tl_fernschach_spieler_mails WHERE schreiben = ? AND sent_state = ''")->execute((int) $arrVorlage['id'])->affectedRows;
					Message::addConfirmation($intGeloescht.' gescheiterte Schreiben sind wieder offen und gehen beim nächsten Versand mit.');
					Controller::reload();

				case 'postliste':
					self::postliste($arrVorlage, $arrListe);
			}
		}

		$arrBeispiel = Versand::beispiel($arrListe) ?? Empfaenger::muster($arrVorlage);
		$objVorlage = new BackendTemplate('be_fernschach_schreiben');
		$objVorlage->automatisch = Empfaenger::automatisch((string) $arrVorlage['regel']);
		$objVorlage->m = static function ($varWert): string { return htmlspecialchars((string) $varWert, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'); };
		$objVorlage->euro = static function (int $intCent): string { return Platzhalter::euro($intCent).' €'; };
		$objVorlage->zurueck = StringUtil::ampersand($strZurueck);
		$objVorlage->aktion = StringUtil::ampersand((string) Environment::get('request'));
		$objVorlage->token = Scope::getRequestToken();
		$objVorlage->meldungen = Message::generate();
		$objVorlage->formular = self::FORMULAR;
		$objVorlage->vorlage = $arrVorlage;
		$objVorlage->regel = Empfaenger::REGELN[$arrVorlage['regel']] ?? '';
		$objVorlage->maengel = $arrMaengel;
		$objVorlage->liste = $arrListe;
		$objVorlage->zahlen = Empfaenger::zaehle($arrListe);
		$objVorlage->freigegeben = $blnFreigegeben;
		$objVorlage->standGeaendert = (int) $arrVorlage['testversand'] > 0 && !$blnFreigegeben;
		$objVorlage->testAn = '' !== (string) $arrVorlage['testAn'] ? (string) $arrVorlage['testAn'] : self::benutzerAdresse();
		$objVorlage->weiter = $blnWeiter;
		$objVorlage->anhang = '' !== (string) $arrVorlage['anhang'] ? basename(Versand::anhang($arrVorlage)) : '';
		$objVorlage->beispiel = $arrBeispiel;
		$objVorlage->nachricht = null !== $arrBeispiel ? Versand::nachricht($arrVorlage, $arrBeispiel, Versand::einstellungen()) : null;
		$objVorlage->anschrift = static function (array $arrSpieler): string { return Versand::anschrift($arrSpieler); };

		return $objVorlage->parse();
	}

	/**
	 * Prüft, ob der Benutzer Serienschreiben versenden darf.
	 *
	 * @throws AccessDeniedException Wenn das Recht fehlt
	 */
	public static function pruefeRecht(): void
	{
		$objBenutzer = BackendUser::getInstance();

		if (!$objBenutzer instanceof BackendUser || (!$objBenutzer->isAdmin && !$objBenutzer->hasAccess('schreiben', 'fernschach_spieler')))
		{
			throw new AccessDeniedException('Für die Serienschreiben fehlt das Recht „Serienschreiben versenden“.');
		}
	}

	/**
	 * Sucht, was an der Vorlage oder den Einstellungen für den Versand fehlt.
	 *
	 * @param array<string, mixed> $arrVorlage Die Vorlage
	 *
	 * @return list<string> Die Mängel; leer, wenn versendet werden kann
	 */
	public static function maengel(array $arrVorlage): array
	{
		$arrMaengel = array();
		$strText = (string) $arrVorlage['text'].' '.(string) $arrVorlage['betreff'];
		$arrEinstellungen = Versand::einstellungen();

		if (!isset(Empfaenger::REGELN[$arrVorlage['regel']]))
		{
			$arrMaengel[] = 'In der Vorlage ist keine Empfängerregel gewählt.';
		}

		if ((int) $arrVorlage['beitragsjahr'] < 2000)
		{
			$arrMaengel[] = 'In der Vorlage fehlt das Beitragsjahr.';
		}

		if ('' === trim((string) $arrVorlage['betreff']) || '' === trim(strip_tags((string) $arrVorlage['text'])))
		{
			$arrMaengel[] = 'In der Vorlage fehlen Betreff oder Text.';
		}

		if (false !== strpos($strText, '##einzugsdatum##') && (int) $arrVorlage['einzugsdatum'] <= 0)
		{
			$arrMaengel[] = 'Der Text nennt ##einzugsdatum##, in der Vorlage ist aber kein Einzugsdatum eingetragen.';
		}

		if (false !== strpos($strText, '##absenderblock##') && '' === $arrEinstellungen['absenderblock'])
		{
			$arrMaengel[] = 'Der Text nennt ##absenderblock##, in den Einstellungen (Fernschach-Verwaltung) ist aber kein Absenderblock eingetragen.';
		}

		if (false !== strpos($strText, '##glaeubiger_id##') && '' === $arrEinstellungen['glaeubigerId'])
		{
			$arrMaengel[] = 'Der Text nennt ##glaeubiger_id##, in den Einstellungen (SEPA-Lastschrift) ist aber keine Gläubiger-ID eingetragen.';
		}

		if ('' !== (string) $arrVorlage['anhang'] && '' === Versand::anhang($arrVorlage))
		{
			$arrMaengel[] = 'Die Datei für den Anhang fehlt in der Dateiverwaltung.';
		}

		return $arrMaengel;
	}

	/**
	 * Schickt die Test-E-Mail und merkt sich bei Erfolg den Stand als Freigabe.
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage
	 * @param array<int, array<string, mixed>> $arrListe   Die Empfänger
	 * @param string                           $strStand   Kennung des Stands aus Empfaenger::stand()
	 */
	private static function test(array $arrVorlage, array $arrListe, string $strStand): void
	{
		$strAn = trim(StringUtil::decodeEntities((string) Input::post('testAn')));

		// isEmail() liefert in Contao 4.13 eine Zahl (preg_match), daher der Vergleich
		if (!Validator::isEmail($strAn) == true)
		{
			Message::addError('Für die Test-E-Mail fehlt eine gültige Adresse.');

			return;
		}

		$strFehler = Versand::test($arrVorlage, $arrListe, $strAn);

		if ('' !== $strFehler)
		{
			Message::addError('Die Test-E-Mail ließ sich nicht verschicken: '.$strFehler);
			Versand::log('Test-E-Mail zum Serienschreiben „'.$arrVorlage['name'].'“ an '.$strAn.' gescheitert: '.$strFehler, true);

			return;
		}

		Database::getInstance()->prepare("UPDATE tl_fernschach_schreiben SET testversand = ?, testStand = ?, testAn = ? WHERE id = ?")->execute(time(), $strStand, $strAn, (int) $arrVorlage['id']);
		$arrGesamt = Empfaenger::zaehle($arrListe)['gesamt'];

		if (Empfaenger::automatisch((string) $arrVorlage['regel']))
		{
			Message::addConfirmation('Test-E-Mail an '.$strAn.' verschickt. Die Vorlage ist freigegeben; Contao verschickt sie ab jetzt bei jeder Aufnahme.');
			Versand::log('Test-E-Mail zur Vorlage „'.$arrVorlage['name'].'“ an '.$strAn.' (automatisches Schreiben)');

			return;
		}

		Message::addConfirmation('Test-E-Mail an '.$strAn.' verschickt: '.$arrGesamt['anzahl'].' Schreiben, Summe '.Platzhalter::euro($arrGesamt['cent']).' €. Nach Prüfung kann der Versand starten.');
		Versand::log('Test-E-Mail zum Serienschreiben „'.$arrVorlage['name'].'“ an '.$strAn.': '.$arrGesamt['anzahl'].' Schreiben, Summe '.Platzhalter::euro($arrGesamt['cent']).' Euro');
	}

	/**
	 * Beendet einen Versand: Bericht an den Präsidenten, Meldung und Protokoll.
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage
	 * @param array<int, array<string, mixed>> $arrListe   Die Empfänger nach dem letzten Paket
	 */
	private static function abschliessen(array $arrVorlage, array $arrListe): void
	{
		$arrZahlen = Empfaenger::zaehle($arrListe);
		$strText = 'Serienschreiben „'.$arrVorlage['name'].'“: '.$arrZahlen[Empfaenger::VERSENDET]['anzahl'].' per E-Mail verschickt, '.$arrZahlen[Empfaenger::FEHLER]['anzahl'].' gescheitert, '.$arrZahlen[Empfaenger::OHNE_EMAIL]['anzahl'].' ohne E-Mail-Adresse (Post).';
		$strFehler = Versand::bericht($arrVorlage, $arrListe, (string) $arrVorlage['testAn']);

		if ('' !== $strFehler)
		{
			Message::addError('Der Bericht an '.$arrVorlage['testAn'].' ließ sich nicht verschicken: '.$strFehler);
		}

		$arrZahlen[Empfaenger::FEHLER]['anzahl'] > 0 ? Message::addError($strText) : Message::addConfirmation($strText.('' === $strFehler ? ' Der Bericht ging an '.$arrVorlage['testAn'].'.' : ''));
		Versand::log($strText, $arrZahlen[Empfaenger::FEHLER]['anzahl'] > 0);
	}

	/**
	 * Liefert die Mitglieder ohne E-Mail-Adresse als Excel-Datei aus.
	 *
	 * Spalten wie vom Präsidenten verlangt: Name, Anschrift, Mitgliedsnummer,
	 * Beitrag, Mandat ja oder nein — die Anschrift in getrennten Spalten, damit
	 * sich ein Serienbrief in Word daraus machen lässt.
	 *
	 * @param array<string, mixed>             $arrVorlage Die Vorlage (für den Dateinamen)
	 * @param array<int, array<string, mixed>> $arrListe   Die Empfänger
	 *
	 * @throws ResponseException Immer, mit der Datei als Antwort
	 */
	private static function postliste(array $arrVorlage, array $arrListe): void
	{
		$objMappe = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$objBlatt = $objMappe->getActiveSheet();
		$objBlatt->setTitle('Postversand');
		$objBlatt->fromArray(array('Nachname', 'Vorname', 'Straße', 'Adresszusatz', 'PLZ', 'Ort', 'Mitgliedsnummer', 'Beitrag', 'SEPA-Mandat'), null, 'A1');
		$objBlatt->getStyle('A1:I1')->getFont()->setBold(true);
		$intZeile = 1;

		foreach ($arrListe as $arrEintrag)
		{
			if (Empfaenger::OHNE_EMAIL !== $arrEintrag['status'])
			{
				continue;
			}

			++$intZeile;
			$arrSpieler = $arrEintrag['spieler'];
			$objBlatt->fromArray(array((string) $arrSpieler['nachname'], (string) $arrSpieler['vorname'], (string) $arrSpieler['strasse'], (string) $arrSpieler['adresszusatz']), null, 'A'.$intZeile);
			// PLZ und Mitgliedsnummer als Text, sonst verliert „01234“ die führende Null
			$objBlatt->setCellValueExplicit('E'.$intZeile, (string) $arrSpieler['plz'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
			$objBlatt->setCellValue('F'.$intZeile, (string) $arrSpieler['ort']);
			$objBlatt->setCellValueExplicit('G'.$intZeile, (string) $arrSpieler['memberId'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
			$objBlatt->setCellValue('H'.$intZeile, $arrEintrag['beitragCent'] / 100);
			$objBlatt->setCellValue('I'.$intZeile, $arrEintrag['sepa'] ? 'ja' : 'nein');
		}

		$objBlatt->getStyle('H2:H'.max(2, $intZeile))->getNumberFormat()->setFormatCode('#,##0.00 "€"');

		foreach (range('A', 'I') as $strSpalte)
		{
			$objBlatt->getColumnDimension($strSpalte)->setAutoSize(true);
		}

		ob_start();
		\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objMappe, 'Xlsx')->save('php://output');
		$strDatei = (string) ob_get_clean();

		$strName = 'Postversand_'.(int) $arrVorlage['beitragsjahr'].'_'.preg_replace('/[^A-Za-z0-9]+/', '_', StringUtil::generateAlias(StringUtil::decodeEntities((string) $arrVorlage['name']))).'.xlsx';
		$objAntwort = new Response($strDatei);
		$objAntwort->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		$objAntwort->headers->set('Content-Disposition', 'attachment; filename="'.$strName.'"');

		throw new ResponseException($objAntwort);
	}

	/**
	 * Liefert die Adresse zurück zur Liste der Vorlagen.
	 *
	 * @return string Die aktuelle Adresse ohne key und id
	 */
	private static function zurueck(): string
	{
		return (string) preg_replace('/&(amp;)?(key|id)=[^&]*/', '', (string) Environment::get('request'));
	}

	/**
	 * Liefert die Adresse des angemeldeten Benutzers als Vorgabe für die Test-E-Mail.
	 *
	 * @return string Die Adresse; leer ohne Benutzer
	 */
	private static function benutzerAdresse(): string
	{
		$objBenutzer = BackendUser::getInstance();

		return $objBenutzer instanceof BackendUser ? (string) $objBenutzer->email : '';
	}
}
