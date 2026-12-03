@props(['labels', 'series', 'type' => 'line', 'unit' => '', 'height' => 200, 'width' => 720])
@php
    $w = (int) $width; $h = (int) $height; $pl = 46; $pr = 10; $pt = 10; $pb = 26;
    $values = collect($series)->flatMap(fn ($s) => $s['values'])->filter(fn ($v) => $v !== null);
    $max = max((float) ($values->max() ?? 0), 1.0);
    $mag = 10 ** floor(log10($max));
    $nice = $max;
    foreach ([1, 2, 2.5, 5, 10] as $step) { if ($step * $mag >= $max) { $nice = $step * $mag; break; } }
    $n = count($labels);
    $inner = $w - $pl - $pr;
    $slot = $n > 0 ? $inner / $n : $inner;
    $x = fn ($i) => $type === 'bar' ? $pl + $slot * ($i + 0.5) : $pl + ($n > 1 ? $i * $inner / ($n - 1) : $inner / 2);
    $y = fn ($v) => $pt + ($h - $pt - $pb) * (1 - $v / $nice);
    $fmt = fn ($v) => $v >= 1000 && $unit !== '%' ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : rtrim(rtrim(number_format($v, 1), '0'), '.');
    $every = max(1, (int) ceil($n / 6));
@endphp
@if ($values->isEmpty())
    <div class="empty">No data in this period.</div>
@else
    <div class="legend">
        @foreach ($series as $s)<span><i style="background: {{ $s['color'] }}"></i>{{ $s['name'] }}</span>@endforeach
    </div>
    <svg class="chart" viewBox="0 0 {{ $w }} {{ $h }}" width="100%" role="img" aria-label="{{ collect($series)->pluck('name')->join(', ') }} over time">
        @foreach ([0, 0.25, 0.5, 0.75, 1] as $g)
            <line x1="{{ $pl }}" x2="{{ $w - $pr }}" y1="{{ $y($nice * $g) }}" y2="{{ $y($nice * $g) }}" stroke="var(--line)" stroke-width="1" />
            <text x="{{ $pl - 8 }}" y="{{ $y($nice * $g) + 4 }}" text-anchor="end">{{ $fmt($nice * $g) }}{{ $unit === '%' ? '%' : '' }}</text>
        @endforeach
        @foreach ($labels as $i => $label)
            @if ($i % $every === 0)
                <text x="{{ $x($i) }}" y="{{ $h - 8 }}" text-anchor="middle">{{ $label }}</text>
            @endif
        @endforeach
        @foreach ($series as $si => $s)
            @if ($type === 'bar')
                @php $bw = $slot * 0.7 / max(count($series), 1); @endphp
                @foreach ($s['values'] as $i => $v)
                    @if ($v !== null && $v > 0)
                        <rect x="{{ $x($i) - $slot * 0.35 + $si * $bw }}" y="{{ $y($v) }}" width="{{ max($bw, 1) }}" height="{{ $y(0) - $y($v) }}" rx="2" fill="{{ $s['color'] }}"><title>{{ $labels[$i] }}: {{ $fmt($v) }}{{ $unit }}</title></rect>
                    @endif
                @endforeach
            @else
                @php
                    $segments = []; $cur = [];
                    foreach ($s['values'] as $i => $v) {
                        if ($v === null) { if ($cur) { $segments[] = $cur; $cur = []; } continue; }
                        $cur[] = [$x($i), $y($v), $i, $v];
                    }
                    if ($cur) { $segments[] = $cur; }
                @endphp
                @foreach ($segments as $seg)
                    @if (count($seg) > 1)
                        <polyline fill="none" stroke="{{ $s['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="{{ collect($seg)->map(fn ($p) => round($p[0], 1).','.round($p[1], 1))->join(' ') }}" />
                    @endif
                    @foreach ($seg as $p)
                        @if (count($seg) === 1 || $n <= 30)
                            <circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="2.5" fill="{{ $s['color'] }}"><title>{{ $labels[$p[2]] }}: {{ $fmt($p[3]) }}{{ $unit }}</title></circle>
                        @endif
                    @endforeach
                @endforeach
            @endif
        @endforeach
    </svg>
@endif
