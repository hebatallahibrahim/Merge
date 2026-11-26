{{-- <x-filament-widgets::widget>
    <x-filament::section>
         Widget content 
    </x-filament::section>
</x-filament-widgets::widget> --}}
<div id="map" style="height: 600px; width: 100%;"></div>

@once
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
@endonce

<script>
    document.addEventListener('livewire:initialized', () => {
        const map = L.map('map').setView([20, 0], 2); // مركز الخريطة

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap'
        }).addTo(map);

        const activeCountries = @json($activeCountries);
        const countryCounts = @json($countryCounts);

        fetch('https://raw.githubusercontent.com/datasets/geo-countries/master/data/countries.geojson')
            .then(response => response.json())
            .then(data => {
                L.geoJSON(data, {
                    style: feature => {
                        const country = feature.properties.ADMIN;
                        const isActive = activeCountries.includes(country);
                        const count = countryCounts[country] || 0;

                        return {
                            fillColor: isActive ? '#22c55e' : '#e5e7eb',
                            weight: 1,
                            opacity: 1,
                            color: isActive ? '#15803d' : '#9ca3af',
                            fillOpacity: isActive ? 0.7 : 0.4,
                        };
                    },
                    onEachFeature: (feature, layer) => {
                        const country = feature.properties.ADMIN;
                        const count = countryCounts[country] || 0;

                        layer.bindPopup(`<b>${country}</b><br>المشاريع: ${count}`);

                        if (!count) {
                            layer.options.interactive = false; // disable click
                        }
                    }
                }).addTo(map);
            });
        })
</script>