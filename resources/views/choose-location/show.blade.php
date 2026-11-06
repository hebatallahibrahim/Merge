@extends('choose-location.layout')

@section('title', 'Choose the well location')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@section('content')
    <h1>Where should this well be built?</h1>
    <p class="muted">Well <span class="ref">{{ $project->project_id }}</span>
        @if ($project->wellType) · {{ $project->wellType->name }} @endif
        @if ($request->implementer) · for {{ $request->implementer->name }} @endif</p>

    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    @if ($countries->isEmpty())
        <p>There are no countries to choose from for this well. Please let the {{ $charity }} team know, and they will assign it.</p>
    @else
        <form method="post" action="{{ route('choose-location.store', $request->token) }}">
            @csrf
            <label class="field">Country</label>
            <div class="countries" role="radiogroup" aria-label="Country">
                @foreach ($countries as $country)
                    <label class="country">
                        <input type="radio" name="country_id" value="{{ $country->id }}" data-name="{{ $country->name }}" required
                               @checked((int) old('country_id') === $country->id)>
                        <span>{{ $country->name }}</span>
                    </label>
                @endforeach
            </div>

            <div class="row">
                <div>
                    <label class="field" for="region_id">Province / city <span class="muted">(optional)</span></label>
                    <select id="region_id" name="region_id" disabled>
                        <option value="">Choose a country first</option>
                    </select>
                </div>
                <div>
                    <label class="field" for="new_region">Not in the list? <span class="muted">(type it)</span></label>
                    <input id="new_region" name="new_region" type="text" maxlength="255" value="{{ old('new_region') }}">
                </div>
            </div>

            <label class="field" for="village">Village / site <span class="muted">(optional)</span></label>
            <div class="row find">
                <input id="village" name="village" type="text" maxlength="255" value="{{ old('village') }}">
                <button type="button" class="secondary" id="find">Find on the map</button>
            </div>

            <label class="field">Exact point <span class="muted">(optional: click the map or drag the pin)</span></label>
            <div id="map" aria-label="Map: click to set the well's position"></div>
            <div class="row">
                <input name="latitude" id="latitude" type="number" step="any" min="-90" max="90" placeholder="Latitude, e.g. 25.3960" value="{{ old('latitude') }}" aria-label="Latitude">
                <input name="longitude" id="longitude" type="number" step="any" min="-180" max="180" placeholder="Longitude, e.g. 68.3578" value="{{ old('longitude') }}" aria-label="Longitude">
            </div>
            <div class="row">
                <button type="button" class="secondary" id="here">Use my current location</button>
                <button type="button" class="secondary" id="clear">Clear the point</button>
            </div>
            <p class="muted" id="map-status" role="status"></p>

            <button type="submit">Confirm location</button>
            <p class="muted" style="margin-top: 12px">This link works once, until {{ $request->expires_at->format('d M Y') }}.</p>
        </form>

        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
                integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
        <script>
            (() => {
                const regions = @json($regions);
                const select = document.getElementById('region_id');
                const oldRegion = @json(old('region_id'));
                const lat = document.getElementById('latitude');
                const lng = document.getElementById('longitude');
                const status = document.getElementById('map-status');
                const say = (text) => { status.textContent = text; };

                // The map is a help, not a requirement: without it (blocked or
                // offline) the point can still be typed in.
                let map = null, pin = null;
                if (window.L) {
                    map = L.map('map', { scrollWheelZoom: false }).setView([12, 15], 2);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors',
                    }).addTo(map);
                    map.on('click', (e) => place(e.latlng.lat, e.latlng.lng, false));
                } else {
                    document.getElementById('map').hidden = true;
                    document.getElementById('find').hidden = true;
                }

                const place = (la, lo, move) => {
                    lat.value = Number(la).toFixed(7);
                    lng.value = Number(lo).toFixed(7);
                    if (!map) return;
                    if (!pin) {
                        pin = L.marker([la, lo], { draggable: true }).addTo(map);
                        pin.on('dragend', () => { const p = pin.getLatLng(); place(p.lat, p.lng, false); });
                    } else {
                        pin.setLatLng([la, lo]);
                    }
                    if (move) map.setView([la, lo], Math.max(map.getZoom(), 14));
                };

                const typed = () => {
                    const la = parseFloat(lat.value), lo = parseFloat(lng.value);
                    if (!isNaN(la) && !isNaN(lo) && Math.abs(la) <= 90 && Math.abs(lo) <= 180) place(la, lo, true);
                };
                lat.addEventListener('change', typed);
                lng.addEventListener('change', typed);

                // Moves the map to a place by name (OpenStreetMap's search).
                const country = () => document.querySelector('input[name=country_id]:checked');
                const regionName = () => select.value ? select.options[select.selectedIndex].text : document.getElementById('new_region').value.trim();
                const go = async (query, zoomTo) => {
                    if (!map || !query) return false;
                    try {
                        const res = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(query), { headers: { 'Accept-Language': 'en' } });
                        const hit = (await res.json())[0];
                        if (!hit) return false;
                        const b = hit.boundingbox.map(Number);
                        map.fitBounds([[b[0], b[2]], [b[1], b[3]]], { maxZoom: zoomTo });
                        return true;
                    } catch (e) { return false; }
                };
                const area = () => [regionName(), country()?.dataset.name].filter(Boolean).join(', ');

                const fill = (countryId) => {
                    const list = regions[countryId] || [];
                    select.length = 0;
                    select.add(new Option(list.length ? 'Anywhere in the country' : 'None on file, type it', ''));
                    list.forEach(r => select.add(new Option(r.name, r.id, false, String(r.id) === String(oldRegion))));
                    select.disabled = list.length === 0;
                };
                document.querySelectorAll('input[name=country_id]').forEach(input => {
                    input.addEventListener('change', () => { fill(input.value); go(input.dataset.name, 7); });
                    if (input.checked) fill(input.value);
                });
                select.addEventListener('change', () => go(area(), 10));
                document.getElementById('new_region').addEventListener('change', () => go(area(), 10));

                document.getElementById('find').addEventListener('click', async () => {
                    const village = document.getElementById('village').value.trim();
                    if (!village && !country()) { say('Choose a country, or type a village, first.'); return; }
                    say('Searching…');
                    const found = await go([village, area()].filter(Boolean).join(', '), 15);
                    say(found ? 'Found it. Click the exact spot on the map to set the pin.' : 'Not found on the map. Zoom in and click the spot instead.');
                });

                // On site, the phone's own GPS is the quickest way to give the point.
                document.getElementById('here').addEventListener('click', () => {
                    if (!navigator.geolocation) { say('This device cannot share its location.'); return; }
                    say('Finding your location…');
                    navigator.geolocation.getCurrentPosition(pos => {
                        place(pos.coords.latitude, pos.coords.longitude, true);
                        say('Pin set where you are (accurate to about ' + Math.round(pos.coords.accuracy) + ' m).');
                    }, () => say('Could not get the location. Click the map instead.'), { enableHighAccuracy: true, timeout: 15000 });
                });

                document.getElementById('clear').addEventListener('click', () => {
                    lat.value = ''; lng.value = '';
                    if (pin) { pin.remove(); pin = null; }
                    say('');
                });

                if (lat.value && lng.value) typed();
            })();
        </script>
    @endif
@endsection
