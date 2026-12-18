<?php

declare(strict_types=1);

/*
 * Fernschach-Verwaltung für Contao Open Source CMS
 * @author    Frank Hoppe
 * @license   LGPL-3.0-or-later
 */

namespace Schachbulle\ContaoFernschachBundle\Classes\Schreiben;

use Contao\Database;
use Contao\DataContainer;
use Contao\StringUtil;

/**
 * Callbacks der Tabelle tl_fernschach_schreiben (Vorlagen der Serienschreiben).
 */
class Vorlagen
{
	/**
	 * Lässt die Liste und das Bearbeiten nur zu, wer Serienschreiben versenden darf.
	 *
	 * Die Tabelle hängt im Modul Spieler; Zugriff auf das Modul allein soll
	 * nicht genügen, um Schreiben an alle Mitglieder zu verschicken.
	 *
	 * @param DataContainer|null $dc Der Data Container; wird nicht ausgewertet
	 */
	public function pruefeRecht(?DataContainer $dc = null): void
	{
		Seite::pruefeRecht();
	}

	/**
	 * Hebt nach dem Speichern die Freigabe auf.
	 *
	 * Wer Text, Betreff, Jahr oder Anhang ändert, soll vor dem Versand erneut
	 * eine Test-E-Mail sehen — sonst ginge an alle Mitglieder etwas hinaus,
	 * das der Präsident nie geprüft hat.
	 *
	 * @param DataContainer $dc Der Data Container mit der ID der Vorlage
	 */
	public function freigabeAufheben(DataContainer $dc): void
	{
		if (!$dc->id)
		{
			return;
		}

		Database::getInstance()->prepare("UPDATE tl_fernschach_schreiben SET testversand = 0, testStand = '' WHERE id = ?")->execute((int) $dc->id);
	}

	/**
	 * Beschriftet eine Vorlage in der Liste mit Regel, Jahr und Versandstand.
	 *
	 * @param array<string, mixed> $arrZeile Die Vorlage
	 *
	 * @return string HTML für die Listenzeile
	 */
	public function zeile(array $arrZeile): string
	{
		$intVersendet = (int) Database::getInstance()
			->prepare("SELECT COUNT(*) AS anzahl FROM tl_fernschach_spieler_mails WHERE schreiben = ? AND sent_state = '1'")
			->execute((int) $arrZeile['id'])
			->anzahl;

		$arrStand = array('Beitragsjahr '.(int) $arrZeile['beitragsjahr']);
		$arrStand[] = (int) $arrZeile['testversand'] > 0 ? 'getestet am '.date('d.m.Y', (int) $arrZeile['testversand']) : 'nicht getestet';
		$arrStand[] = $intVersendet.' verschickt';

		return '<strong>'.StringUtil::specialchars(StringUtil::decodeEntities((string) $arrZeile['name'])).'</strong>'
			.' <span class="tl_gray">['.StringUtil::specialchars(explode(':', Empfaenger::REGELN[$arrZeile['regel']] ?? '?')[0]).' · '.implode(' · ', $arrStand).']</span>';
	}

	/**
	 * Liefert die Empfängerregeln für die Auswahl.
	 *
	 * @return array<string, string> Regel => Beschreibung
	 */
	public function regeln(): array
	{
		return Empfaenger::REGELN;
	}

	/**
	 * Schlägt als Beitragsjahr das laufende vor, im Dezember schon das nächste.
	 *
	 * Text 1 und 2 gehen in der ersten Januarwoche hinaus; vorbereitet werden
	 * sie im Dezember.
	 *
	 * @param mixed $varWert Der gespeicherte Wert
	 *
	 * @return mixed Der gespeicherte Wert, oder der Vorschlag, wenn noch keiner gesetzt ist
	 */
	public function jahrVorschlagen($varWert)
	{
		if ((int) $varWert > 0)
		{
			return $varWert;
		}

		return (int) date('Y') + (12 === (int) date('n') ? 1 : 0);
	}

	/**
	 * Zeigt ein fehlendes Einzugsdatum als leeres Feld statt als 01.01.1970.
	 *
	 * Die Spalte ist eine Zahl, „kein Datum“ steht dort als 0. Das Datumsfeld
	 * von Contao wandelt aber jeden Wert außer '' und null in ein Datum um, aus
	 * 0 wird so der 01.01.1970. Wer das Feld dann nicht leert, speichert einen
	 * Zeitpunkt vor 1970. Beim Speichern macht Contao aus dem leeren Feld
	 * wieder 0; die Spalte selbst muss deshalb nicht geändert werden.
	 *
	 * @param mixed $varWert Der gespeicherte Zeitstempel, 0 oder '' für keinen
	 *
	 * @return mixed Der Zeitstempel, oder '' wenn keiner gesetzt ist
	 */
	public function datumLeer($varWert)
	{
		return (int) $varWert > 0 ? $varWert : '';
	}
}
