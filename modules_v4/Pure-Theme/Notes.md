# Pure-Theme — Notizen

Begleittext zu `resources/css/Pure.css`.
Das Stylesheet wird über die Asset-Route öffentlich ausgeliefert, deshalb
stehen die Begründungen hier und nicht dort.

Ablage: `modules_v4/Pure-Theme/Notes.md` — im Modulwurzelverzeichnis,
also nicht über die Asset-Route erreichbar.

Die Abschnitte folgen der Reihenfolge in den Stylesheets.

## Aufteilung und Ladereihenfolge

`Pure.css` enthält Gestaltung: alles, was so bleiben soll, auch wenn webtrees
sich ändert. Fehler im Kern werden im Kern behoben, nicht im Theme.

Im Stylesheet steht je Block nur die betroffene Vorlage.

```php
$stylesheets[] = $this->assetUrl('css/Pure.css');
```

## Grundlagen: `[dir]` und Spezifität

`[dir]` trifft jedes Element mit einem `dir`-Attribut. In webtrees trägt `<html>`
ein `dir="ltr"`, also passt `[dir] td` praktisch auf jede Tabellenzelle.

Der RTL-Bau von Bootstrap stellt jeder richtungsabhängigen Regel `[dir]` voran,
damit sich links und rechts spiegeln lassen. Jedes `[dir]` hebt die Spezifität
um eine Klassenstufe. Eine eigene Regel ohne `[dir]` verliert deshalb gegen die
Vendor-Regel, auch wenn sie später steht.

Beispiel Zellabstand:

- Vendor: `[dir] .table > :not(caption) > * > *` — 0,2,1
- Eigen: `[dir] table:not([cellpadding]) td` — 0,2,2, gewinnt

---

## Pure.css

### Farbschema

Ausschließlich hell. Das Theme muss dazu `bootstrapColorScheme()` mit `light`
überschreiben.

### Angleichung an warius.info

Übernommen wurden Schriftfamilie, Überschriftengewicht 700, Laufweite
`-0.02em`, die Hover-Farbe `#104e8b` und `tbody { vertical-align: top }`.

Größen und Abstände bleiben aus der bisherigen Fassung — die Oberfläche ist
datendicht, nicht fließtextlastig.

### Schrift Inter

Selbst gehostet statt über Google Fonts, damit keine Anfrage an Dritte entsteht.
Quelle: rsms/inter, SIL Open Font License 1.1.

Im Ordner `resources/fonts` liegen vier Dateien:

- `Inter-Regular.woff2` und `Inter-Bold.woff2` — die beiden benutzten Schnitte,
  eingebunden über `@font-face`
- `InterVariable.woff2` und `InterVariable-Italic.woff2` — Reserve, falls
  weitere Gewichte gebraucht werden

Die übrigen 34 Dateien der Auslieferung wurden gelöscht.

Bei genau zwei Gewichten sind die statischen Schnitte zusammen etwa 220 kB, die
variable Datei allein rund 340 kB. Der Wechsel lohnt erst ab drei Gewichten oder
wenn die optische Größe genutzt werden soll.

**Pfade:** Modul-Assets werden über
`/module/<name>/Asset?asset=<urlkodierter Pfad>&hash=…` ausgeliefert. Relative
Pfade wie `../fonts/` lösen gegen `/module/_Pure-Theme_/` auf und laufen ins
Leere. Deshalb `url("Asset?asset=fonts%2FInter-Regular.woff2")`.

### Grundwerte

`--bs-body-line-height: 1.05` steht bewusst ohne Einheit. Eine Prozentangabe
wird zu einem festen Betrag berechnet und so vererbt; einheitenlos rechnet jedes
Element mit seiner eigenen Schriftgröße.

Hier standen bis zum 29.08. zwei Gegenmaßnahmen: eine Wiederholung von
`font-family` und `line-height` am `body`, und `[dir] body { margin: 0 }`. Beide
richteten sich gegen das Inhalts-Stylesheet von TinyMCE, das global wirkte —
siehe den früheren Befund S16.

Upstream behoben mit **#5442** „TinyMCE global styles are only needed for
iframes". In `vendor.min.css` steht wieder Bootstraps eigenes
`[dir] body { … margin: 0 … }`, die globale `body { font-family: -apple-system… }`
ist verschwunden, und die Zellabstandsregel von TinyMCE greift nur noch
innerhalb von `.tox`. Beide Regeln sind damit entfallen.

### Kopfbereich

Trennlinie unter dem Kopf, sonst unverändert.

### Überschriften

Gewicht 700 und Laufweite `-0.02em` von warius.info. Die Größen in Prozent
stammen unverändert aus der bisherigen Fassung.

### Fließtext

Engere Abstände über und unter Absätzen, passend zur datendichten Oberfläche.

### Tabellen

`border-collapse` und geerbte Rahmen, damit die Linien nicht doppelt stehen.
`tbody { vertical-align: top }` von warius.info.

Der Zellabstand `0.2rem 0.4rem` muss die Vendor-Regel übertreffen, siehe
Grundlagen oben.

