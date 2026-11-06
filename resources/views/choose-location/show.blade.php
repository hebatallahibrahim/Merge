@extends('choose-location.layout')

@section('title', 'Choose the well location')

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
                        <input type="radio" name="country_id" value="{{ $country->id }}" required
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
            <input id="village" name="village" type="text" maxlength="255" value="{{ old('village') }}">

            <label class="field">GPS point <span class="muted">(optional)</span></label>
            <div class="row">
                <input name="latitude" id="latitude" type="number" step="any" min="-90" max="90" placeholder="Latitude, e.g. 25.3960" value="{{ old('latitude') }}" aria-label="Latitude">
                <input name="longitude" id="longitude" type="number" step="any" min="-180" max="180" placeholder="Longitude, e.g. 68.3578" value="{{ old('longitude') }}" aria-label="Longitude">
            </div>
            <button type="button" class="secondary" id="here">Use my current location</button>
            <p class="muted" id="here-status" role="status"></p>

            <button type="submit">Confirm location</button>
            <p class="muted" style="margin-top: 12px">This link works once, until {{ $request->expires_at->format('d M Y') }}.</p>
        </form>

        <script>
            (() => {
                const regions = @json($regions);
                const select = document.getElementById('region_id');
                const old = @json(old('region_id'));
                const fill = (countryId) => {
                    const list = regions[countryId] || [];
                    select.length = 0;
                    select.add(new Option(list.length ? 'Anywhere in the country' : 'None on file, type it', ''));
                    list.forEach(r => select.add(new Option(r.name, r.id, false, String(r.id) === String(old))));
                    select.disabled = list.length === 0;
                };
                document.querySelectorAll('input[name=country_id]').forEach(input => {
                    input.addEventListener('change', () => fill(input.value));
                    if (input.checked) fill(input.value);
                });

                // On site, the phone's own GPS is the quickest way to give the point.
                const status = document.getElementById('here-status');
                document.getElementById('here').addEventListener('click', () => {
                    if (!navigator.geolocation) { status.textContent = 'This device cannot share its location.'; return; }
                    status.textContent = 'Finding your location…';
                    navigator.geolocation.getCurrentPosition(pos => {
                        document.getElementById('latitude').value = pos.coords.latitude.toFixed(7);
                        document.getElementById('longitude').value = pos.coords.longitude.toFixed(7);
                        status.textContent = 'Location filled in (accurate to about ' + Math.round(pos.coords.accuracy) + ' m).';
                    }, () => { status.textContent = 'Could not get the location. Type it instead.'; }, { enableHighAccuracy: true, timeout: 15000 });
                });
            })();
        </script>
    @endif
@endsection
