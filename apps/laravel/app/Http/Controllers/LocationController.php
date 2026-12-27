<?php

namespace App\Http\Controllers;

use App\Services\PhilippineRegion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class LocationController extends Controller
{
    private const IP_DAILY_LIMIT = 900;

    private const IP_RETRY_SECONDS = 300;

    public function map(Request $request, PhilippineRegion $mapper)
    {
        $data = $request->validate([
            'country_code' => 'required|string|size:2', 'region' => 'nullable|string|max:150',
            'province' => 'nullable|string|max:150', 'city' => 'nullable|string|max:150',
        ]);

        return response()->json($this->mappedPlace($mapper, $data));
    }

    private function mappedPlace(PhilippineRegion $mapper, array $data): array
    {
        $region = $mapper->resolve($data);

        return ['region' => $region, 'region_name' => PhilippineRegion::NAMES[$region] ?? null,
            'city' => $data['city'] ?? null, 'country_code' => strtoupper($data['country_code']), 'approximate' => true,
            'message' => $region ? 'Confirm your workplace region before calculating wages.' : 'We could not confidently map this location. Select your region manually.'];
    }

    public function ip(Request $request, PhilippineRegion $mapper): JsonResponse
    {
        // Only look up the current visitor, never an address supplied in the payload.
        $ip = $request->ip();
        $unavailable = ['message' => 'Approximate IP location is unavailable. Choose your region manually.'];
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return response()->json(['message' => 'No public IP address is available. Choose your region manually.'], 503);
        }

        $key = 'location:ip:v2:'.hash_hmac('sha256', $ip, config('app.key'));
        if ($place = Cache::get($key)) {
            return response()->json($place);
        }

        $now = now()->timestamp;
        $wait = Cache::get('location:ip:pause', 0) - $now;
        if ($wait > 0) {
            return $this->ipLimit($wait);
        }
        // Reserve before requesting, including concurrent tabs and provider failures.
        if (! Cache::add($key.':retry', $now + self::IP_RETRY_SECONDS, self::IP_RETRY_SECONDS)) {
            return $this->ipLimit(Cache::get($key.':retry', $now + 1) - $now);
        }
        if (RateLimiter::hit('location:ip:provider', 86400) > self::IP_DAILY_LIMIT) {
            return $this->ipLimit(RateLimiter::availableIn('location:ip:provider'));
        }

        try {
            $response = Http::timeout(6)->withoutRedirecting()->acceptJson()
                ->get('https://ipwho.is/'.$ip, ['fields' => 'success,country_code,region,city']);
        } catch (ConnectionException) {
            return response()->json($unavailable, 503);
        }
        if ($response->status() === 429) {
            $wait = max(self::IP_RETRY_SECONDS, (int) $response->header('Retry-After'));
            Cache::put('location:ip:pause', now()->timestamp + $wait, $wait);

            return $this->ipLimit($wait);
        }
        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ($data['success'] ?? false) !== true) {
            return response()->json($unavailable, 503);
        }
        $validator = validator($data, [
            'country_code' => 'required|string|size:2', 'region' => 'nullable|string|max:150', 'city' => 'nullable|string|max:150',
        ]);
        if ($validator->fails()) {
            return response()->json($unavailable, 503);
        }

        $place = $this->mappedPlace($mapper, $validator->validated());
        Cache::put($key, $place, now()->addHour());

        return response()->json($place);
    }

    private function ipLimit(int $seconds): JsonResponse
    {
        return response()->json(['message' => 'IP lookup limit reached. Choose your region manually or try again later.'], 429,
            ['Retry-After' => max(1, $seconds)]);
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
