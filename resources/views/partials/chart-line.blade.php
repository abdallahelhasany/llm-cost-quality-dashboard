<svg class="chart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img" aria-label="{{ $label }}">
    @foreach ($chart['ticks'] as $t)
        <line class="grid-line" x1="52" x2="{{ $chart['width'] - 12 }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}"/>
        <text x="46" y="{{ $t['y'] + 4 }}" text-anchor="end">{{ $t['label'] }}</text>
    @endforeach
    @foreach ($chart['segments'] as $s)
        @if (str_contains($s, ' '))
            <polyline points="{{ $s }}" fill="none" stroke="#66A3BF" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
        @endif
    @endforeach
    @foreach ($chart['dots'] as $d)
        <circle cx="{{ $d['x'] }}" cy="{{ $d['y'] }}" r="3.5" fill="#3368A0"><title>{{ $d['label'] }}: {{ number_format($d['value'], 1) }}%</title></circle>
    @endforeach
    @foreach ($chart['xlabels'] as $l)
        <text x="{{ $l['x'] }}" y="{{ $chart['height'] - 8 }}" text-anchor="middle">{{ $l['label'] }}</text>
    @endforeach
</svg>
