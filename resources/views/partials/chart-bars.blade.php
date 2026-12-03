<svg class="chart" viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img" aria-label="{{ $label }}">
    @foreach ($chart['ticks'] as $t)
        <line class="grid-line" x1="52" x2="{{ $chart['width'] - 12 }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}"/>
        <text x="46" y="{{ $t['y'] + 4 }}" text-anchor="end">{{ $t['label'] }}</text>
    @endforeach
    @foreach ($chart['bars'] as $b)
        <rect x="{{ $b['x'] }}" y="{{ $b['y'] }}" width="{{ $b['w'] }}" height="{{ max($b['h'], $b['value'] > 0 ? 1 : 0) }}" rx="2" fill="#3368A0"><title>{{ $b['label'] }}: ${{ number_format($b['value'], 4) }}</title></rect>
    @endforeach
    @foreach ($chart['xlabels'] as $l)
        <text x="{{ $l['x'] }}" y="{{ $chart['height'] - 8 }}" text-anchor="middle">{{ $l['label'] }}</text>
    @endforeach
</svg>
