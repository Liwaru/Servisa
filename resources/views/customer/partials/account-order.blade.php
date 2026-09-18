<article class="d-panel account-card">
<header><div><p>{{ $order->kode_servis }}</p><h3>{{ $order->kendaraan?->merk }} {{ $order->kendaraan?->model }}</h3><p>{{ $order->kendaraan?->no_polisi ?? '-' }}</p></div>
@if($order->kendaraan)<x-vehicle-brand-logo :brand="$order->kendaraan->merk" :vehicle-type="$order->kendaraan->jenis_kendaraan" :size="40" />@endif</header>
<p>{{ app(\App\Services\CustomerDashboardData::class)->serviceTitle($order) }}</p>
<div class="account-meta"><span>{{ \App\Support\OrderDisplay::status($order->status_servis) }}</span><span>{{ \App\Support\OrderDisplay::payment($order->status_pembayaran) }}</span><span>{{ \App\Support\OrderDisplay::kind($order->jenis_servis) }}</span></div>
@if($activePage === 'riwayat')<p>Tanggal {{ $order->status_servis === 'selesai' ? 'selesai' : 'dibatalkan' }}: {{ \App\Support\OrderDisplay::date($order->tanggal_selesai ?? $order->updated_at) }}</p><p>Mekanik: {{ $order->penugasanMekanik->sortByDesc('tanggal_ditugaskan')->first()?->mekanik?->display_name ?? '-' }}</p>@endif
<strong class="account-amount">{{ \App\Support\OrderDisplay::money($order->total_biaya) }}</strong>
<div class="account-actions"><a class="d-button" href="{{ route('dashboard.pelanggan.orders.show', $order->id_servis) }}">Lihat Detail</a>
@if($activePage === 'pembayaran')<a class="d-button" href="{{ route('dashboard.pelanggan.payments.show', $order->id_servis) }}">{{ \App\Services\CustomerPaymentService::eligible($order) ? 'Bayar Sekarang' : 'Detail Pembayaran' }}</a>@endif
@if($order->pembayaran?->invoiceAvailable() && $order->status_pembayaran === 'sudah_dibayar')<a class="d-button" href="{{ route('dashboard.pelanggan.payments.invoice', $order->id_servis) }}">Lihat Invoice</a>@elseif(! \App\Services\CustomerPaymentService::eligible($order) && $activePage === 'pembayaran')<p>Menunggu penyelesaian servis.</p>@endif
</div></article>
