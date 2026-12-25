<?php

/**
 * FW-WT23-Mods — eigene, dauerhafte Anpassungen an webtrees 2.3.
 *
 * Gilt für jedes Theme. Korrekturen an Gregs Code stehen direkt im Kern,
 * gekennzeichnet mit "*** Mod TT.MM.JJ:".
 *
 * Jede Anpassung liegt in einem eigenen Ordner (Ordner = Datei = Klasse) und
 * implementiert die Schnittstelle in Mod.php. Aktiv ist, was in mods() steht.
 * CSS und JS liegen unter resources/<Ordnername>/, weil die Asset-Route alles
 * unterhalb von resources/ ausliefert.
 *
 * Hat FW-WT23-CorePatches abgelöst, deren Anpassungen stehen seit 25.12.26
 * direkt im Kern. Begründungen in Notes.md.
 */

declare(strict_types=1);

namespace FrankWarius\Mods;

use Closure;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;

use function array_map;
use function implode;

// Module in modules_v4 bringen keinen Autoloader mit. Hier nur die
// gemeinsame Schnittstelle; alles Weitere lädt loadMod().
require_once __DIR__ . '/Mod.php';

return new class extends AbstractModule implements ModuleCustomInterface, ModuleGlobalInterface {
    use ModuleCustomTrait;

    /** @var array<Mod>|null */
    private array|null $mods = null;

    public function title(): string
    {
        return 'FW WT 2.3 Mods';
    }

    public function description(): string
    {
        return 'Eigene Anpassungen an webtrees, unabhängig vom Theme.';
    }

    /**
     * Die Asset-Route liefert jede Datei unterhalb dieses Ordners aus. Deshalb
     * liegen hier nur CSS und JS, je Mod in einem Unterordner — PHP-Code der
     * Mods liegt in deren eigenem Ordner neben module.php.
     */
    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    /**
     * Läuft über die Middleware BootModules, also nach LoadRoutes und vor
     * Router. Änderungen an der Routensammlung greifen daher noch.
     */
    public function boot(): void
    {
        foreach ($this->mods() as $mod) {
            $mod->apply($this);
        }
    }

    /**
     * Aus ModuleGlobalInterface. Im Layout nach den Stylesheets des Themes,
     * vor den Skripten — Leaflet ist hier noch nicht geladen.
     */
    public function headContent(): string
    {
        return implode('', array_map(fn (Mod $mod): string => $mod->headContent($this->assetUrlFunction()), $this->mods()));
    }

    /**
     * Aus ModuleGlobalInterface. Im Layout nach vendor.min.js und
     * webtrees.min.js — Leaflet steht bereit.
     */
    public function bodyContent(): string
    {
        return implode('', array_map(fn (Mod $mod): string => $mod->bodyContent($this->assetUrlFunction()), $this->mods()));
    }

    /**
     * Aktive Mods, bewusst als Liste und nicht über eine Verzeichnissuche —
     * so ist auf einen Blick erkennbar, was läuft.
     *
     * @return array<Mod>
     */
    private function mods(): array
    {
        return $this->mods ??= [
            $this->loadMod('LeafletMapScale'),
        ];
    }

    /**
     * Lädt die Einsprungklasse eines Mods nach der Namenskonvention
     * Ordner = Datei = Klasse und gibt eine Instanz zurück.
     */
    private function loadMod(string $name): Mod
    {
        require_once __DIR__ . '/' . $name . '/' . $name . '.php';

        $className = __NAMESPACE__ . '\\' . $name;

        return new $className();
    }

    /**
     * assetUrl() stammt aus ModuleCustomTrait und steht nicht in
     * ModuleCustomInterface. Die Mods bekommen sie deshalb als Funktion.
     *
     * @return Closure(string): string
     */
    private function assetUrlFunction(): Closure
    {
        return fn (string $asset): string => $this->assetUrl($asset);
    }
};
