@php
    $compactProfile = $locationContext === 'profile' && ($compactProfile ?? false);
    $profileInput = $compactProfile && (old('_profile_form') === 'profile' || $errors->hasAny(['nama_lengkap', 'no_hp', 'email', 'foto_profil']));
    $locationValue = fn ($key, $default = '') => $profileInput ? $default : (is_scalar(old($key, $default)) ? old($key, $default) : '');
    $mainLocation = auth()->user()->only(['latitude', 'longitude', 'alamat', 'detail_alamat']);
    $hasMainLocation = $mainLocation['latitude'] !== null && $mainLocation['longitude'] !== null && filled($mainLocation['alamat']);
    $addressName = $locationContext === 'booking' ? 'alamat_lokasi' : 'alamat';
@endphp
<div class="location-picker" data-location-picker data-context="{{ $locationContext }}" data-preview-url="{{ route('dashboard.pelanggan.location.preview') }}" data-save-url="{{ route('dashboard.pelanggan.location.update') }}" data-valid="false">
    <script type="application/json" data-location-config>@json(['workshop' => config('servisa.workshop'), 'tileUrl' => config('servisa.map_tile_url'), 'primary' => $mainLocation])</script>
    @if($locationContext === 'booking')
        @if($hasMainLocation)
            <div class="location-actions"><button type="button" data-use-primary>Gunakan Lokasi Utama</button><button type="button" data-custom-location>Pilih Lokasi Lain</button></div>
        @else
            <div data-primary-prompt><h3>Lengkapi Lokasi Utama</h3><p>Atur lokasi utama atau pilih lokasi khusus untuk pesanan ini.</p><div class="location-actions"><button type="button" data-set-primary>Atur Lokasi Sekarang</button><button type="button" data-custom-location>Pilih Lokasi Khusus untuk Pesanan Ini</button></div></div>
        @endif
    @else
        @unless($hasMainLocation || $compactProfile)<p>Lokasi utama belum diatur.</p><p>Atur lokasi untuk menggunakan fitur Panggilan Mekanik.</p>@endunless
        <button type="button" data-set-primary>{{ $hasMainLocation ? 'Ubah Lokasi' : 'Atur Lokasi' }}</button>
    @endif
    <div data-location-editor @if($compactProfile ? !(!$profileInput && $errors->hasAny(['latitude', 'longitude', 'alamat', 'detail_alamat'])) : (!$hasMainLocation && !old('latitude'))) hidden @endif>
        <p>Pilih pin lokasi kendaraan pada peta. Area layanan: radius {{ config('servisa.service_area.max_distance_km') }} km dari titik acuan layanan.</p>
        <div class="location-methods"><button type="button" data-geolocate>Gunakan Lokasi Saya</button><button type="button" data-manual-location>Pilih di Peta</button></div>
        <div data-gps-consent hidden role="region" aria-label="Izin lokasi"><p>Servisa menggunakan lokasi perangkat untuk membantu mekanik menemukan kendaraan. Browser akan meminta izin. Periksa pin sebelum mengirim lokasi untuk menghitung jarak dan biaya.</p><button type="button" data-gps-request>Izinkan Pencarian Lokasi</button></div>
        <div class="location-map" data-map role="region" aria-label="Peta lokasi kendaraan"></div>
        <p data-map-message role="status"></p>
        <button type="button" data-preview-location>Periksa Jarak &amp; Biaya Pin Ini</button>
        <input type="hidden" name="latitude" value="{{ $locationValue('latitude', $mainLocation['latitude']) }}" data-latitude>
        <input type="hidden" name="longitude" value="{{ $locationValue('longitude', $mainLocation['longitude']) }}" data-longitude>
        <label>Alamat lokasi<textarea name="{{ $addressName }}" maxlength="1000" rows="3" data-location-address required>{{ $locationValue($addressName, $mainLocation['alamat']) }}</textarea></label>
        <label>Detail alamat / patokan<input name="detail_alamat" maxlength="500" data-location-detail value="{{ $locationValue('detail_alamat', $mainLocation['detail_alamat']) }}" placeholder="Blok, nomor rumah, warna pagar, atau patokan"></label>
        <p data-location-status role="status">Pilih titik pada peta untuk memeriksa lokasi dan Biaya Panggilan.</p>
        <p data-location-quote aria-live="polite"></p>
        <p>Periksa pin dan alamat sebelum mengonfirmasi. Memindahkan pin atau mengubah alamat memerlukan konfirmasi ulang.</p>
        <button type="button" data-confirm-location disabled>Konfirmasi Lokasi Ini</button>
        @if($locationContext === 'booking')<input type="hidden" name="location_confirmed" value="" data-location-confirmed>@endif
        <button type="button" data-save-primary @if($locationContext === 'booking') hidden @endif>Simpan Lokasi</button>
        <p data-save-status role="status"></p>
        <small>Pin yang dipilih dikirim ke Nominatim untuk mencari alamat. Detail alamat dan data akun tidak dikirim. <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a> · Geocoding oleh <a href="https://nominatim.org/" target="_blank" rel="noopener">Nominatim</a>.</small>
    </div>
    @unless($profileInput)
    @foreach(['latitude', 'longitude', $addressName, 'detail_alamat'] as $locationField)@error($locationField)<p class="location-error" role="alert">{{ $message }}</p>@enderror @endforeach
    @endunless
</div>
