<?php

namespace App\Http\Controllers;

use App\Services\PhilippineRegion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LocationController extends Controller
{
    public function map(Request $request, PhilippineRegion $mapper)
    {
        $data = $request->validate([
            'country_code' => 'required|string|size:2', 'region' => 'nullable|string|max:150',
            'province' => 'nullable|string|max:150', 'city' => 'nullable|string|max:150',
        ]);
        $region = $mapper->resolve($data);

        return response()->json(['region' => $region, 'region_name' => PhilippineRegion::NAMES[$region] ?? null,
            'city' => $data['city'] ?? null, 'country_code' => strtoupper($data['country_code']), 'approximate' => true,
            'message' => $region ? 'Confirm your workplace region before calculating wages.' : 'We could not confidently map this location. Select your region manually.']);
    }

    public function device(Request $request, PhilippineRegion $mapper)
    {
        $data = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        $lat = round((float) $data['latitude'], 2);
        $lon = round((float) $data['longitude'], 2);
        if ($lat < 4 || $lat > 22 || $lon < 116 || $lon > 128) {
            return response()->json(['region' => null, 'message' => 'This location is outside the Philippine lookup area. Choose a workplace region manually.']);
        }
        $key = 'pesolens-place-'.hash('sha256', $lat.','.$lon);
        $address = Cache::get($key);
        if (! $address) {
            $lock = Cache::lock('pesolens-geocoder', 5);
            if (! $lock->get()) {
                return response()->json(['message' => 'Location lookup is busy. Please try again.'], 429);
            }
            try {
                if (Cache::has('pesolens-geocoder-cooldown')) {
                    return response()->json(['message' => 'Please wait a moment before another lookup.'], 429);
                }
                Cache::put('pesolens-geocoder-cooldown', true, now()->addSeconds(2));
                $response = Http::timeout(8)->withHeaders(['User-Agent' => 'PesoLens/1.0 location lookup', 'Accept-Language' => 'en'])
                    ->get('https://nominatim.openstreetmap.org/reverse', ['format' => 'jsonv2', 'lat' => $lat, 'lon' => $lon, 'zoom' => 10, 'addressdetails' => 1]);
                if (! $response->successful() || ! is_array($response->json('address'))) {
                    return response()->json(['message' => 'Location provider is unavailable. Choose your region manually.'], 503);
                }
                $address = $response->json('address');
                Cache::put($key, $address, now()->addDays(30));
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Location lookup failed. Choose your region manually.'], 503);
            } finally {
                $lock->release();
            }
        }
        $mapped = ['country_code' => strtoupper($address['country_code'] ?? ''), 'region' => $address['region'] ?? $address['state'] ?? '',
            'province' => $address['province'] ?? '', 'city' => $address['city'] ?? $address['town'] ?? $address['municipality'] ?? ''];
        $region = $mapper->resolve($mapped);

        return response()->json(['region' => $region, 'region_name' => PhilippineRegion::NAMES[$region] ?? null, 'city' => $mapped['city'],
            'approximate' => true, 'provider' => 'OpenStreetMap Nominatim', 'message' => $region ? 'Approximate locality found. Confirm your workplace region.' : 'Region could not be mapped confidently. Please select it manually.']);
    }
}
