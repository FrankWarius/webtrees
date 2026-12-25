<?php

/**
 * FWMod-LeafletMapScale — Maßstabsbalken an jeder Leaflet-Karte, in jedem Theme.
 *
 * Leaflet (in vendor.min.js) bietet einen Maßstab als Control an, webtrees nutzt
 * ihn nicht. resources/js/LeafletMapScale.js hängt ihn per L.Map.addInitHook an
 * jede Karte, die danach erzeugt wird; deshalb über bodyContent(), nach
 * vendor.min.js. resources/css/LeafletMapScale.css rückt den Quellenhinweis nach
 * rechts, damit er den Balken auf schmalen Karten nicht überdeckt.
 *
 * Kein Eingriff in den Kern. Bricht, falls webtrees Karten künftig vor
 * bodyContent() aufbaut — Einzelheiten in Notes.md.
 */

declare(strict_types=1);

namespace FrankWarius\Mods;

use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;
use Fisharebest\Webtrees\Module\ModuleGlobalTrait;

use function e;

return new class extends AbstractModule implements ModuleCustomInterface, ModuleGlobalInterface {
    use ModuleCustomTrait;
    use ModuleGlobalTrait;

    public function title(): string
    {
        return 'FW Mod: Leaflet-Maßstab';
    }

    public function description(): string
    {
        return 'Maßstabsbalken an jeder Karte, in jedem Theme.';
    }

    /**
     * Nur dieser Ordner ist über die Asset-Route erreichbar, module.php und
     * Notes.md liegen außerhalb.
     */
    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    public function headContent(): string
    {
        return '<link rel="stylesheet" href="' . e($this->assetUrl('css/LeafletMapScale.css')) . '">';
    }

    public function bodyContent(): string
    {
        return '<script src="' . e($this->assetUrl('js/LeafletMapScale.js')) . '"></script>';
    }
};
