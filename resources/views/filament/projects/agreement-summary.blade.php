{{-- The terms at a glance, above the accept form. The full text is the printed agreement. --}}
<dl style="display:grid;grid-template-columns:max-content 1fr;gap:.375rem 1rem;font-size:.875rem;margin:0">
    <dt style="font-weight:600">Price</dt>
    <dd style="margin:0">{{ $contract->currency }} {{ number_format((float) $contract->contracted_price, 2) }}</dd>

    <dt style="font-weight:600">Term</dt>
    <dd style="margin:0">
        {{ $contract->starts_on?->format('d M Y') ?? '—' }} to {{ $contract->ends_on?->format('d M Y') ?? '—' }}
        @if ($contract->durationDays() !== null)
            ({{ $contract->durationDays() }} days)
        @endif
    </dd>

    @php($annual = $contract->annualAgreement())
    <dt style="font-weight:600">Annual agreement</dt>
    <dd style="margin:0">{{ $annual?->displayName() ?? 'None on record' }}</dd>

    <dt style="font-weight:600">Specifications</dt>
    <dd style="margin:0;white-space:pre-line">{{ $contract->specifications ?: '—' }}</dd>
</dl>

<p style="margin:.75rem 0 0;font-size:.875rem">
    <a href="{{ route('agreements.print', $contract) }}" target="_blank" style="color:var(--primary-700);text-decoration:underline">
        Read the full agreement
    </a>
</p>
