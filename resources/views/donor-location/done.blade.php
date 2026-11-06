@extends('donor-location.layout')

@section('title', 'Thank you')

@section('content')
    <div class="icon" aria-hidden="true">💧</div>
    <h1>Thank you, your choice is saved</h1>
    <p>Your well <span class="ref">{{ $project->project_id }}</span> will be built in <strong>{{ $place }}</strong>.</p>
    <p class="muted">Our team will now find the right partner and site, and we will keep you updated as the work goes on.</p>
@endsection