Auf Seiten mit DataTables greift er nicht: DataTables bringt eigene Abstände
mit einem Selektor der Form `[dir] table.dataTable > tbody > tr > td` mit, also
0,2,4 gegen unsere 0,2,2. Wer dort etwas ändern will, muss über den
DataTables-Abschnitt gehen.

### Karten

Die Kurzform von `padding` erwartet `y x`.

Kopf und Fuß einer Karte nehmen links und rechts denselben Abstand wie der
Körper (`--bs-card-spacer-x`), oben und unten fest 0.2rem. Früher hingen die
Werte an `--bs-gutter-x` und `--bs-gutter-y`. Die gibt es aber nur innerhalb
einer Bootstrap-`.row`. Außerhalb, etwa in der mehrspaltigen Medienliste seit
#5469, waren sie undefiniert, und Kopf und Fuß hatten keinen Abstand.

### Raster

Enge Rinnen: `--bs-gutter-x: 0.4rem`, `--bs-gutter-y: 0`.

### Akkordeon

Gleiche Achsenkorrektur wie beim Kartenkopf.

### DataTables 2

`div.dt-container div.dt-layout-full > :only-child` zielt auf die
Markup-Struktur von DataTables 2. Mit dem vorbereiteten Wechsel auf 3.0.0 können
sich die Klassennamen ändern.

### webtrees-eigene Bausteine

`.wt-page-title` steht unverändert bei 650, während die Überschriften auf 700
stehen. Die Regel gewinnt weiterhin, weil sie später steht und gleich spezifisch
ist. Auf 700 anheben, wenn der Seitentitel zu den übrigen Überschriften passen
soll.

Die Reihenfolge im Kopf — Titel, Suche, zweite Navigation — wird über `order`
und `flex` gesetzt, nicht über das Markup.

### Schaltflächen

Kompakte Innenabstände, Schriftwerte aus den Grundwerten übernommen.

### Karten (Leaflet)

Nicht zu verwechseln mit dem Abschnitt „Karten" weiter oben — der meint die
Bootstrap-Cards. Hier geht es um die Landkarten.

`.leaflet-container { margin-bottom: 0.5rem }` gibt der Karte wieder Luft nach
unten. In der Ortshierarchie schließt die Liste „alle Orte" sonst unmittelbar
an den Kartenrand an. Bewusst am Container und nicht am umgebenden Block, damit
es für jede Karte gilt, unabhängig davon, was darunter steht.

### Drittanbieter-Tabelle

`modules/privacy-policy/page.phtml`

Die Tabelle `wt-external-endpoints` listet die Server, die der Browser des
Besuchers direkt kontaktiert. Der Betreibername in der zweiten Spalte ist ein
Link auf dessen Datenschutzerklärung.

`--link-color` steht im Theme global auf Schwarz, Unterstreichung erst beim
Überfahren. In einer Tabelle voller Text ist damit nicht zu erkennen, dass der
Betreibername klickbar ist. Deshalb bekommen die Links dort die Hover-Farbe
`--link-color-hover` schon im Ruhezustand.

Bewusst auf die Tabelle begrenzt: das Farbschema des Themes bleibt sonst
unverändert.

### Statistikblock

`modules/gedcom-stats/statistics.phtml`

Seit 25.12.2026 (#4724) legt der Kern beide Tabellen in ein Raster
`.wt-statistics-tables` mit gleich breiten Spalten, die bei schmalem Fenster
untereinander rutschen. Ab 576px wird die linke Spalte hier nur so breit wie
ihre Tabelle, die rechte bekommt den Rest. Unterhalb davon gilt das Raster des
Kerns.

Die linke Tabelle ist `width: min-content`: so schmal, wie ihr Inhalt es
zulässt. Die Beschriftungen umbrechen an Wortgrenzen.

Der Kern setzt im Raster `overflow-wrap: anywhere` an jede Zelle. Das senkt die
Mindestbreite auf ein Zeichen, und bei `min-content` zerfielen die Zahlen in
einzelne Ziffern. Deshalb in der Zahlenspalte `overflow-wrap: normal` und
`white-space: nowrap`; die `<br>` zwischen Anzahl und Prozentwert bleiben
wirksam.

Die Zahlen stehen rechtsbündig — `text-align: end` statt `right`, damit es bei
rechtsläufigen Sprachen mitdreht.

### Nachnamenliste

`lists/surnames-table.phtml`

Die Vorlage setzt an der Zahlenspalte die Bootstrap-Utility `text-center`.
Utilities arbeiten mit `!important`, deshalb ist hier ohne `!important` nichts
auszurichten.

### Nachrichtenblock

`modules/user-messages/user-messages.phtml`

Bei `table-layout: auto` sind Prozentwerte nur Wünsche: der Browser rechnet
zuerst die Mindestbreiten aus dem Inhalt, und der lange Betreff setzt sich
durch. Bei festem Layout zählen nur die Breiten der ersten Zeile, und sie müssen
zusammen 100 Prozent ergeben — daher 10/45/20/25.

`overflow-wrap: anywhere` in der letzten Spalte verhindert, dass lange Adressen
in die Nachbarspalte laufen. Ohne das erzwingt die Mindestbreite der längsten
Adresse eine breitere Spalte, und die Prozentwerte greifen nicht.

---

## Offene Punkte

Zurzeit keine.