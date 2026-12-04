@php
    use App\Domain\Lifecycle\Models\ProjectLifecycleEvent;
    use App\Domain\Lifecycle\Support\StepStatus;
    use App\Domain\Lifecycle\Support\WaterWellSteps;

    $label = fn (?string $key) => WaterWellSteps::find($key)?->label ?? ($key ?? '—');
    $status = fn (?string $value) => StepStatus::tryFrom((string) $value)?->label() ?? '—';
@endphp

@if ($events->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">No changes recorded yet.</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <th class="py-2 pe-4">When</th>
                    <th class="py-2 pe-4">Change</th>
                    <th class="py-2">By</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($events as $event)
                    <tr class="align-top">
                        <td class="whitespace-nowrap py-2 pe-4 text-gray-500 dark:text-gray-400">{{ $event->occurred_at?->format('d M Y H:i') }}</td>
                        <td class="py-2 pe-4">
                            @if ($event->kind === ProjectLifecycleEvent::KIND_POSITION)
                                <span class="font-medium">Moved to {{ $label($event->to_value) }}</span>
                                @if ($event->from_value)
                                    <span class="text-gray-500 dark:text-gray-400">from {{ $label($event->from_value) }}</span>
                                @endif
                            @else
                                <span class="font-medium">{{ $label($event->step) }}</span>:
                                {{ $status($event->from_value) }} → <span class="font-medium">{{ $status($event->to_value) }}</span>
                            @endif
                            @if ($event->note)
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $event->note }}</div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap py-2">{{ $event->user?->name ?? 'System' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
