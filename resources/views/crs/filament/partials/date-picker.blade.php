<div class="flex flex-wrap items-center gap-x-1.5 gap-y-3 max-w-full sm:gap-x-3">

    @foreach (['fromDate' => 'From', 'toDate' => 'To'] as $field => $label)
        <div class="flex shrink-0 items-center gap-x-1">
            <span class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 shrink-0">{{ $label }}</span>

            <div dir="ltr" wire:ignore x-data="{
                value: $wire.entangle('{{ $field }}').live,
                fp: null,
                init() {
                    const input = this.$refs.input;
            
                    input.parentElement.querySelectorAll('input').forEach((el) => {
                        if (el !== input) el.remove();
                    });
                    input._flatpickr?.destroy();
            
                    this.fp = flatpickr(input, {
                        disableMobile: true,
                        locale: 'default',
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'd/m/Y',
                        altInputClass: '!w-[10ch] !border-0 !bg-transparent !p-0 !shadow-none text-xs sm:text-sm font-medium text-gray-700 focus:outline-none focus:ring-0 dark:text-gray-200 cursor-pointer',
                        defaultDate: this.value,
                        onChange: (dates, str) => { this.value = str || null },
                    });
                    this.$watch('value', v => this.fp?.setDate(v, false));
                },
                destroy() {
                    this.fp?.destroy();
                    this.fp = null;
                },
            }"
                class="relative flex items-center rounded-lg border border-gray-200 bg-white px-1.5 py-1.5 shadow-sm ring-1 ring-black/5 transition focus-within:border-amber-500 focus-within:ring-2 focus-within:ring-amber-500/20 dark:border-gray-800 dark:bg-gray-900 dark:ring-white/10 sm:px-2.5">

                <svg class="h-3.5 w-3.5 sm:h-4 sm:w-4 text-gray-400 me-1 sm:me-1.5 pointer-events-none shrink-0"
                    xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                </svg>

                <input type="text" x-ref="input" placeholder="dd/mm/yyyy" readonly />
            </div>

            {{-- Clear button stays attached to the "To" field --}}
            @if ($field === 'toDate' && ($this->fromDate || $this->toDate))
                <div class="shrink-0">
                    <x-filament::icon-button icon="heroicon-m-x-circle" color="gray" size="sm"
                        tooltip="Clear Dates" wire:click="$set('fromDate', null); $set('toDate', null)" />
                </div>
            @endif
        </div>
    @endforeach

</div>
