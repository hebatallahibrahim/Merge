import L from 'leaflet';
import { maplibreGL } from '@maplibre/maplibre-gl-leaflet';

async function createEnglishBasemap() {
    const response = await fetch('https://tiles.openfreemap.org/styles/bright');
    if (!response.ok) {
        throw new Error('The map background could not be loaded.');
    }

    const style = await response.json();
    for (const layer of style.layers) {
        const field = layer.layout?.['text-field'];
        if (field && /["{]name(?:[:_][\w-]+)?["}]/.test(JSON.stringify(field))) {
            // name_en falls back to the local name. The raw name:en tag does not.
            const englishName = ['coalesce', ['get', 'name:en'], ''];
            layer.layout['text-field'] = layer['source-layer'] === 'place'
                ? ['case', ['all', ['==', ['get', 'class'], 'country'], ['==', ['get', 'iso_a2'], 'IL']], 'Palestine', englishName]
                : englishName;
        }
    }

    return maplibreGL({
        style,
        attribution: '<a href="https://openfreemap.org/">OpenFreeMap</a> · © <a href="https://www.openmaptiles.org/">OpenMapTiles</a> · © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
}

window.projectMap = { leaflet: L, createEnglishBasemap };
