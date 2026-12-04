@use('Illuminate\Support\Str')

<div class="program-import-review">
    @if (!$review)
        <p class="program-review-empty">Upload a workbook to review changes.</p>
    @endif

    @if ($review && $review['errors'])
        <section class="program-review-errors" role="alert">
            <h3>{{ count($review['errors']) }} {{ Str::plural('issue', count($review['errors'])) }} to fix</h3>
            <p>Correct the workbook and upload it again. No changes have been saved.</p>
            <ul>
                @foreach ($review['errors'] as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($review && !$review['programs'] && !$review['errors'])
        <p class="program-review-empty">No project changes found.</p>
    @elseif ($review && $review['programs'])
        @php($creationCount = count(array_filter($review['programs'], fn ($program) => $program['create'])))
        <div class="program-review-heading">
            <h3>Review proposed changes</h3>
            @unless ($showImportNavigation ?? false)
                <p>{{ $creationCount }} new · {{ count($review['programs']) - $creationCount }} to update</p>
            @endunless
        </div>
        <div class="program-review-list" tabindex="0" role="region" aria-label="Proposed project changes">
            @foreach ($review['programs'] as $program)
                <div class="program-review-card" x-data="{ expanded: false }" x-id="['program-review-fields']">
                    <button type="button" class="program-review-card-header" aria-expanded="false"
                        x-bind:aria-expanded="expanded" x-bind:aria-controls="$id('program-review-fields')"
                        x-on:click="expanded = !expanded">
                        <span class="program-review-program">
                            <span class="program-review-title">{{ $program['title'] }}</span>
                            <span class="program-review-serial">{{ $program['serial'] }}</span>
                        </span>
                        <span class="program-review-field-count">
                            {{ count($program['rows']) }} {{ Str::plural('field', count($program['rows'])) }}
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="program-review-chevron" aria-hidden="true" />
                    </button>
                    <div class="program-review-card-fields" x-cloak x-show="expanded" x-collapse.duration.200ms
                        x-bind:id="$id('program-review-fields')" x-bind:inert="!expanded">
                        <table class="program-review-table" aria-label="Changes for project {{ $program['serial'] }}">
                            <thead>
                                <tr>
                                    <th scope="col">Field</th>
                                    @unless ($program['create'])
                                        <th scope="col">Current</th>
                                    @endunless
                                    <th scope="col">New</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($program['rows'] as $row)
                                    <tr>
                                        <th scope="row">
                                            {{ $row['field'] }}
                                            @if (isset($row['context']))
                                                <small>{{ $row['context'] }}</small>
                                            @endif
                                        </th>
                                        @unless ($program['create'])
                                            <td><span class="program-review-mobile-label" aria-hidden="true">Current</span>{{ $row['current'] }}</td>
                                        @endunless
                                        <td class="program-review-new"><span class="program-review-mobile-label" aria-hidden="true">New</span>{{ $row['new'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@once
    <style>
        .program-import-review {
            --review-border: #e4e4e7;
            --review-muted: #52525b;
            --review-surface: #fafafa;
            --review-new: #78350f;
            --review-new-bg: #fffbeb;
            --review-error: #991b1b;
            --review-error-bg: #fef2f2;
            min-width: 0;
        }

        .dark .program-import-review {
            --review-border: #3f3f46;
            --review-muted: #d4d4d8;
            --review-surface: #27272a;
            --review-new: #fde68a;
            --review-new-bg: #422006;
            --review-error: #fecaca;
            --review-error-bg: #450a0a;
        }

        .program-review-heading h3, .program-review-errors h3 {
            font-size: 1rem;
            font-weight: 650;
        }

        .program-review-heading p, .program-review-empty, .program-review-errors p {
            margin-block-start: .25rem;
            color: var(--review-muted);
            font-size: .875rem;
        }

        .program-review-list {
            display: grid;
            grid-auto-rows: max-content;
            align-content: start;
            gap: .375rem;
            max-height: min(29rem, 50dvh);
            margin-block-start: .875rem;
            overflow: auto;
            padding: .125rem;
        }

        .program-review-card {
            overflow: hidden;
            border: 1px solid var(--review-border);
            border-radius: .625rem;
        }

        .program-review-card-header {
            display: grid;
            width: 100%;
            grid-template-columns: minmax(0, 1fr) auto auto;
            align-items: center;
            gap: .625rem;
            padding: .625rem .875rem;
            background: var(--review-surface);
            cursor: pointer;
            text-align: start;
        }

        .program-review-card-header:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: -3px;
        }

        .program-review-program {
            display: grid;
            gap: .125rem;
            min-width: 0;
        }

        .program-review-title {
            font-size: .875rem;
            font-weight: 650;
            overflow-wrap: anywhere;
        }

        .program-review-serial, .program-review-field-count {
            color: var(--review-muted);
            font-size: .75rem;
            font-weight: 650;
            font-variant-numeric: tabular-nums;
        }

        .program-review-chevron {
            width: 1rem;
            height: 1rem;
            color: var(--review-muted);
            transition: transform 200ms ease-out;
        }

        .program-review-card-header[aria-expanded="true"] .program-review-chevron {
            transform: rotate(180deg);
        }

        @media (prefers-reduced-motion: reduce) {
            .program-review-card-fields {
                transition-duration: 0ms !important;
            }

            .program-review-chevron {
                transition: none;
            }
        }

        .program-review-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: .8125rem;
            line-height: 1.4;
        }

        .program-review-table th, .program-review-table td {
            padding: .5rem .875rem;
            border-block-start: 1px solid var(--review-border);
            text-align: start;
            vertical-align: top;
            overflow-wrap: anywhere;
        }

        .program-review-table th {
            font-weight: 600;
        }

        .program-review-table thead th, .program-review-table small {
            color: var(--review-muted);
            font-size: .75rem;
        }

        .program-review-table small {
            display: block;
            margin-block-start: .125rem;
            font-weight: 400;
        }

        .program-review-table td {
            white-space: pre-wrap;
        }

        .program-review-new {
            background: var(--review-new-bg);
            color: var(--review-new);
            font-weight: 600;
        }

        .program-review-mobile-label {
            display: none;
        }

        .program-review-errors {
            padding: .875rem 1rem;
            border-radius: .625rem;
            background: var(--review-error-bg);
            color: var(--review-error);
        }

        .program-review-errors ul {
            max-height: 22rem;
            margin-block-start: .625rem;
            padding-inline-start: 1.125rem;
            overflow: auto;
            list-style: disc;
            font-size: .875rem;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        @media (max-width: 639px) {
            .program-review-card-header {
                min-block-size: 3rem;
                padding: .5rem .625rem;
                gap: .375rem;
            }

            .program-review-table, .program-review-table tbody {
                display: block;
            }

            .program-review-table thead {
                position: absolute;
                width: 1px;
                height: 1px;
                overflow: hidden;
                clip-path: inset(50%);
            }

            .program-review-table tr {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .program-review-table th[scope="row"] {
                grid-column: 1 / -1;
            }

            .program-review-table td:only-of-type {
                grid-column: 1 / -1;
            }

            .program-review-mobile-label {
                display: block;
                margin-block-end: .125rem;
                font-size: .6875rem;
                font-weight: 600;
            }
        }
    </style>
@endonce
