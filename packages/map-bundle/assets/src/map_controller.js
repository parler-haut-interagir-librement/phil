import { Controller } from '@hotwired/stimulus';

import { clusterPoints, matches, readCluster, shownText } from './lib/legend.js';
import { readArchive, readPlan, shapeClass } from './lib/plan.js';

/**
 * Decorates the map of Symfony UX Map's Leaflet controller, which sits on the same element and connects after this
 * one: through its events, a floor plan is drawn on Leaflet's flat reference system, its image or its tiles under the
 * booths; a PMTiles archive replaces the tile layer, which comes back if the archive's package cannot be loaded; each
 * booth and area gets the class of its state. Markers close on the screen are grouped into one that says how many it
 * holds, and zooms on them when chosen; the search above the list hides the places, and their markers, that do not
 * match it. Without JavaScript, the element and the search stay hidden and the list says it all.
 */
export default class extends Controller {
    connect() {
        this.fallback = null;
        this.plan = null;
        this.archive = null;
        this.cluster = null;
        this.map = null;
        this.L = null;
        this.markers = [];
        this.groups = [];
        this.query = '';
        this.element.classList.add('hasScript');
        this.onPreConnect = this.preConnect.bind(this);
        this.onConnect = this.mapConnected.bind(this);
        this.onShape = this.shape.bind(this);
        this.onMarker = this.markerCreated.bind(this);
        this.onZoom = this.regroup.bind(this);
        this.onSearch = (event) => this.search(event.target.value);
        this.element.addEventListener('ux:map:pre-connect', this.onPreConnect);
        this.element.addEventListener('ux:map:connect', this.onConnect);
        this.element.addEventListener('ux:map:rectangle:before-create', this.onShape);
        this.element.addEventListener('ux:map:marker:after-create', this.onMarker);
        this.legend = this.element.closest('figure')?.querySelector('.phil-map-search') ?? null;
        this.legend?.removeAttribute('hidden');
        this.legend?.querySelector('input')?.addEventListener('input', this.onSearch);
    }

    disconnect() {
        this.element.removeEventListener('ux:map:pre-connect', this.onPreConnect);
        this.element.removeEventListener('ux:map:connect', this.onConnect);
        this.element.removeEventListener('ux:map:rectangle:before-create', this.onShape);
        this.element.removeEventListener('ux:map:marker:after-create', this.onMarker);
        this.legend?.querySelector('input')?.removeEventListener('input', this.onSearch);
        this.map?.off('zoomend', this.onZoom);
    }

    preConnect(event) {
        const { L, options, extra } = event.detail;
        this.plan = readPlan(extra?.phil?.plan);
        this.archive = readArchive(extra?.phil?.pmtiles);
        this.cluster = readCluster(extra?.phil?.cluster);

        if (this.plan) {
            event.detail.bridgeOptions = {
                ...(event.detail.bridgeOptions ?? {}),
                crs: L.CRS.Simple,
                maxBounds: this.plan.bounds,
                maxBoundsViscosity: 1,
            };
        }

        if (this.archive && options.tileLayer) {
            this.fallback = options.tileLayer;
            options.tileLayer = false;
        }
    }

    shape(event) {
        const className = shapeClass(event.detail.definition.extra);

        if (className) {
            event.detail.definition.bridgeOptions = { ...(event.detail.definition.bridgeOptions ?? {}), className };
        }
    }

    async mapConnected(event) {
        const { L, map } = event.detail;
        this.L = L;
        this.map = map;

        if (this.cluster) {
            map.on('zoomend', this.onZoom);
        }

        this.regroup();

        if (this.plan) {
            this.drawPlan(L, map, this.plan);
        }

        if (this.archive) {
            await this.drawArchive(L, map, this.archive);
        }
    }

    markerCreated(event) {
        this.markers.push(event.detail.marker);

        if (this.map) {
            this.regroup();
        }
    }

