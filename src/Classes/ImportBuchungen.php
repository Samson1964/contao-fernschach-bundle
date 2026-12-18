<?php

namespace Schachbulle\ContaoFernschachBundle\Classes;

use Contao\Backend;
use Contao\BackendUser;
use Contao\Config;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Database;
use Contao\DropZone;
use Contao\Environment;
use Contao\File;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Schachbulle\ContaoFernschachBundle\Classes\Schreiben\Beitragsrechnung;

/**
 * Class ImportBuchungen
  */
class ImportBuchungen extends Backend
{

	/**
	 * Legt den Import an, ohne den Elternkonstruktor aufzurufen.
	 *
	 * Backend::__construct() würde den Benutzer importieren und die Datenbank
	 * verbinden; beides holt run() bei Bedarf selbst, daher bleibt der
	 * Konstruktor leer.
	 */
	function __construct()
	{
	}

	/**
	 * Importiert eine Buchungsliste aus einer oder mehreren CSV-Dateien.
	 *
	 * Zeigt ohne Absendung das Upload-Formular. Nach dem Absenden wird jede
	 * Zeile dem Spieler über Mitgliedsnummer (bzw. Name) zugeordnet und als
	 * Buchung ins Haupt-, Beitrags- oder Nenngeldkonto geschrieben (Spalte
	 * konto); eine Zeile mit id überschreibt die vorhandene Buchung.
	 *
	 * Seit 2.20.0 gilt die Regel des Präsidenten „je Mitglied und
	 * Beitragsjahr genau eine Rechnung“: Eine neue Soll-Buchung mit dem
	 * Verwendungszweck „Beitragsrechnung JJJJ“ im Beitragskonto wird
	 * übersprungen, wenn das Mitglied für das Jahr schon eine hat — auch aus
	 * einer früheren Zeile derselben Datei. So schadet es nicht, die
	 * Sollstellung versehentlich zweimal einzulesen, und wer zum 1. Januar
	 * eintritt, bekommt neben seiner ersten Rechnung keine zweite.
	 * Beitragsrechnungen, die im Hauptkonto landen, werden gemeldet: Die
	 * Serienschreiben suchen sie im Beitragskonto.
	 *
	 * @return string Das Formular; nach dem Import leitet die Methode zurück
	 *                zur Liste (Ausnahme von Contao), die Meldungen stehen dort
	 */
	public function run()
	{

		if(Input::get('key') != 'importBuchungen')
		{
			// Beenden, wenn der Parameter nicht übereinstimmt
			return '';
		}

		// Objekt BackendUser importieren
		$this->import(BackendUser::class,'User');
		$class = $this->User->uploader;

		// Contao merkt sich am Benutzer, welchen Datei-Uploader er benutzt. Dort
		// steht ein Klassenname ohne Namensraum ("DropZone"), den es als
		// globalen Alias nur bis Contao 4.13 gab. Fällt die Prüfung deshalb
		// negativ aus, greift derselbe Standard wie im Contao-Kern.
		if (!$class || !class_exists($class))
		{
			$class = DropZone::class;
		}

		$objUploader = new $class();

		// Formular wurde abgeschickt, Wortliste importieren
		if (Input::post('FORM_SUBMIT') == 'tl_fernschach_import_buchungen')
		{
			$arrUploaded = $objUploader->uploadTo('system/tmp');

			if(empty($arrUploaded))
			{
				Message::addError($GLOBALS['TL_LANG']['ERR']['all_fields']);
				$this->reload();
			}

			$this->import(Database::class);
			$importdatum = time(); // Importdatum setzen

			foreach ($arrUploaded as $txtFile)
			{
				$objFile = new File($txtFile);

				if ($objFile->extension != 'csv')
				{
					Message::addError(sprintf($GLOBALS['TL_LANG']['ERR']['filetype'], $objFile->extension));
					continue;
				}

				//Scope::logToFile('Importiere Datei: '.$txtFile,'fernschach-verwaltung.log');
				$resFile = $objFile->handle;
				$record_count = 0;
				$neu_count = 0;
				$update_count = 0;
				$arrUebersprungen = array(); // Beitragsrechnungen, die es für das Jahr schon gab
				$intImHauptkonto = 0; // Beitragsrechnungen ohne Spalte konto=b
				$kopf = array(); // Nimmt die Spaltennamen aus Zeile 1 auf
				$start = microtime(true);

				while(!feof($resFile))
				{
					//$zeile = trim(fgets($resFile));
					$zeile = self::remove_utf8_bom(trim(fgets($resFile)));
					if($zeile) // nur nichtleere Zeilen berücksichtigen
					{
						$spalte = explode(';', $zeile);
						if($record_count == 0)
						{
							// Kopfzeile auslesen
							$kopf = $spalte;
							//Scope::logToFile('Lese Kopfzeile '.$record_count.': '.$zeile,'fernschach-verwaltung.log');
							for($x = 0; $x < count($kopf); $x++)
							{
								$kopf[$x] = trim($kopf[$x]);
							}
						}
						else
						{
							//Scope::logToFile('Importiere Datenzeile '.$record_count.': '.$zeile,'fernschach-verwaltung.log');
							// Datensatz auslesen
							$set = array();
							$mitgliedsdaten = array();
							for($x = 0; $x < count($spalte); $x++)
							{
								$spalte[$x] = trim($spalte[$x]);
								if(isset($kopf[$x]))
								{
									switch($kopf[$x])
									{
										case 'konto':
											$set['konto'] = trim($spalte[$x]); break;
										case 'betrag':
											$set['betrag'] = (double)str_replace(',', '.', $spalte[$x]); break;
										case 'typ':
											$set['typ'] = substr(trim($spalte[$x]), 0, 1); break;
										case 'art':
											$set['art'] = trim($spalte[$x]); break;
										case 'kategorie':
											$set['kategorie'] = trim($spalte[$x]); break;
										case 'markierung':
											$set['markierung'] = trim($spalte[$x]); break;
										case 'reset':
											$set['saldoReset'] = trim($spalte[$x]); break;
										case 'datum':
											$set['datum'] = strtotime(str_replace('.', '-', $spalte[$x])); break;
										case 'verwendungszweck':
											$set['verwendungszweck'] = trim($spalte[$x]); break;
										case 'turnier':
											$set['turnier'] = self::getTurnierId($spalte[$x]); break; // Turnier ggfs. erstellen
										case 'comment':
											$set['comment'] = trim($spalte[$x]); break;
										case 'published':
											$set['published'] = trim($spalte[$x]); break;
										case 'id':
											$set['id'] = (int)$spalte[$x]; break;
										// Die nächsten 3 Felder müssen noch aufgelöst werden, um eine pid zu ermitteln
										case 'memberid':
											$set['memberId'] = trim($spalte[$x]); break;
										case 'nachname':
											$set['nachname'] = trim($spalte[$x]); break;
										case 'vorname':
											$set['vorname'] = trim($spalte[$x]); break;
										case 'iccfid':
											$set['memberInternationalId'] = trim($spalte[$x]); break;
										default:
									}
								}
							}

							// Kontotyp setzen
							if(!empty($set['konto']))
							{
								switch($set['konto'])
								{
									case 'n': $konto = '_nenngeld'; break;
									case 'b': $konto = '_beitrag'; break;
									default: $konto = ''; break;
								}
							}
							else
							{
								$konto = '';
							}

							// Buchungsbetrag und -typ ggfs. korrigieren. Fehlende Spalten gelten als
							// leer; unter PHP 8 gäbe sonst jede Zeile Warnungen (die Sollstellung
							// kommt meist ohne typ, nachname und vorname)
							$set['typ'] = $set['typ'] ?? '';
							if($set['typ'])
							{
								// Vorzeichen entfernen, da Buchungstyp gesetzt ist
								$set['betrag'] = abs($set['betrag']);
							}
							else
							{
								// Buchungstyp setzen, da nicht vorhanden
								if($set['betrag'] >= 0) $set['typ'] = 'h';
								else
								{
									$set['betrag'] = abs($set['betrag']);
									$set['typ'] = 's';
								}
							}

							// Datensatz-id prüfen
							if(!isset($set['id']))
							{
								// id ist nicht gesetzt, Spalte löschen
								unset($set['id']);
							}

							// memberId, nachname, vorname, memberInternationalId in eine pid auflösen
							if(!isset($set['memberInternationalId'])) $set['memberInternationalId'] = '';
							$set['pid'] = self::getSpielerId($set['memberId'] ?? '', $set['nachname'] ?? '', $set['vorname'] ?? '', $set['memberInternationalId']);
							// Felder löschen, da in tl_fernschach_spieler_konto unerwünscht
							unset($set['konto']);
							unset($set['memberId']);
							unset($set['memberInternationalId']);
							unset($set['nachname']);
							unset($set['vorname']);

							// Turnierzuordnung prüfen
							//if(!isset($set['turnier']))
							//{
							//	// Feld turnier ist nicht definiert, Feld verwendungszweck verwenden wenn vorhanden
							//	if(!isset($set['verwendungszweck']))
							//	{
							//		$set['turnier'] = 0; // Felder turnier und verwendungszweck sind nicht definiert
							//	}
							//	else
							//	{
							//		$set['turnier'] = self::getTurnierId($set['verwendungszweck']); // Turnier ggfs. erstellen
							//	}
							//}

							$set['tstamp'] = time(); // Änderungsdatum setzen
							$set['importDate'] = $importdatum; // Importzeitpunkt setzen

							// Je Mitglied und Beitragsjahr genau eine Beitragsrechnung
							$intRechnungsjahr = Beitragsrechnung::jahrAus($set['verwendungszweck'] ?? '');

							if($set['pid'] && !isset($set['id']) && null !== $intRechnungsjahr && 's' === $set['typ'])
							{
								if('_beitrag' === $konto && Beitragsrechnung::vorhanden((int) $set['pid'], $intRechnungsjahr))
								{
									$arrUebersprungen[] = self::spielerName((int) $set['pid']).' ('.$intRechnungsjahr.')';
									$record_count++;
									continue;
								}

								if('' === $konto)
								{
									$intImHauptkonto++;
								}
							}

							if($set['pid'])
							{
								// Buchung eintragen, wenn ein Spieler zugeordnet werden konnte
								//Scope::logToFile('Set-Array Update tl_fernschach_spieler_konto:','fernschach-verwaltung.log');
								//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
								// Neuer Datensatz
								if(isset($set['id']))
								{
									$objInsert = Database::getInstance()->prepare("UPDATE tl_fernschach_spieler_konto".$konto." %s WHERE id = ?")
									                                     ->set($set)
									                                     ->execute($set['id']);
									Scope::createVersion('tl_fernschach_spieler_konto'.$konto, $set['id']);
									$neu_count++;
								}
								else
								{
									$objInsert = Database::getInstance()->prepare("INSERT INTO tl_fernschach_spieler_konto".$konto." %s")
									                                     ->set($set)
									                                     ->execute();
									$neu_count++;
								}
							}
							else
							{
								//Scope::logToFile('Set-Array Update failed tl_fernschach_spieler_konto - pid not found:','fernschach-verwaltung.log');
								//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
							}
						}
						$record_count++;
					}
				}

				$dauer = sprintf('%f0.4', microtime(true) - $start);
				Scope::log('Buchungsimport aus Datei '.$objFile->name.' - '.($neu_count+$update_count).' Datensätze - '.$neu_count.' neu, '.$update_count.' überschrieben, '.count($arrUebersprungen).' Beitragsrechnungen übersprungen - Dauer: '.$dauer.'s', __METHOD__, ContaoContext::GENERAL);

				Message::addConfirmation($objFile->name.': '.$neu_count.' Buchungen eingelesen.');

				if($arrUebersprungen)
				{
					Message::addInfo(count($arrUebersprungen).' Beitragsrechnungen übersprungen, weil es für das Jahr schon eine gibt: '.implode(', ', array_slice($arrUebersprungen, 0, 30)).(count($arrUebersprungen) > 30 ? ' …' : ''));
				}

				if($intImHauptkonto)
				{
					Message::addError($intImHauptkonto.' Beitragsrechnungen stehen jetzt im Hauptkonto. Die Serienschreiben suchen sie im Beitragskonto: in der Datei die Spalte konto mit dem Wert b angeben oder die Buchungen verschieben.');
				}
			}

			// Cookie setzen und zurückkehren zur Adressenliste (key=import aus URL entfernen)
			System::setCookie('BE_PAGE_OFFSET', 0, 0);
			$this->redirect(str_replace('&key=importBuchungen', '', Environment::get('request')));
		}

		// Return form
		return '
<div id="tl_buttons">
<a href="'.StringUtil::ampersand(str_replace('&key=importBuchungen', '', Environment::get('request'))).'" class="header_back" title="'.StringUtil::specialchars($GLOBALS['TL_LANG']['MSC']['backBTTitle']).'" accesskey="b">'.$GLOBALS['TL_LANG']['MSC']['backBT'].'</a>
</div>

'.Message::generate().'

<form action="'.StringUtil::ampersand(Environment::get('request'), true).'" id="tl_fernschach_import" class="tl_form tl_edit_form" method="post" enctype="multipart/form-data">

<div class="tl_formbody_edit">
	<input type="hidden" name="FORM_SUBMIT" value="tl_fernschach_import_buchungen">
	<input type="hidden" name="REQUEST_TOKEN" value="' . Scope::getRequestToken() . '">
	<input type="hidden" name="MAX_FILE_SIZE" value="' . Config::get('maxFileSize') . '">

	<h2 class="sub_headline">'.$GLOBALS['TL_LANG']['tl_fernschach_buchungen_import']['headline'].'</h2>
	<p style="margin: 18px;">'.$GLOBALS['TL_LANG']['tl_fernschach_buchungen_import']['format'].'

	<div class="tl_tbox">
		<div class="widget">
			<h3>'.$GLOBALS['TL_LANG']['MSC']['source'][0].'</h3>'.$objUploader->generateMarkup().(isset($GLOBALS['TL_LANG']['MSC']['source'][1]) ? '
			<p class="tl_help tl_tip">'.$GLOBALS['TL_LANG']['MSC']['source'][1].'</p>' : '').'
		</div>
	</div>
</div>

<div class="tl_formbody_submit">

<div class="tl_submit_container">
  <input type="submit" name="save" id="save" class="tl_submit" accesskey="s" value="'.StringUtil::specialchars($GLOBALS['TL_LANG']['MSC']['tw_import'][0]).'">
</div>

</div>
</form>
</div>';


	}

