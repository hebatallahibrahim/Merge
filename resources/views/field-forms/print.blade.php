{{--
    A filled engineering field form, laid out like the client's sheet
    (Revision 03): lettered sections, then the two signatures.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $record->reference() }} · {{ $form['title'] }}</title>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 10pt/1.4 "Segoe UI", Arial, sans-serif; }
        .sheet { max-width: 210mm; margin: 24px auto; padding: 14mm 12mm; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        .toolbar .primary { background: #FFC200; border-color: #E6AF00; font-weight: 600; }
        header { display: flex; justify-content: space-between; border-bottom: 2px solid #FFC200; padding-bottom: 8px; }
        h1 { margin: 0; font-size: 15pt; }
        .ref { text-align: right; font-size: 9pt; color: #4b5563; }
        h2 { margin: 14px 0 4px; font-size: 10.5pt; background: #f3f4f6; padding: 3px 6px; }
        .hint { font-size: 8.5pt; color: #6b7280; margin: 2px 0 4px; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 12px; }
        .field .label { font-size: 8.5pt; color: #6b7280; }
        .field .value { border-bottom: 1px solid #d1d5db; min-height: 18px; white-space: pre-line; }
        .wide { grid-column: 1 / -1; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th, td { border: 1px solid #d1d5db; padding: 3px 5px; text-align: left; font-size: 9pt; vertical-align: top; }
        th { background: #f9fafb; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 18px; }
        .sign { border-top: 1px solid #9ca3af; padding-top: 4px; font-size: 9pt; min-height: 46px; }
        .sign strong { display: block; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="history.length > 1 ? history.back() : window.close()">Back</button>
        <button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <main class="sheet">
        <header>
            <div>
                <div class="hint">{{ $form['group'] }} · Completed by {{ $form['completed_by'] }}</div>
                <h1>{{ $form['code'] }} · {{ $form['title'] }}</h1>
                <div class="hint">{{ $form['note'] }}</div>
            </div>
            <div class="ref">
                <div><strong>{{ $record->reference() }}</strong> · revision {{ $record->revision }}</div>
                <div>Form revision {{ $record->form_revision }}</div>
                <div>{{ $record->statusLabel() }}</div>
            </div>
        </header>

        <h2>A. Project and record</h2>
        <div class="grid">
            <div class="field"><div class="label">Project ID</div><div class="value">{{ $project->project_id }}</div></div>
            <div class="field"><div class="label">{{ $form['asset_label'] }}</div><div class="value">{{ $data['asset_id'] ?? '' }}</div></div>
            <div class="field"><div class="label">Record ID / revision</div><div class="value">{{ $record->reference() }} / {{ $record->revision }}</div></div>
            <div class="field"><div class="label">Country / district</div><div class="value">{{ collect([$project->country?->name, $data['district'] ?? null])->filter()->implode(' / ') }}</div></div>
            <div class="field wide"><div class="label">Site name</div><div class="value">{{ collect([$project->village, $project->region?->name])->filter()->implode(', ') }}</div></div>
        </div>

        @foreach ($form['sections'] as $i => $section)
            <h2>{{ chr(ord('B') + $i) }}. {{ $section['title'] }}</h2>
            @if ($section['hint'])
                <div class="hint">{{ $section['hint'] }}</div>
            @endif

            <div class="grid">
                @foreach ($section['fields'] as $field)
                    @if ($field['type'] === 'table')
                        <div class="wide">
                            <table>
                                <tr>
                                    @foreach ($field['columns'] as $column)
                                        <th>{{ $column['label'] }}</th>
                                    @endforeach
                                </tr>
                                @forelse ($data[$field['key']] ?? [] as $row)
                                    <tr>
                                        @foreach ($field['columns'] as $column)
                                            <td>{{ $row[$column['key']] ?? '' }}</td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ count($field['columns']) }}">&nbsp;</td></tr>
                                @endforelse
                            </table>
                        </div>
                    @else
                        <div class="field {{ $field['type'] === 'area' ? 'wide' : '' }}">
                            <div class="label">{{ $field['label'] }}</div>
                            <div class="value">{{ $data[$field['key']] ?? '' }}</div>
                        </div>
                    @endif
                @endforeach
            </div>
        @endforeach

        <h2>{{ chr(ord('B') + count($form['sections'])) }}. Signatures</h2>
        <div class="signatures">
            <div class="sign"><strong>Recorded by</strong>{{ $record->recorded_by_name ?: $record->recordedBy?->name }}<br>{{ $record->submitted_at?->format('Y-m-d') }}</div>
            @if ($record->status === \App\Domain\Engineering\Models\FieldFormRecord::RETURNED)
                <div class="sign"><strong>Returned by</strong>{{ $record->checkedBy?->name }}<br>{{ $record->check_note }}</div>
                <div class="sign"><strong>Returned on</strong>{{ $record->checked_at?->format('Y-m-d') }}</div>
            @else
                <div class="sign"><strong>{{ $form['signer'] === \App\Domain\Engineering\Support\FieldFormCatalogue::SIGNER_ENGINEER ? 'Approving engineer' : 'Checked by' }}</strong>{{ $record->checkedBy?->name }}</div>
                <div class="sign"><strong>Verified date</strong>{{ $record->checked_at?->format('Y-m-d') }}</div>
            @endif
        </div>
    </main>
</body>
</html>