    /** The markers that match the search: the others leave the map, as their places leave the list. */
    matching() {
        return this.markers.filter((marker) => matches(this.query, marker.options?.title ?? ''));
    }

    regroup() {
        if (!this.map) {
            return;
        }

        const { L, map } = this;
        for (const group of this.groups) {
            group.remove();
        }

        this.groups = [];
        const shown = this.matching();
        for (const marker of this.markers.filter((candidate) => !shown.includes(candidate))) {
            marker.remove();
        }

        if (!this.cluster) {
            for (const marker of shown) {
                marker.addTo(map);
            }

            return;
        }

        const points = shown.map((marker) => map.latLngToLayerPoint(marker.getLatLng()));

        for (const { members, x, y } of clusterPoints(points, this.cluster.radius)) {
            const markers = members.map((index) => shown[index]);

            if (markers.length === 1) {
                markers[0].addTo(map);
                continue;
            }

            for (const marker of markers) {
                marker.remove();
            }

            const label = this.cluster.label.replaceAll('%count%', String(markers.length));
            const group = L.marker(map.layerPointToLatLng([x, y]), {
                title: label,
                alt: label,
                keyboard: true,
                icon: L.divIcon({ className: 'phil-map-cluster', html: String(markers.length), iconSize: [36, 36] }),
            });
            group.on('click', () =>
                map.fitBounds(L.latLngBounds(markers.map((marker) => marker.getLatLng())), { padding: [24, 24] }),
            );
            group.addTo(map);
            this.groups.push(group);
        }

        this.element.dataset.groups = String(this.groups.length);
    }

    search(query) {
        this.query = query;
        const items = [...(this.element.closest('figure')?.querySelectorAll('.phil-map-list li') ?? [])];
        let shown = 0;

        for (const item of items) {
            item.hidden = !matches(query, item.textContent ?? '');
            shown += item.hidden ? 0 : 1;
        }

        const status = this.legend?.querySelector('[role="status"]');
        const input = this.legend?.querySelector('input');

        if (status && input) {
            status.textContent = query.trim() === '' ? '' : shownText(input.dataset.shown ?? '', shown, items.length);
        }

        this.regroup();
    }

    drawPlan(L, map, plan) {
        const layer = plan.tiles
            ? L.tileLayer(plan.tiles, {
                  noWrap: true,
                  bounds: plan.bounds,
                  minZoom: 0,
                  maxNativeZoom: plan.nativeZoom,
                  maxZoom: plan.nativeZoom + 2,
              })
            : L.imageOverlay(plan.image, plan.bounds, { className: 'phil-map-plan-image' });

        layer.addTo(map);
        layer.bringToBack();
        map.fitBounds(plan.bounds);
        this.element.dataset.planDrawn = plan.tiles ? 'tiles' : 'image';
    }

    async drawArchive(L, map, archive) {
        try {
            if (archive.kind === 'vector') {
                const protomaps = await import('protomaps-leaflet');
                protomaps
                    .leafletLayer({
                        url: archive.url,
                        flavor: archive.flavor,
                        attribution: archive.attribution,
                        maxDataZoom: archive.maxZoom,
                    })
                    .addTo(map);
            } else {
                const pmtiles = await import('pmtiles');
                pmtiles
                    .leafletRasterLayer(new pmtiles.PMTiles(archive.url), {
                        attribution: archive.attribution,
                        maxNativeZoom: archive.maxZoom,
                    })
                    .addTo(map);
            }

            this.element.dataset.tiles = 'pmtiles';
        } catch (error) {
            console.warn(
                '[phil/map-bundle] The PMTiles archive could not be read; the map falls back on its other tiles.',
                error,
            );

            if (this.fallback) {
                L.tileLayer(this.fallback.url, {
                    attribution: this.fallback.attribution,
                    ...this.fallback.options,
                }).addTo(map);
            }

            this.element.dataset.tiles = 'fallback';
        }
    }
}
