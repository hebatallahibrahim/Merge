<x-mail::message>
# {{ $greeting }}

A new well has been funded and needs a location. Please choose where it should be built: the country, and the province, village and exact point on the map if you know them.

<x-mail::panel>
Well **{{ $project->project_id }}**{{ $project->wellType ? " · {$project->wellType->name}" : "" }}
</x-mail::panel>

<x-mail::button :url="$url" color="primary">
Choose the location
</x-mail::button>

Your choice is saved in our system straight away. The link works once, until {{ $expires }}.

With thanks,<br>
{{ $charity }}
</x-mail::message>
