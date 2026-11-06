<x-mail::message>
# {{ $donor !== '' ? "Dear {$donor}," : 'Dear donor,' }}

Thank you for funding a water well with {{ $charity }}. Your gift did not say where the well should be built, so we would like you to choose.

<x-mail::button :url="$url" color="primary">
Choose the location
</x-mail::button>

Your well's reference is **{{ $project->project_id }}**. If you would rather leave it to us, there is nothing to do: our team will choose a place where it is most needed.

The link works once, until {{ $expires }}.

With thanks,<br>
{{ $charity }}
</x-mail::message>
