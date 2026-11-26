<x-filament-panels::page>
    <style>
        /* ---------- Theme tokens (follow Filament light / dark mode) ---------- */
        .bm {
            --bm-surface: #ffffff;
            --bm-border: #e5e7eb;
            --bm-row-hover: #f9fafb;
            --bm-text: #111827;
            --bm-muted: #6b7280;
            --bm-file-bg: #eef2ff;
            --bm-file-fg: #4f46e5;

            --bm-blue-bg: #eff6ff;
            --bm-blue-fg: #2563eb;
            --bm-green-bg: #f0fdf4;
            --bm-green-fg: #16a34a;
            --bm-red-bg: #fef2f2;
            --bm-red-fg: #dc2626;
        }

        .dark .bm {
            --bm-surface: #18181b;
            --bm-border: rgba(255, 255, 255, .1);
            --bm-row-hover: rgba(255, 255, 255, .04);
            --bm-text: #f4f4f5;
            --bm-muted: #a1a1aa;
            --bm-file-bg: rgba(99, 102, 241, .15);
            --bm-file-fg: #a5b4fc;

            --bm-blue-bg: rgba(37, 99, 235, .15);
            --bm-blue-fg: #93c5fd;
            --bm-green-bg: rgba(22, 163, 74, .15);
            --bm-green-fg: #86efac;
            --bm-red-bg: rgba(220, 38, 38, .15);
            --bm-red-fg: #fca5a5;
        }

        /* ---------- Container ---------- */
        .bm {
            background: var(--bm-surface);
            border: 1px solid var(--bm-border);
            border-radius: 14px;
            overflow: hidden;
            color: var(--bm-text);
        }

        .bm-summary {
            padding: 14px 20px;
            font-size: 13px;
            color: var(--bm-muted);
            border-bottom: 1px solid var(--bm-border);
        }

        .bm-summary strong {
            color: var(--bm-text);
            font-weight: 600;
        }

        /* ---------- List: grid on desktop, stacked cards on mobile ---------- */
        /* The header and every row are separate grids, so the last column must be a
           FIXED width (not `auto`) or the columns drift out of line with the headers. */
        .bm {
            --bm-actions-w: 372px;
        }

        .bm-head,
        .bm-row {
            display: grid;
            grid-template-columns: minmax(0, 2.4fr) minmax(0, 1.2fr) minmax(0, .8fr) var(--bm-actions-w);
            align-items: center;
            column-gap: 16px;
            padding: 12px 20px;
        }

        .bm-head {
            font-size: 12px;
            font-weight: 600;
            color: var(--bm-muted);
            border-bottom: 1px solid var(--bm-border);
        }

        /* Header cells and value cells share the same left edge
           (role="columnheader" otherwise inherits a centered alignment). */
        .bm-head>div,
        .bm-row>div {
            text-align: left;
            justify-self: start;
        }

        .bm-row {
            border-bottom: 1px solid var(--bm-border);
            transition: background .15s;
        }

        .bm-row:last-child {
            border-bottom: 0;
        }

        .bm-row:hover {
            background: var(--bm-row-hover);
        }

        .bm-file {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .bm-file-icon {
            flex: none;
            display: grid;
            place-items: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--bm-file-bg);
            color: var(--bm-file-fg);
        }

        .bm-file-icon svg {
            width: 18px;
            height: 18px;
        }

        .bm-file-name {
            min-width: 0;
            font-size: 13px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .bm-latest {
            display: inline-block;
            margin-inline-start: 8px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 700;
            vertical-align: middle;
            background: var(--bm-blue-bg);
            color: var(--bm-blue-fg);
        }

        .bm-cell {
            font-size: 13px;
            color: var(--bm-muted);
        }

        .bm-cell-label {
            display: none;
        }

        /* ---------- Buttons ---------- */
        .bm-actions {
            display: flex;
            gap: 8px;
        }

        .bm-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 36px;
            padding: 6px 12px;
            border: 0;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1;
            white-space: nowrap;
            cursor: pointer;
            transition: background .15s, color .15s, transform .1s;
        }

        .bm-btn svg {
            width: 16px;
            height: 16px;
            flex: none;
        }

        .bm-btn:active {
            transform: scale(.97);
        }

        .bm-btn:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: 2px;
        }

        .bm-btn-download {
            background: var(--bm-blue-bg);
            color: var(--bm-blue-fg);
        }

        .bm-btn-restore {
            background: var(--bm-green-bg);
            color: var(--bm-green-fg);
        }

        .bm-btn-delete {
            background: var(--bm-red-bg);
            color: var(--bm-red-fg);
        }

        .bm-btn-download:hover {
            background: #2563eb;
            color: #fff;
        }

        .bm-btn-restore:hover {
            background: #16a34a;
            color: #fff;
        }

        .bm-btn-delete:hover {
            background: #dc2626;
            color: #fff;
        }

        /* Only a button that is really disabled (request in progress) looks faded */
        .bm-btn:disabled {
            opacity: .6;
            cursor: wait;
        }

        /* ---------- Pagination footer ---------- */
        .bm-pager {
            padding: 12px 20px;
            border-top: 1px solid var(--bm-border);
        }

        /* ---------- Empty state ---------- */
        .bm-empty {
            text-align: center;
            padding: 56px 24px;
            color: var(--bm-muted);
        }

        .bm-empty svg {
            width: 48px;
            height: 48px;
            margin: 0 auto 12px;
            opacity: .5;
        }

        .bm-empty p {
            margin: 0;
            font-size: 14px;
        }

        .bm-empty p+p {
            margin-top: 4px;
            font-size: 13px;
            opacity: .8;
        }

        /* ---------- Tablet: tighter spacing, icon-only buttons stay readable ---------- */
        @media (max-width: 1024px) {
            .bm {
                --bm-actions-w: 124px;
            }

            .bm-head,
            .bm-row {
                grid-template-columns: minmax(0, 2fr) minmax(0, 1.2fr) minmax(0, .8fr) var(--bm-actions-w);
                column-gap: 12px;
                padding-inline: 16px;
            }

            .bm-btn span {
                display: none;
            }

            .bm-btn {
                width: 36px;
                padding: 0;
            }
        }

        /* ---------- Mobile: each backup becomes a card ---------- */
        @media (max-width: 640px) {
            .bm-head {
                display: none;
            }

            .bm-row {
                grid-template-columns: 1fr 1fr;
                row-gap: 12px;
                padding: 16px;
            }

            .bm-file {
                grid-column: 1 / -1;
            }

            .bm-cell-label {
                display: block;
                margin-bottom: 2px;
                font-size: 11px;
                color: var(--bm-muted);
                opacity: .8;
            }

            .bm-cell {
                color: var(--bm-text);
            }

            .bm-actions {
                grid-column: 1 / -1;
                padding-top: 4px;
            }

            .bm-actions .bm-btn {
                flex: 1 1 0;
                width: auto;
                min-height: 44px;
                /* comfortable touch target */
            }

            .bm-btn span {
                display: inline;
            }

            .bm-summary {
                padding: 12px 16px;
            }

            .bm-pager {
                padding: 12px 16px;
            }
        }

        /* Phones: let every cell fill its grid area (the desktop rule above shrinks
           cells to their content, which made the action buttons narrow) */
        @media (max-width: 640px) {

            .bm-row>div {
                justify-self: stretch;
            }

            .bm-row {
                grid-template-columns: 1.4fr 1fr;
            }

            .bm-actions {
                width: 100%;
                gap: 8px;
            }

            .bm-actions .bm-btn {
                min-width: 0;
            }
        }

        /* Narrow phones: three buttons in one row, icon above label so they always fit */
        @media (max-width: 420px) {
            .bm-actions .bm-btn {
                flex-direction: column;
                gap: 4px;
                min-height: 56px;
                padding: 8px 4px;
                font-size: 11px;
            }

            .bm-actions .bm-btn svg {
                width: 20px;
                height: 20px;
            }
        }

        /* ---------- Spinner (Filament loading indicators) ---------- */
        @keyframes bm-spin {
            to {
                transform: rotate(360deg);
            }
        }

        .animate-spin,
        svg.fi-btn-icon.animate-spin,
        svg.fi-loading-indicator {
            animation: bm-spin 1s linear infinite !important;
        }

        @media (prefers-reduced-motion: reduce) {

            .bm-row,
            .bm-btn {
                transition: none;
            }

            .bm-btn:active {
                transform: none;
            }
        }
    </style>

    @php
        $paginator = $this->getPaginatedBackups();
        $backups = $paginator->items();
    @endphp

    <div class="bm">
        @if ($paginator->total() === 0)
            <div class="bm-empty">
                <x-filament::icon icon="heroicon-o-archive-box" />
                <p>No backups yet</p>
                <p>Use “Create Backup Now” to make your first one.</p>
            </div>
        @else
            <div
                class="bm-summary flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm">
                <!-- Left side: Total Count -->
                <div class="flex items-center gap-2 text-gray-700 dark:text-gray-200">
                    <strong class="text-lg font-semibold">{{ $paginator->total() }}</strong>
                    <span
                        class="text-sm font-medium">{{ \Illuminate\Support\Str::plural('Backups', $paginator->total()) }}
                        stored</span>
                </div>

                <!-- Right side: Auto-backup schedule info -->
                <div
                    class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 bg-gray-50 dark:bg-gray-800/50 px-3 py-1.5 rounded-lg border border-gray-100 dark:border-gray-800">
                    <x-filament::icon icon="heroicon-m-arrow-path" class="w-4 h-4 text-primary-500 animate-spin-slow" />
                    <span>Auto-backups active: <strong class="text-gray-700 dark:text-gray-300">Weekly</strong> &
                        <strong class="text-gray-700 dark:text-gray-300">Monthly</strong></span>
                </div>
            </div>


            <div role="table" aria-label="Database backups">
                <div class="bm-head" role="row">
                    <div role="columnheader">Filename</div>
                    <div role="columnheader">Date</div>
                    <div role="columnheader">Size</div>
                    <div role="columnheader">Actions</div>
                </div>

                @foreach ($backups as $index => $backup)
                    <div class="bm-row" role="row" wire:key="backup-{{ $backup['filename'] }}">
                        <div class="bm-file" role="cell">
                            <span class="bm-file-icon" aria-hidden="true">
                                <x-filament::icon icon="heroicon-o-circle-stack" />
                            </span>
                            <div class="bm-file-name">
                                {{ $backup['filename'] }}
                                @if ($paginator->currentPage() === 1 && $index === 0)
                                    <span class="bm-latest">Latest</span>
                                @endif
                            </div>
                        </div>

                        <div class="bm-cell" role="cell">
                            <span class="bm-cell-label">Date</span>
                            {{ $backup['date'] }}
                        </div>

                        <div class="bm-cell" role="cell">
                            <span class="bm-cell-label">Size</span>
                            {{ $backup['size'] }}
                        </div>

                        <div class="bm-actions" role="cell">
                            <button type="button" class="bm-btn bm-btn-download" title="Download"
                                aria-label="Download {{ $backup['filename'] }}"
                                wire:click="downloadBackup('{{ $backup['filename'] }}')" wire:loading.attr="disabled"
                                wire:target="downloadBackup('{{ $backup['filename'] }}')">
                                <x-filament::icon icon="heroicon-m-arrow-down-tray" />
                                <span>Download</span>
                            </button>

                            @if (auth()->user()?->hasRole('super_admin'))
                                <button type="button" class="bm-btn bm-btn-restore" title="Restore"
                                    aria-label="Restore {{ $backup['filename'] }}"
                                    wire:click="mountAction('restore', { filename: '{{ $backup['filename'] }}' })">
                                    <x-filament::icon icon="heroicon-m-arrow-path" />
                                    <span>Restore</span>
                                </button>
                            @endif

                            <button type="button" class="bm-btn bm-btn-delete" title="Delete"
                                aria-label="Delete {{ $backup['filename'] }}"
                                wire:click="mountAction('delete', { filename: '{{ $backup['filename'] }}' })">
                                <x-filament::icon icon="heroicon-m-trash" />
                                <span>Delete</span>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="bm-pager">
                <x-filament::pagination :paginator="$paginator" :page-options="[5, 10, 25, 50]" current-page-option-property="perPage"
                    extreme-links />
            </div>
        @endif
    </div>

    {{-- Renders the Filament Action Confirmation Modals --}}
    <x-filament-actions::modals />
</x-filament-panels::page>
