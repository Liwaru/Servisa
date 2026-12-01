<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreServisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (int) $this->user()?->level === 1;
    }

    public function rules(): array
    {
        return [
            'id_kendaraan' => ['required', 'integer'],
            'layanan' => ['required', 'array', 'min:1', 'max:100'],
            'layanan.*' => ['required', 'integer', 'distinct'],
            'jenis_servis' => ['required', 'in:bengkel,panggilan'],
            'tanggal_servis' => ['bail', 'required', 'date_format:Y-m-d\TH:i', function ($attribute, $value, $fail) {
                if (CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, config('servisa.booking_timezone'))->isPast()) {
                    $fail('Jadwal servis tidak boleh di masa lalu.');
                }
            }],
            'alamat_lokasi' => ['exclude_unless:jenis_servis,panggilan', 'required', 'string', 'max:2000'],
            'location_confirmed' => ['exclude_unless:jenis_servis,panggilan', 'accepted'],
            'latitude' => ['exclude_unless:jenis_servis,panggilan', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['exclude_unless:jenis_servis,panggilan', 'required', 'numeric', 'between:-180,180'],
            'detail_alamat' => ['exclude_unless:jenis_servis,panggilan', 'nullable', 'string', 'max:500'],
            'keluhan' => ['required', 'string', 'max:2000'],
        ];
    }
}
