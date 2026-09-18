@extends('layouts.owner')
@section('content')
@include('owner.filters')
@include('owner.summary')
<p class="definition">Pendapatan hanya pembayaran lunas yang valid, tanpa arsip simulasi. Servis selesai mencakup pekerjaan selesai dan servis yang sudah ditutup.</p>
<div class="chart-grid">@foreach($charts as $chart)@include('owner.chart')@endforeach</div>
@foreach(['servis' => ['Servis Terbaru', $recentServices], 'pendapatan' => ['Pembayaran Terbaru', $recentPayments]] as $tableType => [$heading, $tableRows])<section class="panel"><div class="panel-heading"><h2>{{ $heading }}</h2><a href="{{ route('dashboard.pemilik.reports.show', ['type' => $tableType, ...$filter->query()]) }}">Lihat laporan →</a></div>@include('owner.table')<p class="table-note">Maksimal 5 data dalam periode terpilih.</p></section>@endforeach
@endsection
