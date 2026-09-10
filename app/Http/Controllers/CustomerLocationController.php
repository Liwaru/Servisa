<?php

namespace App\Http\Controllers;

use App\Services\CallLocationService;
use App\Services\ReverseGeocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerLocationController extends Controller
{
    public function preview(Request $request, CallLocationService $locations, ReverseGeocoder $geocoder): JsonResponse
    {
        $point = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geocode' => ['sometimes', 'boolean'],
        ]);
        $quote = $locations->quote((float) $point['latitude'], (float) $point['longitude']);
        $address = $request->boolean('geocode') ? $geocoder->address((float) $point['latitude'], (float) $point['longitude']) : null;

        return response()->json($quote + ['alamat' => $address])->header('Cache-Control', 'private, no-store');
    }
}
