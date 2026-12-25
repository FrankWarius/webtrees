// FW-WT23-Mods / LeafletMapScale. Erlaeuterungen in Notes.md des Moduls.
//
// Haengt an jede Leaflet-Karte einen Massstabsbalken. addInitHook laeuft bei
// jeder Karte, die nach dieser Datei erzeugt wird - die Karteninstanz wird
// nicht gebraucht.

if (window.L !== undefined) {
    L.Map.addInitHook(function () {
        L.control.scale({imperial: false}).addTo(this);
    });
}
