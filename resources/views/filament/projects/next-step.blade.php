{{--
    Where the well is in its journey, and what it needs next.
    The button runs the same stage action as the Projects list.
--}}
@php
    use App\Domain\Project\Support\NextStep;
@endphp

{{-- Kept here rather than in the Vite theme so the page ships without a front-end build. --}}
<style>
    .wms-progress { display: grid; gap: 1rem; }
    .wms-tracker { display: flex; gap: .25rem; margin: 0; padding: .875rem 1rem; list-style: none; overflow-x: auto;
        background: #fff; border: 1px solid #e5e7eb; border-radius: .75rem; }
    .wms-tracker__item { flex: 1 0 6.5rem; display: flex; flex-direction: column; align-items: center; gap: .375rem;
        position: relative; text-align: center; }
    .wms-tracker__item:not(:first-child)::before { content: ""; position: absolute; top: .875rem; right: 50%; width: 100%;
        height: 2px; background: #e5e7eb; z-index: 0; }
    .wms-tracker__item--done:not(:first-child)::before,
    .wms-tracker__item--current:not(:first-child)::before { background: var(--primary-500); }
    .wms-tracker__dot { position: relative; z-index: 1; display: grid; place-items: center; width: 1.75rem; height: 1.75rem;
        border-radius: 9999px; font-size: .75rem; font-weight: 600; background: #f3f4f6; color: #6b7280; border: 2px solid #e5e7eb; }
    .wms-tracker__item--done .wms-tracker__dot { background: var(--primary-500); border-color: var(--primary-500); color: #111827; }
    .wms-tracker__item--current .wms-tracker__dot { background: #fff; border-color: var(--primary-500); color: #111827;
        box-shadow: 0 0 0 4px color-mix(in oklab, var(--primary-500) 25%, transparent); }
    .wms-tracker__item--off .wms-tracker__dot { opacity: .5; }
    .wms-tracker__label { font-size: .75rem; color: #6b7280; line-height: 1.2; }
    .wms-tracker__item--current .wms-tracker__label { color: #111827; font-weight: 600; }

    .wms-next { background: #fff; border: 1px solid #e5e7eb; border-left: 4px solid var(--primary-500); border-radius: .75rem;
        padding: 1rem 1.25rem; }
    .wms-next--done { border-left-color: var(--success-500); }
    .wms-next--cancelled { border-left-color: var(--danger-500); }
    .wms-next__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem 1.5rem; }
    .wms-next__eyebrow { margin: 0; font-size: .75rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #6b7280; }
    .wms-next__title { margin: .125rem 0 0; font-size: 1.125rem; font-weight: 700; color: #111827; }
    .wms-next__text { margin: .25rem 0 0; font-size: .875rem; color: #4b5563; max-width: 48rem; }
    .wms-next__action { display: flex; flex-direction: column; align-items: flex-end; gap: .25rem; }
    .wms-next__hint { margin: 0; font-size: .8125rem; color: #6b7280; }
    .wms-next__checks { display: grid; gap: .625rem; margin: 1rem 0 0; padding: .875rem 0 0; list-style: none; border-top: 1px solid #f3f4f6; }
    .wms-check { display: flex; gap: .625rem; align-items: flex-start; }
    .wms-check__icon { flex: none; margin-top: .0625rem; color: #9ca3af; }
    .wms-check--done .wms-check__icon { color: var(--success-500); }
    .wms-check__label { margin: 0; font-size: .875rem; font-weight: 600; color: #111827; }
    .wms-check--done .wms-check__label { color: #4b5563; font-weight: 500; }
    .wms-check__detail { margin: .125rem 0 0; font-size: .8125rem; color: #6b7280; }
</style>

<div class="wms-progress">
    <ol class="wms-tracker" aria-label="Project stages">
        @foreach (NextStep::MILESTONES as $i => $label)
            @php
                $state = match (true) {
                    // The stage it had reached counts as done; nothing after it was.
                    $cancelled => $i <= $milestone ? 'done' : 'off',
                    $i < $milestone || ($i === $milestone && $step->finished) => 'done',
                    $i === $milestone => 'current',
                    default => 'todo',
                };
            @endphp
            <li class="wms-tracker__item wms-tracker__item--{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                <span class="wms-tracker__dot">
                    @if ($state === 'done')
                        <x-filament::icon icon="heroicon-m-check" class="h-4 w-4" />
                    @else
                        {{ $i + 1 }}
                    @endif
                </span>
                <span class="wms-tracker__label">{{ $label }}</span>
            </li>
        @endforeach
    </ol>

    <section @class(['wms-next', 'wms-next--done' => $step->finished, 'wms-next--cancelled' => $cancelled])>
        <div class="wms-next__head">
            <div>
                <p class="wms-next__eyebrow">{{ $step->finished ? 'Status' : 'Next step' }}</p>
                <h2 class="wms-next__title">{{ $step->title }}</h2>
                @if ($step->explanation !== '')
                    <p class="wms-next__text">{{ $step->explanation }}</p>
                @endif
            </div>

            @if ($step->action && ! $step->finished && ($canRunAction ?? false))
                {{-- Greyed out while a check is open, so it never looks ready and then refuses. --}}
                <div class="wms-next__action">
                    @if ($step->isBlocked())
                        <x-filament::button color="gray" disabled>
                            {{ $step->actionLabel }}
                        </x-filament::button>
                        <p class="wms-next__hint">
                            {{ $step->openChecks() }} of {{ count($step->checks) }} {{ count($step->checks) === 1 ? 'thing' : 'things' }} still missing
                        </p>
                    @else
                        <x-filament::button
                            wire:click="mountAction('{{ $step->action }}')"
                            :color="$step->isReady() ? 'primary' : 'gray'"
                            :icon="$step->isReady() ? 'heroicon-m-arrow-right' : null"
                            icon-position="after"
                        >
                            {{ $step->actionLabel }}
                        </x-filament::button>
                    @endif
                </div>
            @endif
        </div>

        @if ($step->checks !== [])
            <ul class="wms-next__checks">
                @foreach ($step->checks as $check)
                    <li @class(['wms-check', 'wms-check--done' => $check['done']])>
                        <x-filament::icon
                            :icon="$check['done'] ? 'heroicon-s-check-circle' : 'heroicon-o-clock'"
                            class="wms-check__icon h-5 w-5"
                        />
                        <div>
                            <p class="wms-check__label">{{ $check['label'] }}</p>
                            @if ($check['detail'])
                                <p class="wms-check__detail">{{ $check['detail'] }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
