<?php

/**
 * FW-CorePatches
 *
 * Ablage: modules_v4/FW-CorePatches/SitemapUrl/SitemapUrl.php
 */

declare(strict_types=1);

namespace FrankWarius\CorePatches;

use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Registry;

/**
 * Liefert die Sitemap-Übersicht unter /newsitemap.xml aus statt unter
 * /sitemap.xml.
 *
 * Hintergrund: Die Google Search Console nimmt unter dieser Domain die
 * Adresse /sitemap.xml nicht mehr an.
 */
final class SitemapUrl implements Patch
{
    private const string ADRESSE = '/newsitemap.xml';
    private const string ROUTE   = 'sitemap-index';

    /**
     * 2.2: Der Router ist Aura.Router. Die Route "sitemap-index" legt
     * SiteMapModule::boot() an; Kernmodule booten vor eigenen Modulen.
     * Aura erlaubt weder einen zweiten Eintrag unter demselben Namen noch
     * das Aendern des Pfads. Deshalb wird der Eintrag entfernt und mit
     * demselben Handler unter der neuen Adresse neu angelegt.
     *
     * route('sitemap-index') liefert danach die neue Adresse, auch fuer
     * die robots.txt. Die alte Adresse ist nicht mehr erreichbar.
     */
    public function apply(ModuleCustomInterface $module): void
    {
        $map    = Registry::routeFactory()->routeMap();
        $routes = $map->getRoutes();

        // Sitemap-Modul deaktiviert: nichts zu tun.
        if (!isset($routes[self::ROUTE])) {
            return;
        }

        $handler = $routes[self::ROUTE]->handler;

        unset($routes[self::ROUTE]);
        $map->setRoutes($routes);
        $map->get(self::ROUTE, self::ADRESSE, $handler);
    }
}
