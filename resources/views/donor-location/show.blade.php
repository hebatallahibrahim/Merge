@extends('donor-location.layout')

@section('title', 'Choose where your well is built')

@section('content')
    <h1>Where should your well be built?</h1>
    <p>Thank you for your gift. Choose the country, and a province if you like, and our team will start from there.</p>
    <p class="muted">Well <span class="ref">{{ $project->project_id }}</span>
        @if ($project->wellType) · {{ $project->wellType->name }} @endif</p>

    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    @if ($countries->isEmpty())
        <p>There are no countries to choose from just now. Our team will choose a place where it is most needed.</p>
    @else
        <form method="post" action="{{ route('donor-location.store', $request->token) }}">
            @csrf
            <div class="countries" role="radiogroup" aria-label="Country">
                @foreach ($countries as $country)
                    <label class="country">
                        <input type="radio" name="country_id" value="{{ $country->id }}" required
                               @checked((int) old('country_id') === $country->id)>
                        <span>{{ $country->name }}</span>
                    </label>
                @endforeach
            </div>

            <div id="region-box" hidden>
                <label class="field" for="region_id">Province or city <span class="muted">(optional)</span></label>
                <select id="region_id" name="region_id">
                    <option value="">Anywhere in the country</option>
                </select>
            </div>

            <button type="submit">Confirm location</button>
            <p class="muted" style="margin-top: 12px">This link works once, until {{ $request->expires_at->format('d M Y') }}.</p>
        </form>

        <script>
            (() => {
                const regions = @json($regions);
                const box = document.getElementById('region-box');
                const select = document.getElementById('region_id');
                const fill = (countryId) => {
                    const list = regions[countryId] || [];
                    select.length = 1;
                    list.forEach(r => select.add(new Option(r.name, r.id)));
                    box.hidden = list.length === 0;
                };
                document.querySelectorAll('input[name=country_id]').forEach(input => {
                    input.addEventListener('change', () => fill(input.value));
                    if (input.checked) fill(input.value);
                });
            })();
        </script>
    @endif
@endsection