	/**
	 * Prüft, ob eine Zeichenkette gültiges UTF-8 ist.
	 *
	 * Geht die Bytes einzeln durch und prüft die Folgebytes jeder
	 * Mehrbytefolge; überlange Kodierungen (C0, C1) und Werte jenseits von
	 * U+10FFFF (ab F5) gelten als ungültig. Der Import ruft die Methode derzeit
	 * nicht auf; sie bleibt für Dateien in Windows-1252 stehen.
	 *
	 * @param string $str Der zu prüfende Text, etwa eine Zeile der CSV-Datei
	 *
	 * @return bool true bei gültigem UTF-8 (auch bei reinem ASCII), sonst false
	 */
	public function is_utf8($str)
	{
	    $strlen = strlen($str);
	    for ($i = 0; $i < $strlen; $i++) {
	        $ord = ord($str[$i]);
	        if ($ord < 0x80) continue; // 0bbbbbbb
	        elseif (($ord & 0xE0) === 0xC0 && $ord > 0xC1) $n = 1; // 110bbbbb (exkl C0-C1)
	        elseif (($ord & 0xF0) === 0xE0) $n = 2; // 1110bbbb
	        elseif (($ord & 0xF8) === 0xF0 && $ord < 0xF5) $n = 3; // 11110bbb (exkl F5-FF)
	        else return false; // ungültiges UTF-8-Zeichen
	        for ($c=0; $c<$n; $c++) // $n Folgebytes? // 10bbbbbb
	            if (++$i === $strlen || (ord($str[$i]) & 0xC0) !== 0x80)
	                return false; // ungültiges UTF-8-Zeichen
	    }
	    return true; // kein ungültiges UTF-8-Zeichen gefunden
	}

