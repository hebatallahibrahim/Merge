@extends('donor-location.layout')

@section('title', 'Link closed')

@section('content')
    @if ($reason === 'used')
        <h1>Your choice is already saved</h1>
        <p>The location for well <span class="ref">{{ $project?->project_id }}</span> has been chosen.
            @if ($project?->country) It will be built in <strong>{{ collect([$project->region?->name, $project->country->name])->filter()->implode(', ') }}</strong>. @endif</p>
    @elseif ($reason === 'expired')
        <h1>This link has expired</h1>
        <p>Our team will choose a place where your well is most needed. If you would still like to choose, reply to the email and we will send a new link.</p>
    @else
        <h1>The location has already been chosen</h1>
        <p>Your well <span class="ref">{{ $project?->project_id }}</span> already has its location, so there is nothing more to do. Thank you.</p>
    @endif
@endsection
