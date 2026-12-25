# FW-WT23-Mods — Notizen

Eigene Anpassungen an webtrees, unabhängig vom Theme. Hat
`FW-WT23-CorePatches` abgelöst, deren Anpassungen stehen seit 25.12.26
direkt im Kern.

Liegt im Modulwurzelverzeichnis, also nicht über die Asset-Route erreichbar.

## Aufbau

- `module.php` — Modulklasse mit `ModuleCustomInterface` und
  `ModuleGlobalInterface`, Liste der aktiven Mods in `mods()`.
- `Mod.php` — Schnittstelle je Mod: `apply()` aus `boot()`, Beiträge zu
  `headContent()` und `bodyContent()`.
- `<Mod>/<Mod>.php` — PHP-Code eines Mods, Ordner = Datei = Klasse.
- `resources/<Mod>/` — CSS und JS eines Mods.

Die Asset-Route (`ModuleCustomTrait::getAssetAction()`) liefert jede Datei
unterhalb von `resources/` aus. Deshalb liegt PHP-Code nie dort.

`assetUrl()` steht in `ModuleCustomTrait`, nicht in `ModuleCustomInterface`.
Die Mods bekommen die Funktion deshalb als `Closure` übergeben.

## LeafletMapScale

`LeafletMapScale/LeafletMapScale.php`, `resources/LeafletMapScale/LeafletMapScale.js`,
`resources/LeafletMapScale/LeafletMapScale.css`

Hängt an jede Leaflet-Karte einen Maßstabsbalken. Ursprünglich als Diagnosehilfe
gebaut, um beim Prüfen der Kachelserver die Auflösung ablesen zu können. Bis
25.12.2026 Teil von Pure-Theme, seitdem hier, damit er in jedem Theme erscheint.

Reihenfolge im Layout (`resources/views/layouts/default.phtml`):

| Zeile | Inhalt |
| --- | --- |
| 57–59 | Stylesheets des Themes |
| 63 | `headContent()` — hier hängt sich `LeafletMapScale.css` ein |
| 141 | `vendor.min.js`, enthält Leaflet |
| 143 | `webtrees.min.js` |
| 147 | `bodyContent()` — hier hängt sich `LeafletMapScale.js` ein |

`L.Map.addInitHook` greift bei jeder Karte, die **danach** erzeugt wird. Die
Karteninstanz wird nicht gebraucht, was den Weg über einen Kernpatch erspart —
webtrees baut alle Karten in `resources/js/webtrees/map.js` und legt die
Instanz nicht global ab.

Sollte der Balken eines Tages fehlen, ist die wahrscheinliche Ursache, dass die
Karte schon vor Zeile 147 aufgebaut wird; dann trägt der Weg über `bodyContent`
nicht mehr.

Leaflet setzt Maßstabsbalken (unten links) und Quellenhinweis (unten rechts)
beide an den unteren Rand. Bricht der Quellenhinweis auf schmalen Karten auf
zwei Zeilen um, läuft er sonst unter den Balken. `margin-left: 105px` am
Quellenhinweis hält ihn rechts vom Balken: Leaflet begrenzt den Balken auf
`maxWidth` 100 px, beobachtet wurden höchstens 88 px samt Rahmen, dazu 10 px
Leaflet-Rand. Ein `max-width` in Prozent taugt nicht — es bezieht sich auf den
rechten Eckcontainer, der nur so breit ist wie sein Inhalt, und lässt den
Hinweis dann auch auf breiten Karten umbrechen.
