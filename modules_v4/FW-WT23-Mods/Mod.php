<?php

/**
 * Schnittstelle eines Mods in FW-WT23-Mods.
 *
 * apply() läuft in boot(), also nach dem Laden der Routen und vor dem Router.
 * headContent() und bodyContent() liefern HTML für die gleichnamigen Stellen
 * im Layout, für jedes Theme. Nicht gebrauchte Methoden geben '' zurück bzw.
 * tun nichts.
 */

declare(strict_types=1);

namespace FrankWarius\Mods;

use Closure;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;

interface Mod
{
    /**
     * Wird aus boot() des Moduls aufgerufen, also nach dem Laden der Routen
     * und vor deren Auswertung.
     */
    public function apply(ModuleCustomInterface $module): void;

    /**
     * Beitrag zu headContent(): nach den Stylesheets des Themes, vor den
     * Skripten.
     *
     * @param Closure(string): string $asset_url Pfad unter resources/ → URL
     */
    public function headContent(Closure $asset_url): string;

    /**
     * Beitrag zu bodyContent(): nach vendor.min.js und webtrees.min.js.
     *
     * @param Closure(string): string $asset_url Pfad unter resources/ → URL
     */
    public function bodyContent(Closure $asset_url): string;
}
