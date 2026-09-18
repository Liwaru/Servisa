@extends('layouts.owner')
@section('content')
@include('owner.filters')
@include('owner.summary')
<p class="definition">@if($type === 'pendapatan')Berdasarkan tanggal pembayaran lunas; pending, gagal, servis dibatalkan, dan arsip simulasi tidak dihitung.@elseif($type === 'pelanggan')Daftar pelanggan terdaftar hingga akhir periode. Aktivitas servis, pelanggan baru, dan transaksi lunas mengikuti periode. Kendaraan adalah jumlah terdaftar saat ini. Pelanggan aktif dihitung unik per bucket grafik, sehingga penjumlahan bucket dapat melebihi total pelanggan aktif.@else Berdasarkan tanggal servis, atau tanggal dibuat bila jadwal kosong. Selesai = selesai_servis / selesai. Aktif = belum selesai dan tidak dibatalkan.@endif</p>
@foreach($charts as $chart)@include('owner.chart')@endforeach
<section class="panel"><div class="panel-heading"><div><h2>Rincian {{ ucfirst($type) }}</h2><span>{{ number_format($rows->total(), 0, ',', '.') }} data • 15 per halaman</span></div><div class="export-actions">@foreach(['print' => 'Print', 'xlsx' => 'Excel (.xlsx)', 'docx' => 'Word (.docx)'] as $format => $label)<a class="button" href="{{ route('dashboard.pemilik.reports.export', ['type' => $type, 'format' => $format, ...$filter->query()]) }}" @if($format === 'print') target="_blank" rel="noopener" @endif>{{ $label }}</a>@endforeach</div></div>
@include('owner.table')
<nav class="pagination" aria-label="Halaman laporan">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← Sebelumnya</a>@endif<span>Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}</span>@if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Berikutnya →</a>@endif</nav></section>
@endsection
