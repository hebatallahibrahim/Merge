@if ($marker !== null)
    <td>{{ $marker['name'] }} <span class="muted">({{ $marker['code'] }})</span></td>
    <td class="right">{{ number_format($marker['programs']) }}</td>
    <td class="right">{{ number_format($marker['beneficiaries']) }}</td>
@else
    <td colspan="3"></td>
@endif
