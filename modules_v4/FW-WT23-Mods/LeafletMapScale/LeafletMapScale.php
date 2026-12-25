<?php

/**
 * Maßstabsbalken an jeder Leaflet-Karte, in jedem Theme.
 *
 * Leaflet (in vendor.min.js) bietet einen Maßstab als Control an, webtrees nutzt
 * ihn nicht ein. LeafletMapScale.js hängt ihn per L.Map.addInitHook an jede
 * Karte, die danach erzeugt wird; deshalb über bodyContent(), nach
 * vendor.min.js. LeafletMapScale.css rückt den Quellenhinweis nach rechts,
 * damit er den Balken auf schmalen Karten nicht überdeckt.
 *
 * Kein Eingriff in den Kern. Bricht, falls webtrees Karten künftig vor
 * bodyContent() aufbaut — Einzelheiten in Notes.md.
 */

declare(strict_types=1);

namespace FrankWarius\Mods;

use Closure;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;

use function e;

final class LeafletMapScale implements Mod
{
    public function apply(ModuleCustomInterface $module): void
    {
    }

    public function headContent(Closure $asset_url): string
    {
        return '<link rel="stylesheet" href="' . e($asset_url('LeafletMapScale/LeafletMapScale.css')) . '">';
    }

    public function bodyContent(Closure $asset_url): string
    {
        return '<script src="' . e($asset_url('LeafletMapScale/LeafletMapScale.js')) . '"></script>';
    }
}
