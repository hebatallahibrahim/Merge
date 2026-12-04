@assets
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
@endassets

<x-filament-widgets::widget>
    <x-filament::section heading="Where the wells are" description="Bubble size shows how many wells each country has.">
        <div class="wms-map">
            {{-- Keyed on the data, so a new filter draws a fresh map. --}}
            <div class="wms-map__canvas" wire:key="wells-map-{{ md5(json_encode($mapped)) }}" wire:ignore
                x-data="{
                    countries: @js($mapped),
                    init() {
                        if (typeof L === 'undefined') { return; }
                        const map = L.map(this.$refs.map, { scrollWheelZoom: false, worldCopyJump: true });
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 10, attribution: '&copy; OpenStreetMap contributors',
                        }).addTo(map);
                        const most = Math.max(1, ...this.countries.map(c => c.wells));
                        const bounds = [];
                        this.countries.forEach(c => {
                            const marker = L.circleMarker([c.lat, c.lng], {
                                radius: 8 + 30 * Math.sqrt(c.wells / most),
                                color: '#b45309', weight: 2, fillColor: '#f59e0b', fillOpacity: 0.55,
                            }).addTo(map);
                            const tip = document.createElement('div');
                            tip.textContent = c.name + ': ' + c.wells + ' wells (' + c.open + ' open, ' + c.closed + ' closed)';
                            marker.bindTooltip(tip);
                            bounds.push([c.lat, c.lng]);
                        });
                        if (bounds.length) { map.fitBounds(bounds, { padding: [40, 40], maxZoom: 5 }); } else { map.setView([15, 30], 2); }
                    },
                }">
                <div x-ref="map" class="wms-map__map" role="img" aria-label="Map of wells by country"></div>
            </div>

            <div class="wms-map__side">
                <div class="wms-map__totals">
                    <div><b>{{ number_format($total) }}</b><span>wells with a country</span></div>
                    <div><b>{{ count($countries) }}</b><span>countries</span></div>
                </div>
                @php($most = max(1, ...array_column($countries, 'wells') ?: [1]))
                <ul class="wms-perf__bars wms-map__list">
                    @forelse ($countries as $country)
                        <li>
                            <span class="wms-perf__bars-label">{{ $country['name'] }}</span>
                            <span class="wms-perf__bars-track"><span style="width: {{ max(2, $country['wells'] / $most * 100) }}%; background: #f59e0b"></span></span>
                            <b>{{ number_format($country['wells']) }}</b>
                        </li>
                    @empty
                        <li class="wms-queue__empty">No wells with a country for these filters.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
