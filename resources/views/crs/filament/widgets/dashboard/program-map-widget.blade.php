<x-filament-widgets::widget>
    <x-filament::section class="program-map-section">

        <x-slot name="heading">
            Global Program Footprint
        </x-slot>

        <x-slot name="description">
            Explore geographic program distribution and
            compare activity across countries.
        </x-slot>

        @if ($mapUnavailable)
            <div class="flex flex-col items-center justify-center py-16 text-center">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="mb-4 h-10 w-10 text-amber-600" />
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">Program map unavailable</h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">The program locations could not be loaded. Try refreshing the page.</p>
            </div>
        @else
        <div class="space-y-5">

            {{-- Summary --}}
            <div class="flex flex-wrap items-center gap-3">

                <div class="rounded-lg bg-gray-50 px-4 py-3 dark:bg-gray-800">
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Locations mapped
                    </p>

                    <p class="mt-1 text-xl font-bold text-gray-950 dark:text-white">
                        {{ number_format($countryCount) }}
                    </p>
                </div>

                <div class="rounded-lg bg-gray-50 px-4 py-3 dark:bg-gray-800">
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Programs mapped
                    </p>

                    <p class="mt-1 text-xl font-bold text-gray-950 dark:text-white">
                        {{ number_format($programCount) }}
                    </p>
                </div>

                @if ($unmappedProgramCount > 0)
                    <div class="rounded-lg bg-gray-50 px-4 py-3 dark:bg-gray-800">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Programs without a map pin</p>
                        <p class="mt-1 text-xl font-bold text-gray-950 dark:text-white">
                            {{ number_format($unmappedProgramCount) }}
                        </p>
                    </div>
                @endif

            </div>

            @if ($countryCount === 0)
                {{-- Empty State --}}
                <div class="flex flex-col items-center justify-center py-16 text-center">

                    <x-filament::icon icon="heroicon-o-map" class="mb-4 h-10 w-10 text-gray-400" />

                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                        No mapped programs found
                    </h3>

                    <p class="mt-1 max-w-sm text-sm text-gray-500 dark:text-gray-400">
                        There are currently no programs with valid geographic
                        coordinates matching your dashboard filters.
                    </p>

                </div>
            @else
                {{-- Interactive Map Component --}}
                <div wire:replace.self x-data="(() => {
                    let map = null;
                    let destroyed = false;
                    const markerLayers = [];

                    return {
                        markers: @js($markers),
                
                        points: [],
                        resizeObserver: null,
                        pendingPopup: null,
                        pendingPopupTimer: null,
                
                        errorMessage: '',
                
                        status: 'loading',
                        search: '',
                        countries: [],
                        selectedCountry: null,
                
                        init() {
                            this.countries = [...this.markers].sort((a, b) =>
                                Number(b.programs) - Number(a.programs) || a.name.localeCompare(b.name)
                            );
                
                            this.$nextTick(async () => {
                                try {
                                    await import(@js(\Illuminate\Support\Facades\Vite::asset('resources/js/crs/program-map.js')));
                                    if (destroyed) return;

                                    const leaflet = window.L;
                                    if (!leaflet) {
                                        throw new Error('Leaflet is not loaded.');
                                    }

                                    this.draw(leaflet);
                                    this.observeResize();
                                } catch (error) {
                                    if (destroyed) return;
                                    console.error('[ProgramMap] Initialization failed:', error);
                
                                    this.errorMessage = error?.message || 'Unknown JavaScript error';
                
                                    this.status = 'error';
                                }
                            });
                        },
                        get filteredCountries() {
                            const normalize = value => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
                            const query = normalize(this.search.trim());
                            if (!query) return this.countries;
                
                            return this.countries.filter(country =>
                                normalize(country.name).includes(query) || country.code.toLowerCase() === query
                            );
                        },
                
                        draw(L) {
                            if (map || !this.$refs.map) return;
                
                            const validMarkers = this.markers.filter(marker => {
                                return (
                                    Number.isFinite(Number(marker.lat)) &&
                                    Number.isFinite(Number(marker.lng)) &&
                                    Number(marker.lat) >= -90 &&
                                    Number(marker.lat) <= 90 &&
                                    Number(marker.lng) >= -180 &&
                                    Number(marker.lng) <= 180
                                );
                            });
                
                            if (!validMarkers.length) {
                                this.status = 'empty';
                                return;
                            }
                
                            map = L.map(this.$refs.map, {
                                zoomControl: false,
                                scrollWheelZoom: false,
                                worldCopyJump: true,
                                minZoom: 2,
                                maxZoom: 8,
                                preferCanvas: true,
                            });
                            map.on('dragstart', () => this.cancelPendingPopup());
                
                            // Set the initial view so Leaflet can project markers before styling them.
                            this.points = validMarkers.map(marker => [Number(marker.lat), Number(marker.lng)]);
                            this.fitAll();

                            L.control.zoom({
                                position: 'topright',
                            }).addTo(map);
                
                            L.tileLayer(
                                'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                    maxZoom: 8,
                                    attribution: '&copy; OpenStreetMap contributors',
                                }
                            ).addTo(map);
                
                            const maxPrograms = Math.max(
                                1,
                                ...validMarkers.map(m => Number(m.programs) || 0)
                            );
                
                            validMarkers.forEach(marker => {
                
                                const lat = Number(marker.lat);
                                const lng = Number(marker.lng);
                
                                const programs = Number(marker.programs) || 0;
                                const beneficiaries = Number(marker.beneficiaries) || 0;
                
                                // Relative bubble scaling.
                                const normalized = Math.sqrt(programs / maxPrograms);
                
                                const radius = 7 + (normalized * 13);
                
                                // Build popup safely without injecting HTML strings.
                                const popup = document.createElement('div');
                
                                popup.className = 'program-map-popup';
                
                                const title = document.createElement('strong');
                
                                title.className = 'program-map-popup__title';
                                title.textContent = marker.name;
                
                                const programText = document.createElement('div');
                
                                programText.className = 'program-map-popup__detail';
                
                                programText.textContent =
                                    `${programs.toLocaleString()} programs`;
                
                                const beneficiaryText = document.createElement('div');
                
                                beneficiaryText.className = 'program-map-popup__detail';
                
                                beneficiaryText.textContent =
                                    `${beneficiaries.toLocaleString()} beneficiaries`;
                
                                popup.appendChild(title);
                                popup.appendChild(programText);
                                popup.appendChild(beneficiaryText);
                
                                const layer = L.circleMarker([lat, lng], {
                                    radius: radius,
                
                                    color: '#A77912',
                                    weight: 1.5,
                
                                    fillColor: '#F5B800',
                                    fillOpacity: 0.75,
                
                                    opacity: 1,
                                });
                
                                layer
                                    .bindPopup(popup, {
                                        maxWidth: 260,
                                        closeButton: true,
                                    })
                                    .bindTooltip(marker.name, {
                                        direction: 'top',
                                        offset: [0, -8],
                                    })
                                    .addTo(map);
                
                                layer.on('mouseover', () => {
                                    if (this.selectedCountry?.code === marker.code) return;
                                    layer.setStyle({
                                        weight: 2.5,
                                        fillOpacity: 0.95,
                                    });
                                });
                
                                layer.on('mouseout', () => {
                                    const selected = this.selectedCountry?.code === marker.code;
                                    layer.setStyle({
                                        weight: selected ? 3 : 1.5,
                                        fillOpacity: selected ? 1 : 0.75,
                                    });
                                });

                                layer.on('click', () => {
                                    this.cancelPendingPopup();
                                    this.selectCountry(marker);
                                });
                
                                markerLayers.push({
                                    country: marker,
                                    layer: layer,
                                    radius: radius,
                                });
                
                            });
                
                
                            this.status = 'ready';
                
                            requestAnimationFrame(() => {
                                map?.invalidateSize({
                                    pan: false,
                                });
                            });
                        },
                
                        fitAll() {
                            this.selectCountry(null);
                            if (!map || !this.points.length) return;

                            this.cancelPendingPopup();
                            map.closePopup();
                
                
                            if (this.points.length === 1) {
                                map.setView(this.points[0], 4, { animate: false });
                            } else {
                                map.fitBounds(this.points, {
                                    padding: [35, 35],
                                    maxZoom: 5,
                                    animate: false,
                                });
                            }
                        },

                        selectCountry(country) {
                            this.selectedCountry = country;

                            markerLayers.forEach(item => {
                                const selected = item.country.code === country?.code;
                
                                item.layer.setRadius(
                                    selected ? item.radius + 3 : item.radius
                                );
                
                                item.layer.setStyle({
                                    color: selected ? '#854D0E' : '#A77912',
                                    weight: selected ? 3 : 1.5,
                                    fillColor: selected ? '#EAB308' : '#F5B800',
                                    fillOpacity: selected ? 1 : 0.75,
                                });
                
                                if (selected) {
                                    item.layer.bringToFront();
                                }
                            });
                        },

                        focusCountry(code) {
                            const marker = markerLayers.find(item => item.country.code === code);
                            const country = marker?.country ?? this.countries.find(item => item.code === code);
                            if (!country) return;

                            this.selectCountry(country);
                            if (!map || !marker) return;
                
                            this.cancelPendingPopup();
                            map.stop();
                            map.closePopup();

                            const center = marker.layer.getLatLng();
                            const zoom = Math.max(4, Math.min(map.getZoom(), 6));

                            const duration = 0.6;
                            const target = map.project(center, zoom);
                            const worldWidth = map.getPixelWorldBounds(zoom).getSize().x;

                            this.pendingPopup = () => {
                                if (map.getZoom() !== zoom) return;

                                // Leaflet can round the center or shift it by a whole world width.
                                const current = map.project(map.getCenter(), zoom);
                                const offset = Math.abs(current.x - target.x) % worldWidth;
                                const horizontalDistance = Math.min(offset, worldWidth - offset);
                                if (Math.hypot(horizontalDistance, current.y - target.y) > 2) return;

                                this.cancelPendingPopup();
                                marker.layer.openPopup();
                            };

                            map.on('moveend', this.pendingPopup);
                            this.pendingPopupTimer = setTimeout(this.pendingPopup, duration * 1000 + 150);
                            map.flyTo(center, zoom, { duration });
                        },

                        cancelPendingPopup() {
                            if (!this.pendingPopup) return;

                            map.off('moveend', this.pendingPopup);
                            clearTimeout(this.pendingPopupTimer);
                            this.pendingPopup = null;
                            this.pendingPopupTimer = null;
                        },
                
                        observeResize() {
                            if (!map || !('ResizeObserver' in window)) return;
                
                            this.resizeObserver = new ResizeObserver(() => {
                                requestAnimationFrame(() => {
                                    map?.invalidateSize({
                                        pan: false,
                                    });
                                });
                            });
                
                            this.resizeObserver.observe(this.$refs.map);
                        },
                
                        destroy() {
                            destroyed = true;
                            this.resizeObserver?.disconnect();
                
                            if (map) {
                                this.cancelPendingPopup();
                                map.remove();
                                map = null;
                            }
                        },
                    };
                })()" class="space-y-4">

                    {{-- Map Toolbar --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">

                        <div class="flex items-center gap-3">

                            <div class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">

                                <span class="h-3 w-3 rounded-full bg-amber-400"></span>

                                Program locations

                            </div>

                            <span class="text-xs text-gray-400">
                                Bubble size indicates program count
                            </span>

                        </div>

                        <button type="button" @click="search = ''; fitAll()" :disabled="status !== 'ready' && !selectedCountry && !search"
                            class="inline-flex min-h-9 items-center gap-2 rounded-lg border border-gray-200 px-3 text-sm font-semibold text-gray-700 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-500 disabled:opacity-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800">
                            <x-filament::icon icon="heroicon-o-arrow-path" class="size-4" aria-hidden="true" />
                            Reset map view
                        </button>

                    </div>

                    {{-- Map + Country Ranking --}}
                    <div class="program-map-layout grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">

                        {{-- Map --}}
                        <div
                            style="isolation: isolate;"
                            class="relative min-w-0 self-start overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">

                            <div wire:ignore x-ref="map" role="region"
                                aria-label="Interactive map of program locations" class="program-map-canvas"></div>

                            {{-- Loading --}}
                            <div x-cloak x-show="status === 'loading'"
                                class="absolute inset-0 z-[500] flex items-center justify-center bg-white/90 dark:bg-gray-900/90">
                                <div class="text-sm text-gray-500">
                                    Loading geographic data...
                                </div>
                            </div>

                            <div x-cloak x-show="status === 'error'" role="alert"
                                class="absolute inset-0 z-[500] flex items-center justify-center bg-white/95 p-6 text-center dark:bg-gray-900/95">
                                <div>
                                    <p class="font-semibold text-gray-900 dark:text-white">
                                        Map initialization failed
                                    </p>

                                    <p x-text="errorMessage" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
                                </div>
                            </div>

                            {{-- Empty coordinates --}}
                            <div x-cloak x-show="status === 'empty'"
                                class="absolute inset-0 z-[500] flex items-center justify-center bg-white p-6 text-center dark:bg-gray-900">
                                <p class="text-sm text-gray-500">
                                    No valid geographic coordinates are available.
                                </p>
                            </div>

                        </div>

                        {{-- All Countries Sidebar --}}
                        <aside class="program-map-sidebar min-w-0 rounded-xl border border-gray-200 p-4 dark:border-gray-700">

                            {{-- Header --}}
                            <div class="mb-4 flex shrink-0 items-center justify-between gap-2">

                                <div>
                                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                        Countries on the map
                                    </h3>
                                </div>

                                <span
                                    class="shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                    x-text="search.trim() ? filteredCountries.length + ' of ' + countries.length : countries.length"></span>

                            </div>


                            {{-- Search --}}
                            <div class="relative mb-3 shrink-0">

                                <x-filament::icon icon="heroicon-o-magnifying-glass"
                                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />

                                <input type="search" x-model="search" @keydown.escape.prevent="search = ''" placeholder="Country name or code"
                                    aria-label="Search countries"
                                    class="w-full rounded-lg border border-gray-200 bg-white py-2 pl-9 pr-3 text-sm text-gray-900 outline-none transition placeholder:text-gray-400 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white" />

                            </div>


                            <div class="shrink-0" role="status" aria-atomic="true">
                                <div x-cloak x-show="selectedCountry"
                                    class="mb-3 rounded-lg border border-primary-200 bg-primary-50 p-3 dark:border-primary-900 dark:bg-primary-500/10">
                                    <div class="flex items-start justify-between gap-2">
                                        <h4 class="break-words text-sm font-semibold text-gray-950 dark:text-white" x-text="selectedCountry?.name ?? ''"></h4>
                                        <span class="shrink-0 rounded bg-white px-1.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                            x-text="selectedCountry?.code ?? ''"></span>
                                    </div>
                                    <dl class="mt-2 grid grid-cols-2 gap-3">
                                        <div>
                                            <dt class="text-xs text-gray-600 dark:text-gray-300">Programs</dt>
                                            <dd class="text-sm font-semibold tabular-nums text-gray-950 dark:text-white"
                                                x-text="selectedCountry?.programs.toLocaleString() ?? ''"></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs text-gray-600 dark:text-gray-300">Beneficiaries</dt>
                                            <dd class="text-sm font-semibold tabular-nums text-gray-950 dark:text-white"
                                                x-text="selectedCountry?.beneficiaries.toLocaleString() ?? ''"></dd>
                                        </div>
                                    </dl>
                                </div>
                            </div>

                            {{-- Scrollable Country List --}}
                            {{-- On stacked layouts, keep the list to about five rows. --}}
                            <div class="program-country-list max-h-[16.25rem] space-y-1 overflow-y-auto p-0.5">

                                <template x-for="country in filteredCountries" :key="country.code">

                                    <button type="button" @click="focusCountry(country.code)"
                                        :aria-pressed="selectedCountry?.code === country.code"
                                        :aria-label="country.name + ', ' + country.programs.toLocaleString() + ' programs'"
                                        :class="selectedCountry?.code === country.code ?
                                            'bg-primary-50 ring-1 ring-inset ring-primary-400 dark:bg-primary-500/10' :
                                            'hover:bg-gray-50 dark:hover:bg-gray-800'"
                                        class="flex h-12 w-full items-center justify-between gap-3 rounded-lg px-3 text-left transition duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">

                                        {{-- Country Name --}}
                                        <div class="flex min-w-0 items-center gap-3">

                                            <span class="h-2.5 w-2.5 shrink-0 rounded-full"
                                                :class="selectedCountry?.code === country.code ?
                                                    'bg-primary-600' :
                                                    'bg-gray-300 dark:bg-gray-600'"></span>

                                            <span class="truncate text-sm font-medium text-gray-700 dark:text-gray-200"
                                                x-text="country.name"></span>

                                        </div>

                                        {{-- Program Count --}}
                                        <span
                                            class="shrink-0 rounded-md bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                            x-text="Number(country.programs).toLocaleString()"></span>

                                    </button>

                                </template>


                                {{-- No Search Results --}}
                                <div x-cloak x-show="filteredCountries.length === 0" class="py-6 text-center">
                                    <p class="text-sm font-medium text-gray-600 dark:text-gray-300">
                                        No countries found
                                    </p>

                                    <button type="button" @click="search = ''" class="mt-2 rounded text-sm font-semibold text-primary-700 focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-primary-400">
                                        Clear search
                                    </button>
                                </div>

                            </div>


                        </aside>

                    </div>

                </div>
            @endif

        </div>
        @endif

    </x-filament::section>
</x-filament-widgets::widget>