	/**
	 * Liefert Name und Mitgliedsnummer eines Spielers für eine Meldung.
	 *
	 * @param int $intId ID des Spielers
	 *
	 * @return string Etwa „Muster, Max (12345)“; die ID, wenn es den Spieler nicht gibt
	 */
	private static function spielerName(int $intId): string
	{
		$objSpieler = Database::getInstance()->prepare("SELECT nachname, vorname, memberId FROM tl_fernschach_spieler WHERE id = ?")->execute($intId);

		if (!$objSpieler->numRows)
		{
			return 'ID '.$intId;
		}

		return trim($objSpieler->nachname.', '.$objSpieler->vorname, ', ').' ('.$objSpieler->memberId.')';
	}

	/**
	 * Funktion getTurnierId
	 * =====================
	 * Ermittelt zu einem Turniernamen die ID des Turniers. Existiert der Name noch nicht, wird das Turnier neu angelegt
	 *
	 * @param string $string Name des Turniers
	 *
	 * @return int ID des Turniers; 0 ohne Namen
	 */
	function getTurnierId($string)
	{
		if(!$string) return 0; // Kein Turniername, deshalb keine Zuordnung

		$objResult = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_turniere WHERE title = ?")
		                                     ->limit(1)
		                                     ->execute($string);

		if($objResult->numRows)
		{
			// Turnier ist vorhanden
			return $objResult->id;
		}
		else
		{
			// Turnier nicht vorhanden, neu anlegen
			$set = array
			(
				'tstamp'    => time(),
				'title'     => $string,
				'published' => '',
			);
			//Scope::logToFile('Set-Array Insert tl_fernschach_turniere:','fernschach-verwaltung.log');
			//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
			// Neues Turnier
			$objInsert = Database::getInstance()->prepare("INSERT INTO tl_fernschach_turniere %s")
			                                     ->set($set)
			                                     ->execute();
			return $objInsert->insertId;
		}

	}

