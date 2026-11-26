<x-dynamic-component :component="$getFieldWrapperView()" :field="$field" :show-label="false">
    <div x-data="{ state: $wire.entangle('{{ $getStatePath() }}') @if ($isLive()) .live @endif }" @class([
        'flex items-center justify-between w-full',
        'pb-3 mb-1 border-b border-gray-200 dark:border-gray-700' => $isTitle(),
    ]) x-init="if ({{ $isTitle() ? 'true' : 'false' }}) { state = true }">

        <span @class([
            'font-medium leading-6 text-gray-950 dark:text-white',
            'text-sm' => !$isTitle(),
            'text-md font-bold' => $isTitle(),
        ])>
            {{ $getLabel() }}
        </span>

        {{-- Custom toggle switch with disabled state handling --}}
        <button type="button" role="switch" x-bind:aria-checked="state"
            @if ($field->isDisabled()) disabled @endif
            x-on:click="@if (!$field->isDisabled()) state = !state @endif"
            :class="state ? 'bg-[#9E7B12] border-[#9E7B12]' : 'bg-[#FFFBEB] border-[#FDE68A]'"
            @class([
                'relative inline-flex h-6 w-11 shrink-0 rounded-full border transition-colors duration-200 ease-in-out focus:outline-none items-center px-0.5',
                'opacity-60 cursor-not-allowed' => $field->isDisabled(),
                'cursor-pointer' => !$field->isDisabled(),
            ])>
            <span
                class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out"
                :class="state ? 'translate-x-5' : 'translate-x-0'"></span>
        </button>
    </div>
</x-dynamic-component>
