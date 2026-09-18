<?php

return [
    'mechanic_active_job_limit' => 3,
    'booking_timezone' => 'Asia/Jakarta',
    // Development location in Batam Centre, not a verified physical workshop.
    'workshop' => ['latitude' => (float) env('SERVISA_WORKSHOP_LATITUDE', 1.1300), 'longitude' => (float) env('SERVISA_WORKSHOP_LONGITUDE', 104.0550)],
    'service_area' => ['max_distance_km' => 15],
    'call_fee_tiers' => [3 => 20000, 5 => 30000, 10 => 50000, 15 => 75000],
    'max_active_bookings' => 2,
    'map_tile_url' => env('SERVISA_MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'geocoding' => [
        'url' => env('SERVISA_NOMINATIM_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'user_agent' => env('SERVISA_NOMINATIM_USER_AGENT', 'ServisaSchoolDemo/1.0 (+'.env('APP_URL', 'http://localhost:8000').')'),
        'cache_store' => 'file',
    ],
];