	/**
	 * Funktion getSpielerId
	 * =====================
	 * Ermittelt zu einem Mitgliedsnummer, einem Vor- und Nachnamen die ID des Spielers. Existiert der Spieler noch nicht, wird er neu angelegt
	 *
	 * @param int|string $memberId              Mitgliedsnummer
	 * @param string     $nachname              Nachname
	 * @param string     $vorname               Vorname
	 * @param string     $memberInternationalId ICCF-Nummer
	 *
	 * @return int ID des Spielers; 0, wenn keine Angabe eine Zuordnung erlaubt
	 */
	function getSpielerId($memberId, $nachname, $vorname, $memberInternationalId)
	{
		if(!$memberId && !$nachname && !$vorname && !$memberInternationalId) return 0; // Kein Spieler zuordenbar

		if($memberId)
		{
			// Nach BdF-Mitgliedsnummer suchen
			$objResult = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE memberId = ?")
			                                     ->limit(1)
			                                     ->execute($memberId);
			if($objResult->numRows)
			{
				// Spieler ist vorhanden
				return $objResult->id;
			}
			else
			{
				// Spieler nicht vorhanden, neu anlegen
				$set = array
				(
					'tstamp'                => time(),
					'memberId'              => $memberId ? $memberId : '',
					'memberInternationalId' => $memberInternationalId ? $memberInternationalId : '',
					'nachname'              => $nachname ? $nachname : '?',
					'vorname'               => $vorname ? $vorname : '?',
					'published'             => '',
				);
				//Scope::logToFile('Set-Array Insert tl_fernschach_spieler:','fernschach-verwaltung.log');
				//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
				// Neues Turnier
				$objInsert = Database::getInstance()->prepare("INSERT INTO tl_fernschach_spieler %s")
				                                     ->set($set)
				                                     ->execute();
				Scope::log('Fernschach-Verwaltung: Neuer Spieler aus Buchungsimport -> '.$set['nachname'].','.$set['vorname'], __METHOD__, ContaoContext::GENERAL);
				return $objInsert->insertId;
			}
		}
		else
		{
			if($memberInternationalId)
			{
				// Nach ICCF-Mitgliedsnummer suchen
				$objResult = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE memberInternationalId = ?")
				                                     ->limit(1)
				                                     ->execute($memberInternationalId);
				if($objResult->numRows)
				{
					// Spieler ist vorhanden
					return $objResult->id;
				}
				else
				{
					// Spieler nicht vorhanden, neu anlegen
					$set = array
					(
						'tstamp'                => time(),
						'memberId'              => $memberId ? $memberId : self::setMemberId(),
						'memberInternationalId' => $memberInternationalId ? $memberInternationalId : '',
						'nachname'              => $nachname ? $nachname : '?',
						'vorname'               => $vorname ? $vorname : '?',
						'published'             => '',
					);
					//Scope::logToFile('Set-Array Insert tl_fernschach_spieler:','fernschach-verwaltung.log');
					//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
					// Neues Turnier
					$objInsert = Database::getInstance()->prepare("INSERT INTO tl_fernschach_spieler %s")
					                                     ->set($set)
					                                     ->execute();
					Scope::log('Fernschach-Verwaltung: Neuer Spieler aus Buchungsimport -> '.$set['nachname'].','.$set['vorname'], __METHOD__, ContaoContext::GENERAL);
					return $objInsert->insertId;
				}
			}
			else
			{
				// Mitgliedsnummer nicht vorhanden, deshalb nach Namen suchen (Vorhandensein des Namens wurde oben schon geprüft)
				$objResult = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE nachname = ? AND vorname = ?")
				                                     ->limit(1)
				                                     ->execute($nachname, $vorname);
				if($objResult->numRows)
				{
					// mind. 1 Spieler gefunden
					return $objResult->id;
				}
				else
				{
					// Spieler nicht vorhanden, neu anlegen
					$set = array
					(
						'tstamp'    => time(),
						'memberId'  => $memberId ? $memberId : self::setMemberId(),
						'nachname'  => $nachname,
						'vorname'   => $vorname,
						'published' => '',
					);
					//Scope::logToFile('Set-Array Insert tl_fernschach_spieler:','fernschach-verwaltung.log');
					//Scope::logToFile(print_r($set,true),'fernschach-verwaltung.log');
					// Neues Turnier
					$objInsert = Database::getInstance()->prepare("INSERT INTO tl_fernschach_spieler %s")
					                                     ->set($set)
					                                     ->execute();
					Scope::log('Fernschach-Verwaltung: Neuer Spieler aus Buchungsimport -> '.$set['nachname'].','.$set['vorname'], __METHOD__, ContaoContext::GENERAL);
					return $objInsert->insertId;
				}
			}
		}

	}

