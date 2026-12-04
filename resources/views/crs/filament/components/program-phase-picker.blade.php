@php
    $phasePath = $getStatePath();
    $parentPath = $field->getContainer()->getStatePath();
    $subPhasePath = filled($parentPath) ? "{$parentPath}.sub_phase" : 'sub_phase';
    $subPhaseOrder = array_flip(array_column(\App\Crs\Enums\ProjectSubPhase::cases(), 'value'));
    $phaseColors = \Filament\Support\Facades\FilamentColor::getColors();
    $subPhases = [];
    foreach (array_keys($phases) as $phaseValue) {
        $subPhases[$phaseValue] = \App\Crs\Enums\ProjectSubPhase::optionsFor($phaseValue);
    }
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="program-phase-picker"
        x-data="{
            phase: $wire.entangle(@js($phasePath)),
            subPhase: $wire.entangle(@js($subPhasePath)),
            choosePhase(value, onlyOption) {
                this.phase = value;
                this.subPhase = onlyOption;
            },
        }"
    >
        <fieldset @disabled($isDisabled())>
            <legend>
                Phase
                @if ($isRequired())
                    <span class="program-phase-required" aria-hidden="true">*</span>
                @endif
            </legend>
            <div class="program-phase-tabs">
                @foreach ($phases as $value => $label)
                    @php
                        $phaseStatus = \App\Crs\Enums\ProjectStatus::from($value);
                        $phaseColor = $phaseStatus->getColor();
                        $palette = is_array($phaseColor) ? $phaseColor : ($phaseColors[$phaseColor] ?? []);
                    @endphp
                    <label class="program-phase-option">
                        <input
                            type="radio"
                            name="{{ $getId() }}-phase"
                            value="{{ $value }}"
                            :checked="phase === @js($value)"
                            @change="choosePhase(@js($value), @js(\App\Crs\Enums\ProjectSubPhase::onlyOption($value)))"
                            @if ($isRequired()) aria-required="true" @endif
                        >
                        <span>
                            <x-filament::icon
                                :icon="$phaseStatus->getIcon()"
                                class="program-phase-icon"
                                style="--phase-icon-light: {{ $palette[700] ?? 'currentColor' }}; --phase-icon-dark: {{ $palette[300] ?? 'currentColor' }}"
                                aria-hidden="true"
                            />
                            {{ $label }}
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <p class="program-phase-hint" x-cloak x-show="!phase">
            {{ $field->getRecord()?->status === \App\Crs\Enums\ProjectStatus::Draft
                ? 'Drafts start in Pre-Approval when submitted unless another phase is selected.'
                : 'Select a phase to see its sub-phases.' }}
        </p>

        @foreach ($subPhases as $phaseValue => $options)
            <fieldset class="program-sub-phases" x-cloak x-show="phase === @js($phaseValue)" @disabled($isDisabled())>
                <legend>Sub-phase</legend>
                <div class="program-sub-phase-list">
                    @foreach ($options as $value => $label)
                        <label class="program-sub-phase-option">
                            <input
                                type="radio"
                                name="{{ $getId() }}-sub-phase"
                                value="{{ $value }}"
                                x-model="subPhase"
                            >
                            <span class="program-sub-phase-number">{{ $subPhaseOrder[$value] + 1 }}.</span>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        @error($subPhasePath)
            <p class="program-phase-error" role="alert">{{ $message }}</p>
        @enderror
    </div>
</x-dynamic-component>

