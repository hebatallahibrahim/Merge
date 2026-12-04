@php
    $phases = \App\Crs\Enums\ProjectStatus::selectableOptions();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <fieldset
        class="space-y-2"
        aria-describedby="{{ $getId() }}-help"
        @disabled($isDisabled())
        x-data="{
            state: $wire.$entangle(@js($getStatePath()), @js($isLive())),
            get selected() {
                return this.state ?? [];
            },
            selectPhase(phase, subPhases, checked) {
                const otherSelections = this.selected.filter(value => value !== phase && !subPhases.includes(value));
                this.state = checked ? [...otherSelections, phase] : otherSelections;
            },
            selectSubPhase(phase, subPhases, subPhase, checked) {
                const selections = this.selected.includes(phase)
                    ? [...this.selected.filter(value => value !== phase), ...subPhases]
                    : this.selected;
                this.state = checked
                    ? [...new Set([...selections, subPhase])]
                    : selections.filter(value => value !== subPhase);
            },
        }"
    >
        <legend class="sr-only">Phase and Sub-phase</legend>
        <p id="{{ $getId() }}-help" class="text-xs text-gray-600 dark:text-gray-400">
            Select a whole phase or expand it to choose specific sub-phases.
        </p>

        <div class="divide-y divide-gray-200 overflow-hidden rounded-lg border border-gray-200 dark:divide-white/10 dark:border-white/10">
            @foreach ($phases as $phase => $label)
                @php
                    $subPhases = \App\Crs\Enums\ProjectSubPhase::optionsFor($phase);
                    $subPhaseKeys = array_keys($subPhases);
                    $panelId = $getId() . '-' . $phase;
                @endphp

                <div x-data="{ expanded: false }">
                    <div class="flex items-center justify-between gap-2">
                        <label class="flex min-h-9 min-w-0 flex-1 cursor-pointer items-center gap-2 px-2.5 py-1.5 text-sm font-medium">
                            <input
                                type="checkbox"
                                class="fi-checkbox-input shrink-0"
                                :checked="selected.includes(@js($phase))"
                                x-effect="$el.indeterminate = !selected.includes(@js($phase)) && @js($subPhaseKeys).some(value => selected.includes(value))"
                                @change="selectPhase(@js($phase), @js($subPhaseKeys), $event.target.checked)"
                            >
                            <span>{{ $label }}</span>
                        </label>

                        @if ($subPhases !== [])
                            <button
                                type="button"
                                class="me-1 inline-flex size-8 shrink-0 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-primary-600 dark:text-gray-400 dark:hover:bg-white/10"
                                aria-label="{{ $label }} sub-phases"
                                aria-controls="{{ $panelId }}"
                                :aria-expanded="expanded"
                                @click="expanded = !expanded"
                            >
                                <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 transition-transform duration-200" x-bind:class="expanded && 'rotate-180'" aria-hidden="true" />
                            </button>
                        @endif
                    </div>

                    @if ($subPhases !== [])
                        <div
                            id="{{ $panelId }}"
                            x-cloak
                            x-show="expanded"
                            x-collapse.duration.180ms
                        >
                            <div class="space-y-0.5 border-t border-gray-200 bg-gray-50 py-1 ps-5 pe-2 dark:border-white/10 dark:bg-white/5">
                                @foreach ($subPhases as $subPhase => $subPhaseLabel)
                                    <label class="flex min-h-8 cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-white/10">
                                        <input
                                            type="checkbox"
                                            class="fi-checkbox-input mt-0.5 shrink-0"
                                            :checked="selected.includes(@js($phase)) || selected.includes(@js($subPhase))"
                                            @change="selectSubPhase(@js($phase), @js($subPhaseKeys), @js($subPhase), $event.target.checked)"
                                        >
                                        <span>{{ $subPhaseLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </fieldset>
</x-dynamic-component>
