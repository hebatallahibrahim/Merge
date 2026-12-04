@php
    use App\Domain\Donation\Models\DonorCommunication;
    use App\Domain\Donation\Support\DonorEmailBody;
    use App\Domain\Donation\Support\DonorEmailTemplates;

    // The latest few; the Communication tab holds the whole history.
    $entries = $getRecord()->communications()->limit(4)->get();
    $total = $getRecord()->communications()->count();
@endphp

@if ($entries->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">No communication yet. Send Email and Add Communication record it here.</p>
@else
    <ol class="relative grid gap-4 border-s border-gray-200 ps-5 dark:border-white/10">
        @foreach ($entries as $entry)
            @php
                [$icon, $tone] = match (true) {
                    $entry->isDraft() => ['heroicon-o-pencil-square', 'text-warning-600 bg-warning-50 dark:bg-warning-500/10'],
                    $entry->kind === DonorCommunication::KIND_EMAIL_SENT => ['heroicon-o-envelope', 'text-primary-600 bg-primary-50 dark:bg-primary-500/10'],
                    $entry->kind === DonorCommunication::KIND_CLARIFICATION_REQUEST => ['heroicon-o-question-mark-circle', 'text-warning-600 bg-warning-50 dark:bg-warning-500/10'],
                    $entry->kind === DonorCommunication::KIND_PHONE_CALL => ['heroicon-o-phone', 'text-gray-600 bg-gray-100 dark:bg-white/5'],
                    default => ['heroicon-o-chat-bubble-oval-left-ellipsis', 'text-info-600 bg-info-50 dark:bg-info-500/10'],
                };
                $title = DonorEmailTemplates::label($entry->template) ?? ($entry->subject ?: $entry->kindLabel());
            @endphp
            <li class="relative">
                <span class="absolute -start-[1.95rem] top-0 flex h-7 w-7 items-center justify-center rounded-full ring-4 ring-white dark:ring-gray-900 {{ $tone }}">
                    <x-filament::icon :icon="$icon" class="h-4 w-4" />
                </span>
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-sm font-semibold">{{ $title }}</span>
                    <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $entry->occurred_at?->format('d M Y') }}</span>
                </div>
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    {{ $entry->kindLabel() }}@if ($entry->user) · {{ $entry->user->name }}@endif
                </p>
                @if (filled($entry->body))
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ str(DonorEmailBody::toText($entry->body))->squish()->limit(110) }}</p>
                @endif
            </li>
        @endforeach
    </ol>

    @if ($total > $entries->count())
        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">{{ $total - $entries->count() }} earlier, in the Communication tab.</p>
    @endif
@endif
