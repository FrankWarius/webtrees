<?php

/**
 * FW-CorePatches
 *
 * Einsprungklasse der Anpassung.
 *
 * Ablage: modules_v4/FW-CorePatches/RobotsTxt/RobotsTxt.php
 */

declare(strict_types=1);

namespace FrankWarius\CorePatches;

use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\View;

/**
 * Ersetzt die Vorlage für robots.txt.
 *
 * Gegenüber der Kernfassung: kein Block mit den 1.600 Einträgen aus
 * BAD_ROBOTS, dafür zusätzliche Sperren für Alt-Adressen, Listenseiten und
 * Ajax-Aufrufe, und Crawl-delay 2 statt 10.
 */
final class RobotsTxt implements Patch
{
    public function apply(ModuleCustomInterface $module): void
    {
        // Eigener Namensraum je Patch. View::registerNamespace() überschreibt
        // einen bereits belegten Namen kommentarlos — ein gemeinsamer Name
        // würde den jeweils zuvor registrierten Patch aushebeln.
        $namespace = $module->name() . '-RobotsTxt';

        View::registerNamespace($namespace, __DIR__ . '/views/');
        View::registerCustomView('::robots-txt', $namespace . '::robots-txt');
    }
}
