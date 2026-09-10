<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class ReverseGeocoder
{
    public function address(float $latitude, float $longitude): ?string
    {
        $cache = Cache::store(config('servisa.geocoding.cache_store'));
        $url = config('servisa.geocoding.url');
        $point = ['lat' => number_format($latitude, 5, '.', ''), 'lon' => number_format($longitude, 5, '.', '')];
        $key = 'servisa:geocode:'.hash('sha256', $url.json_encode($point));
        if ($cached = $cache->get($key)) {
            return $cached['address'];
        }
        // Shared across all users/workers on this demo deployment. No waiting/retry storm.
        $lock = $cache->lock('servisa:nominatim:lock', 15);
        if (! $lock->get()) {
            return null;
        }
        try {
            if ($cached = $cache->get($key)) {
                return $cached['address'];
            }
            if (microtime(true) < $cache->get('servisa:nominatim:next', 0)) {
                return null;
            }
            $cache->put('servisa:nominatim:next', microtime(true) + 1.1, 15);
            $response = Http::withHeaders(['User-Agent' => config('servisa.geocoding.user_agent')])
                ->connectTimeout(3)->timeout(6)->get($url, $point + ['format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'id']);
            $address = $response->successful() && is_string($response->json('display_name'))
                ? mb_substr($response->json('display_name'), 0, 1000) : null;
            $cache->put($key, ['address' => $address], $address ? 86400 : 30);

            return $address;
        } catch (Throwable) {
            return null;
        } finally {
            $lock->release();
        }
    }
}