	/**
	 * Funktion setMemberId
	 * =====================
	 * Ermittelt eine neue temporäre Mitgliedsnummer mit Prefix z
	 *
	 * @return string Nächste freie Nummer der Form z1 bis z9999; z10000, wenn alle belegt sind
	 */
	function setMemberId()
	{
		// Nächste freie BdF-Mitgliedsnummer mit z am Anfang suchen (maximal bis z9999 suchen)
		for($x = 1; $x < 10000; $x++)
		{
			$objResult = Database::getInstance()->prepare("SELECT * FROM tl_fernschach_spieler WHERE memberId = ?")
			                                     ->execute('z'.$x);
			if(!$objResult->numRows)
			{
				return 'z'.$x; // freie Nummer gefunden
			}
		}
		return 'z10000';
	}

	/**
	 * Entfernt eine UTF-8-Byte-Order-Mark am Anfang des Textes.
	 *
	 * Excel speichert CSV-Dateien als „CSV UTF-8“ mit BOM; ohne diese Bereinigung
	 * hieße die erste Spalte der Kopfzeile nicht „konto“, sondern BOM + „konto“,
	 * und die Spalte würde nicht erkannt.
	 *
	 * @param string $text Eine Zeile der Datei; eine BOM kann nur die erste tragen
	 *
	 * @return string Der Text ohne BOM; unverändert, wenn keine da war
	 */
	function remove_utf8_bom($text)
	{
		$bom = pack('H*','EFBBBF');
		$text = preg_replace("/^$bom/", '', $text);
		return $text;
	}
}
