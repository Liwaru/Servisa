@php
    $max = max(1, ...array_merge(...array_column($chart['series'], 'values')));
    $count = count($chart['labels']);
    $ticks = array_unique([0, (int) floor(($count - 1) / 3), (int) floor(($count - 1) * 2 / 3), $count - 1]);
    $chartTitle = implode(' & ', array_column($chart['series'], 'name'));
@endphp
<section class="panel chart-panel" data-owner-chart><div class="panel-heading"><div><p class="eyebrow">TREN PERIODE</p><h2>{{ $chartTitle }}</h2></div><span>{{ $chart['money'] ? 'Rupiah' : 'Jumlah' }}</span></div>
<script type="application/json" data-chart-json>{!! \Illuminate\Support\Js::encode($chart) !!}</script>
<div class="chart-canvas" data-chart-canvas hidden><canvas role="img" aria-label="Grafik {{ $chartTitle }}. Lihat tabel data grafik untuk rincian lengkap."></canvas></div>
<div class="chart-legend">@foreach($chart['series'] as $series)<span><i class="series-{{ $loop->index }}"></i>{{ $series['name'] }}</span>@endforeach</div>
<svg class="owner-chart" viewBox="0 0 800 260" role="img" aria-label="Grafik {{ $chartTitle }}. Rincian tersedia pada tabel data grafik.">
@foreach([0, .5, 1] as $ratio)<line x1="75" x2="780" y1="{{ 215 - $ratio * 180 }}" y2="{{ 215 - $ratio * 180 }}" class="gridline"/><text x="65" y="{{ 219 - $ratio * 180 }}" text-anchor="end">{{ number_format($max * $ratio, $chart['money'] ? 0 : 1, ',', '.') }}</text>@endforeach
@foreach($chart['series'] as $series)
@php $points = []; foreach ($series['values'] as $index => $value) $points[] = (75 + ($count === 1 ? 350 : $index * 705 / ($count - 1))).','.round(215 - $value / $max * 180, 2); @endphp
<polyline class="line series-{{ $loop->index }}" points="{{ implode(' ', $points) }}"/>
@if($count === 1)<circle class="series-{{ $loop->index }}" cx="425" cy="{{ 215 - $series['values'][0] / $max * 180 }}" r="4"/>@endif
@endforeach
@foreach($ticks as $tick)<text x="{{ 75 + ($count === 1 ? 350 : $tick * 705 / ($count - 1)) }}" y="245" text-anchor="{{ $tick === 0 ? 'start' : ($tick === $count - 1 ? 'end' : 'middle') }}">{{ $chart['labels'][$tick] }}</text>@endforeach
</svg><details class="chart-data"><summary>Lihat data grafik</summary><div class="table-scroll"><table><thead><tr><th>Periode</th>@foreach($chart['series'] as $series)<th>{{ $series['name'] }}</th>@endforeach</tr></thead><tbody>@foreach($chart['labels'] as $index => $label)<tr><td>{{ $label }}</td>@foreach($chart['series'] as $series)<td>{{ $chart['money'] ? \App\Support\OrderDisplay::money($series['values'][$index]) : $series['values'][$index] }}</td>@endforeach</tr>@endforeach</tbody></table></div></details></section>
