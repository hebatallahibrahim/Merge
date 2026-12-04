@if ($chart['empty'])
    <p class="muted">No data for this selection.</p>
@elseif ($chart['isPhaseChart'])
    <table class="grid"><tbody><tr>
        <td style="width: 38%; text-align: center; padding: 4pt 3pt">
            @include('crs.pdf.dashboard.donut', ['slices' => $chart['slices'], 'size' => 56])
            <p><strong>{{ $chart['total'] }}</strong></p>
            <p class="small muted">{{ $chart['totalWord'] }}</p>
        </td>
        <td>
            <table class="legend"><tbody>
                @foreach ($chart['slices'] as $slice)
                    <tr>
                        <td><span class="swatch" style="background-color: {{ $slice['color'] }}"></span>{{ $slice['label'] }}</td>
                        <td class="right">{{ $slice['count'] }}</td>
                    </tr>
                @endforeach
            </tbody></table>
        </td>
    </tr></tbody></table>
@else
    @php($plot = view('crs.pdf.dashboard.growth-plot', ['chart' => $chart])->render())
    <img class="plot" src="data:image/svg+xml;base64,{{ base64_encode($plot) }}" alt="">
    <table class="grid small" style="margin-left: 14%; width: 86%"><tbody><tr>
        @foreach ($chart['bars'] as $bar)
            <td style="text-align: center">
                <strong>{{ $bar['year'] }}</strong><br>{{ $bar['value'] }}
                @foreach ($bar['notes'] as $note)
                    <br><span class="muted">{{ $note }}</span>
                @endforeach
            </td>
        @endforeach
    </tr></tbody></table>
@endif
