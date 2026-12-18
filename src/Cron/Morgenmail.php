<?php

declare(strict_types=1);

namespace Schachbulle\ContaoFernschachBundle\Cron;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Schachbulle\ContaoFernschachBundle\Classes\Antraege;

/**
 * Verschickt jeden Morgen um 8 Uhr die Liste der offenen Anträge.
 *
 * Empfänger sind Präsident und Turnierdirektor, eingetragen in den
 * Einstellungen. Ist nichts offen, geht keine E-Mail hinaus. Die Arbeit macht
 * @see \Schachbulle\ContaoFernschachBundle\Classes\Antraege::versende().
 */
class Morgenmail
{
	private ContaoFramework $framework;

	/**
	 * Nimmt das Contao-Framework entgegen.
	 *
	 * @param ContaoFramework $framework Wird gebraucht, damit der Cronjob auch
	 *                                   dann läuft, wenn ihn die Kommandozeile
	 *                                   und nicht eine Anfrage anstößt
	 */
	public function __construct(ContaoFramework $framework)
	{
		$this->framework = $framework;
	}

	/**
	 * Wird einmal am Tag ab 8 Uhr vom Contao-Cron aufgerufen.
	 *
	 * Der Zeitpunkt steht als Cron-Ausdruck „0 8 * * *“ in
	 * src/Resources/config/services.yaml. Pünktlich um 8 Uhr kommt die E-Mail
	 * nur, wenn auf dem Server ein Zeitplan contao:cron jede Minute aufruft.
	 * Ohne ihn stößt der erste Seitenaufruf nach 8 Uhr den Versand an; ein
	 * verpasster Termin wird also nachgeholt, aber nicht doppelt.
	 *
	 * Abgeschaltet ist der Versand, solange in den Einstellungen das Häkchen
	 * „Morgen-E-Mail verschicken“ fehlt. Von Hand lässt er sich trotzdem
	 * jederzeit über die Spielerliste auslösen.
	 *
	 * @return void
	 */
	public function onMorgen(): void
	{
		// Ohne initialisiertes Framework gibt es keine Contao-Datenbankverbindung.
		$this->framework->initialize();

		if (!Config::get('fernschach_morgenmail'))
		{
			return;
		}

		Antraege::versende();
	}
}
