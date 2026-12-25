# FWMod-LeafletMapScale — Notizen

Eigenes webtrees-Modul, unabhängig vom Theme. Namenskonvention für eigene
Anpassungen ohne Kerneingriff: `FWMod-<Name>`, je Anpassung ein Modul mit
eigenem `resources/`. Anpassungen am Kern stehen direkt im Kern, gekennzeichnet
mit `*** Mod TT.MM.JJ:`.

Die Asset-Route (`ModuleCustomTrait::getAssetAction()`) liefert jede Datei
unterhalb von `resources/` aus. Deshalb liegen `module.php` und diese Notizen
außerhalb davon.

## Dateien

`module.php`, `resources/js/LeafletMapScale.js`, `resources/css/LeafletMapScale.css`

Hängt an jede Leaflet-Karte einen Maßstabsbalken. Ursprünglich als Diagnosehilfe
gebaut, um beim Prüfen der Kachelserver die Auflösung ablesen zu können. Bis
25.12.2026 Teil von Pure-Theme, dann kurz Teil des Sammelmoduls FW-WT23-Mods,
seitdem ein eigenes Modul, damit er in jedem Theme erscheint und sich einzeln
abschalten lässt.

## Wirkungsweise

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
