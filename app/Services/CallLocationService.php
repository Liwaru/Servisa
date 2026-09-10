<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CallLocationService
{
    public function distance(float $latitude, float $longitude): float
    {
        $lat = deg2rad($latitude);
        $centerLat = deg2rad(config('servisa.workshop.latitude'));
        $deltaLat = $lat - $centerLat;
        $deltaLon = deg2rad($longitude - config('servisa.workshop.longitude'));
        $a = sin($deltaLat / 2) ** 2 + cos($centerLat) * cos($lat) * sin($deltaLon / 2) ** 2;

        return 6371 * 2 * asin(sqrt(min(1, max(0, $a))));
    }

    public function quote(float $latitude, float $longitude): array
    {
        if (! is_finite($latitude) || ! is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            throw ValidationException::withMessages(['latitude' => 'Koordinat lokasi tidak valid.']);
        }
        $distance = $this->distance($latitude, $longitude);

        return ['jarak_km' => round($distance, 2), 'biaya_panggilan' => $this->fee($distance)];
    }

    public function fee(float $distance): int
    {
        if ($distance >= 0 && $distance <= config('servisa.service_area.max_distance_km')) {
            foreach (config('servisa.call_fee_tiers') as $limit => $fee) {
                if ($distance <= $limit) {
                    return $fee;
                }
            }
        }
        throw ValidationException::withMessages(['latitude' => 'Lokasi berada di luar area layanan Panggilan Mekanik Servisa.']);
    }
}
