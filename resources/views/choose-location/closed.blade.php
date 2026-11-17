@extends('choose-location.layout')

@section('title', 'Link closed')

@section('content')
    @if ($reason === 'used')
        <h1>The location is already saved</h1>
        <p>Well <span class="ref">{{ $project?->project_id }}</span> has its location{!! $place !== '' ? ': <strong>'.e($place).'</strong>' : '' !!}.</p>
    @elseif ($reason === 'expired')
        <h1>This link has expired</h1>
        <p>A newer link may have been sent, or the {{ $charity }} team will assign the location. Ask them for a new link if you still need one.</p>
    @else
        <h1>The location has already been chosen</h1>
        <p>Well <span class="ref">{{ $project?->project_id }}</span> already has its location{!! $place !== '' ? ': <strong>'.e($place).'</strong>' : '' !!}, so there is nothing more to do.</p>
    @endif
@endsection
