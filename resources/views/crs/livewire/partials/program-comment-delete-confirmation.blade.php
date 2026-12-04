<div class="space-y-2">
    <blockquote class="break-words">“{{ $excerpt }}”</blockquote>
    @if ($thread)
        <p>This will remove the thread and {{ $replies }} {{ Illuminate\Support\Str::plural('reply', $replies) }}.</p>
    @elseif ($replies > 0)
        <p>The replies will remain accessible under a deleted-comment placeholder.</p>
    @endif
    <p>This action cannot be undone.</p>
</div>
