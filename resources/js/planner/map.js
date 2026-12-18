// The map: camera dots, the planned route, and the start and end markers.

import { Map as MapLibreMap, NavigationControl, LngLatBounds, Marker, Popup, setWorkerUrl } from 'maplibre-gl';
// MapLibre draws tiles in its own worker, shipped as a separate file. Have the
// build bundle that file and tell MapLibre where it ended up.
import mapWorkerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url';
import 'maplibre-gl/dist/maplibre-gl.css';

export const MAP_STYLE = 'https://tiles.openfreemap.org/styles/liberty';
const AVOID_COLOUR = '#d4351c';
const DISABLED_COLOUR = '#6f777b';
const ROUTE_COLOUR = '#1d70b8';
const DISABLED_STATUSES = ['obscured', 'destroyed'];

setWorkerUrl(mapWorkerUrl);

const emptyCollection = () => ({ type: 'FeatureCollection', features: [] });

/**
 * @param container element to draw in
 * @param bbox [minLng, minLat, maxLng, maxLat] to start on, or null for all of London
 * @param onMapClick called with {lng, lat} when bare map is clicked
 * @param onCameraClick called with the camera's properties and its position
 */
export function createMap(container, { bbox = null, onMapClick = () => {}, onCameraClick = null } = {}) {
    const map = new MapLibreMap({
        container,
        style: MAP_STYLE,
        bounds: bbox ? [[bbox[0], bbox[1]], [bbox[2], bbox[3]]] : [[-0.52, 51.28], [0.34, 51.7]],
        fitBoundsOptions: { padding: 10 },
        attributionControl: { compact: true, customAttribution: 'Cameras: juliemaps.co.uk and Avoid ULEZ users' },
    });
    map.addControl(new NavigationControl({ showCompass: false }), 'top-right');

    const ready = new Promise((resolve) => map.on('load', resolve));
    const markers = {};

    ready.then(() => {
        map.addSource('route', { type: 'geojson', data: emptyCollection() });
        map.addSource('cameras', { type: 'geojson', data: emptyCollection() });
        map.addSource('passed', { type: 'geojson', data: emptyCollection() });

        map.addLayer({ id: 'route-casing', type: 'line', source: 'route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#fff', 'line-width': 8 } });
        map.addLayer({ id: 'route', type: 'line', source: 'route', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': ROUTE_COLOUR, 'line-width': 5 } });
        map.addLayer({
            id: 'cameras', type: 'circle', source: 'cameras',
            paint: {
                'circle-radius': ['interpolate', ['linear'], ['zoom'], 9, 2, 13, 4, 16, 7],
                'circle-color': ['match', ['get', 'status'], DISABLED_STATUSES, DISABLED_COLOUR, AVOID_COLOUR],
                'circle-stroke-color': '#fff',
                'circle-stroke-width': ['interpolate', ['linear'], ['zoom'], 9, 0, 13, 1],
            },
        });
        // Cameras the current route passes get a ring round them.
        map.addLayer({
            id: 'passed', type: 'circle', source: 'passed',
            paint: { 'circle-radius': 12, 'circle-color': 'rgba(0,0,0,0)', 'circle-stroke-color': '#0b0c0c', 'circle-stroke-width': 3 },
        });

        if (onCameraClick) {
            map.on('mouseenter', 'cameras', () => { map.getCanvas().style.cursor = 'pointer'; });
            map.on('mouseleave', 'cameras', () => { map.getCanvas().style.cursor = ''; });
        }
    });

    map.on('click', (event) => {
        const hits = onCameraClick && map.getLayer('cameras') ? map.queryRenderedFeatures(event.point, { layers: ['cameras'] }) : [];
        if (hits.length) {
            const [lng, lat] = hits[0].geometry.coordinates;
            onCameraClick(hits[0].properties, { lng, lat });
        } else {
            onMapClick({ lng: event.lngLat.lng, lat: event.lngLat.lat });
        }
    });

    const cameraFeature = (c) => ({ type: 'Feature', geometry: { type: 'Point', coordinates: [c.lng, c.lat] }, properties: c });

    return {
        map,
        ready,

        async setCameras(cameras) {
            await ready;
            map.getSource('cameras').setData({ type: 'FeatureCollection', features: cameras.map(cameraFeature) });
        },

        /** Draw a route result, or clear the route with null. */
        async setRoute(result) {
            await ready;
            if (!result) {
                map.getSource('route').setData(emptyCollection());
                map.getSource('passed').setData(emptyCollection());

                return;
            }
            map.getSource('route').setData({ type: 'Feature', geometry: { type: 'LineString', coordinates: result.geometry }, properties: {} });
            map.getSource('passed').setData({
                type: 'FeatureCollection',
                features: [...result.camerasPassed, ...result.disabledPassed].map(cameraFeature),
            });

            const bounds = new LngLatBounds();
            for (const point of result.geometry) bounds.extend(point);
            map.fitBounds(bounds, { padding: 50, maxZoom: 16 });
        },

        /** Place, move or (with null) remove the "from" or "to" marker. */
        setMarker(which, point) {
            markers[which]?.remove();
            delete markers[which];
            if (!point) return;
            const element = document.createElement('div');
            element.className = `app-marker app-marker--${which}`;
            element.textContent = which === 'from' ? 'A' : 'B';
            markers[which] = new Marker({ element }).setLngLat([point.lng, point.lat]).addTo(map);
        },

        popup(point, html) {
            new Popup({ maxWidth: '280px' }).setLngLat([point.lng, point.lat]).setHTML(html).addTo(map);
        },

        flyTo(point) {
            map.flyTo({ center: [point.lng, point.lat], zoom: Math.max(map.getZoom(), 14) });
        },
    };
}
