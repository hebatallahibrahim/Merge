@extends('choose-location.layout')

@section('title', 'Location saved')

@section('content')
    <div class="icon" aria-hidden="true">💧</div>
    <h1>Thank you, the location is saved</h1>
    <p>Well <span class="ref">{{ $project->project_id }}</span> will be built in <strong>{{ $place }}</strong>.</p>
    <p class="muted">The {{ $charity }} team has been told and will take it from here.</p>
@endsection