@once
    <style>
        .program-phase-picker {
            --phase-border: #d4d4d8;
            --phase-muted: #52525b;
            --phase-hover: #f4f4f5;
            --phase-active-bg: #fffbeb;
            --phase-active-hover: #fef3c7;
            --phase-active-text: #78350f;
            --phase-accent: #b45309;
            --phase-error: #b91c1c;
        }

        .dark .program-phase-picker {
            --phase-border: #52525b;
            --phase-muted: #d4d4d8;
            --phase-hover: #27272a;
            --phase-active-bg: #422006;
            --phase-active-hover: #5b3008;
            --phase-active-text: #fde68a;
            --phase-accent: #fbbf24;
            --phase-error: #fca5a5;
        }

        .program-phase-picker [x-cloak] {
            display: none !important;
        }

        .program-phase-picker legend {
            margin-bottom: .5rem;
            font-size: .875rem;
            font-weight: 600;
        }

        .program-phase-required {
            color: var(--phase-error);
        }

        .program-phase-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: .25rem .5rem;
            border-bottom: 1px solid var(--phase-border);
        }

        .program-phase-option {
            position: relative;
        }

        .program-phase-option input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
        }

        .program-phase-option span {
            display: flex;
            align-items: center;
            gap: .375rem;
            min-height: 2.75rem;
            padding: .375rem .75rem;
            border-bottom: 2px solid transparent;
            border-radius: .375rem .375rem 0 0;
            color: var(--phase-muted);
            font-size: .875rem;
            font-weight: 500;
            cursor: pointer;
        }

        .program-phase-option .program-phase-icon {
            width: 1.125rem;
            height: 1.125rem;
            flex-shrink: 0;
            color: var(--phase-icon-light);
        }

        .dark .program-phase-option .program-phase-icon {
            color: var(--phase-icon-dark);
        }

        .program-phase-option input:not(:disabled):not(:checked) + span:hover {
            background: var(--phase-hover);
        }

        .program-phase-option input:checked + span {
            border-bottom-color: var(--phase-accent);
            background: var(--phase-active-bg);
            color: var(--phase-active-text);
        }

        .program-phase-option input:focus-visible + span,
        .program-sub-phase-option:has(input:focus-visible) {
            outline: 2px solid var(--phase-accent);
            outline-offset: 2px;
        }

        .program-sub-phases, .program-phase-hint {
            margin-top: 1rem;
        }

        .program-sub-phase-list {
            display: grid;
            max-width: 32rem;
            gap: .375rem;
        }

        .program-sub-phase-option {
            display: flex;
            align-items: center;
            gap: .625rem;
            min-height: 2.75rem;
            padding: .375rem .75rem;
            border: 1px solid var(--phase-border);
            border-radius: .5rem;
            font-size: .875rem;
            cursor: pointer;
        }

        .program-sub-phase-option input {
            flex-shrink: 0;
            accent-color: var(--phase-accent);
        }

        .program-sub-phase-number {
            min-width: 1.5rem;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
        }

        .program-sub-phase-option:has(input:not(:checked):not(:disabled)):hover {
            background: var(--phase-hover);
        }

        .program-sub-phase-option:has(input:checked) {
            border-color: var(--phase-accent);
            background: var(--phase-active-bg);
            color: var(--phase-active-text);
        }

        @media (hover: hover) {
            .program-sub-phase-option:has(input:checked:not(:disabled)):hover {
                background: var(--phase-active-hover);
            }
        }

        .program-phase-picker fieldset:disabled label,
        .program-phase-picker fieldset:disabled span {
            cursor: default;
        }

        .program-phase-hint, .program-phase-error {
            font-size: .875rem;
        }

        .program-phase-hint {
            color: var(--phase-muted);
        }

        .program-phase-error {
            margin-top: .5rem;
            color: var(--phase-error);
        }

        @media (max-width: 639px) {
            .program-phase-tabs {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: .375rem;
                border-bottom: 0;
            }

            .program-phase-option:last-child:nth-child(odd) {
                grid-column: 1 / -1;
            }

            .program-phase-option span {
                padding-inline: .5rem;
                border: 1px solid var(--phase-border);
                border-radius: .5rem;
                font-size: .8125rem;
                line-height: 1.2;
                overflow-wrap: anywhere;
            }

            .program-phase-option input:checked + span {
                border-color: var(--phase-accent);
            }

            .program-objection-options.fi-btn-group {
                width: 100%;
                min-width: 0;
                grid-auto-flow: row;
                grid-template-columns: minmax(0, 1fr);
                gap: .5rem;
                box-shadow: none;
            }

            .program-objection-options.fi-btn-group > .fi-btn:nth-child(n) {
                min-width: 0;
                min-height: 2.75rem;
                margin: 0;
                border: 1px solid color-mix(in srgb, currentColor 20%, transparent);
                border-radius: .5rem;
                box-shadow: none;
                white-space: normal;
            }
        }
    </style>
@endonce
