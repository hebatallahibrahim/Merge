<div class="program-import-review-modal">
    @if ($counts === null)
        <p class="text-sm text-gray-600 dark:text-gray-300">This review has expired. Go back and upload the workbook again.</p>
    @else
        <nav aria-label="Import review filters" class="program-review-tabs">
            @foreach (['new' => 'New projects', 'updates' => 'Updates', 'errors' => 'Rows to fix'] as $key => $label)
                <button
                    type="button"
                    aria-pressed="{{ $group === $key ? 'true' : 'false' }}"
                    wire:click="selectGroup('{{ $key }}')"
                    wire:loading.attr="disabled"
                >
                    <span>{{ $label }}</span>
                    <span class="program-review-tab-count">{{ number_format($counts[$key]) }}</span>
                </button>
            @endforeach
        </nav>

        <div class="program-review-body" wire:key="program-review-{{ $group }}-{{ $page }}">
            @include('crs.filament.components.program-bulk-edit-review', ['showImportNavigation' => true])
        </div>

        @if ($pages > 1)
            @php
                $pageSize = \App\Crs\Imports\ProgramImportReviewStore::PAGE_SIZE;
                $first = ($page - 1) * $pageSize + 1;
                $last = min($page * $pageSize, $counts[$group]);
                $pageNumbers = array_unique([1, ...range(max(1, $page - 1), min($pages, $page + 1)), $pages]);
                $previousNumber = 0;
            @endphp
            <nav aria-label="Import review pagination" class="program-review-pagination">
                <div class="program-review-page-range">
                    <span>{{ number_format($first) }}–{{ number_format($last) }} of {{ number_format($counts[$group]) }}</span>
                    <span class="program-review-page-position">Page {{ $page }} of {{ $pages }}</span>
                </div>
                <div class="program-review-page-buttons">
                    <x-filament::icon-button icon="heroicon-m-chevron-left" label="Previous page" color="gray" size="xs"
                        wire:click="movePage({{ $page - 1 }})" wire:loading.attr="disabled" :disabled="$page <= 1" />
                    @foreach ($pageNumbers as $number)
                        @if ($number - $previousNumber > 1)
                            <span class="program-review-page-gap" aria-hidden="true">…</span>
                        @endif
                        <x-filament::button type="button" size="xs" :color="$number === $page ? 'primary' : 'gray'"
                            :aria-label="'Page ' . $number" :aria-current="$number === $page ? 'page' : null"
                            wire:click="movePage({{ $number }})" wire:loading.attr="disabled">
                            {{ $number }}
                        </x-filament::button>
                        @php($previousNumber = $number)
                    @endforeach
                    <x-filament::icon-button icon="heroicon-m-chevron-right" label="Next page" color="gray" size="xs"
                        wire:click="movePage({{ $page + 1 }})" wire:loading.attr="disabled" :disabled="$page >= $pages" />
                </div>
            </nav>
        @endif
    @endif

@once
    <style>
        .program-import-review-modal,
        .program-review-body {
            display: flex;
            flex: 1 1 0;
            flex-direction: column;
            min-block-size: 0;
        }

        .program-review-tabs, .program-review-pagination {
            flex: none;
        }

        .program-import-apply {
            min-height: 2.5rem;
            padding-inline: 1rem;
            font-weight: 650;
        }

        .program-review-body > .program-import-review {
            display: flex;
            flex: 1 1 0;
            flex-direction: column;
            min-block-size: 0;
        }

        .program-import-review-modal .program-review-list {
            flex: 1;
            min-block-size: 0;
            max-height: none;
        }

        .program-import-review-modal .program-review-errors {
            min-block-size: 0;
            overflow: auto;
        }

        .program-review-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: .25rem .625rem;
            margin-block-end: .875rem;
            border-block-end: 1px solid #e4e4e7;
        }

        .program-review-tabs button {
            display: inline-flex;
            align-items: center;
            gap: .375rem;
            padding: .5rem .625rem;
            border-block-end: 2px solid transparent;
            color: #52525b;
            font-size: .875rem;
            font-weight: 550;
        }

        .program-review-tabs button[aria-pressed="true"] {
            color: #78350f;
            border-color: #d97706;
            font-weight: 700;
        }

        .program-review-tabs button:focus-visible {
            outline: 2px solid #d97706;
            outline-offset: -2px;
        }

        .program-review-tab-count {
            padding: .0625rem .375rem;
            border-radius: 1rem;
            background: #f4f4f5;
            font-size: .6875rem;
            font-variant-numeric: tabular-nums;
        }

        .program-review-tabs button[aria-pressed="true"] .program-review-tab-count {
            background: #fef3c7;
        }

        .dark .program-review-tabs {
            border-block-end-color: #3f3f46;
        }

        .dark .program-review-tabs button {
            color: #d4d4d8;
        }

        .dark .program-review-tabs button[aria-pressed="true"] {
            color: #fde68a;
        }

        .dark .program-review-tab-count {
            background: #3f3f46;
        }

        .dark .program-review-tabs button[aria-pressed="true"] .program-review-tab-count {
            background: #422006;
        }

        .program-review-pagination {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .25rem .75rem;
            margin-block-start: .375rem;
            padding-block-start: .375rem;
            border-block-start: 1px solid #e4e4e7;
        }

        @media (max-width: 639px) {
            .program-review-tabs {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: .125rem;
            }

            .program-review-tabs button {
                flex-direction: column;
                justify-content: center;
                text-align: center;
                gap: .125rem;
                padding-inline: .125rem;
                font-size: .75rem;
            }

            .program-review-pagination {
                justify-content: center;
            }

            .program-review-page-range, .program-review-page-buttons {
                justify-content: center;
            }
        }

        .dark .program-review-pagination {
            border-block-start-color: #3f3f46;
        }

        .program-review-page-range {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: .25rem .625rem;
            font-size: .8125rem;
            font-variant-numeric: tabular-nums;
        }

        .program-review-page-position, .program-review-page-gap {
            opacity: .72;
        }

        .program-review-page-buttons {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .25rem;
        }

        .program-review-page-buttons .fi-icon-btn {
            margin: 0;
        }
    </style>
@endonce
</div>
