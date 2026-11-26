<x-filament-panels::page>
    <div>
        {{-- <style>
            html.rw-page .sticky-hscroll {
                display: none !important;
            }
        </style> --}}
        <form id="project-report-form" wire:submit.prevent="show" class="space-y-6">
            {{ $this->form }}

            <div class="flex justify-end">
                <x-filament::button type="submit" size="lg">
                    Generate Report
                </x-filament::button>
            </div>
        </form>

        {{-- @if ($showResults)
            <div class="mt-8">
                {{ $this->table }}
            </div>
        @endif --}}

    </div>
    @include('crs.filament.windows.report-cards', ['overlay' => true])

</x-filament-panels::page>
