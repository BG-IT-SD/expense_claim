<?php

namespace App\Http\Controllers;

use App\Models\MapPlace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MapPlaceController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $searchableSources = config('map_places.searchable_sources', []);
        $searchableSources = is_array($searchableSources)
            ? array_values(array_filter($searchableSources, static fn ($source): bool => is_string($source) && $source !== ''))
            : [];

        if ($searchableSources === []) {
            return response()->json([
                'search_available' => false,
                'data' => [],
            ])->header('Cache-Control', 'no-store, private');
        }

        $query = preg_replace('/\s+/u', ' ', trim($validated['q'])) ?? '';
        $query = mb_strtolower($query, 'UTF-8');

        if ($query === '') {
            return response()->json([
                'search_available' => true,
                'data' => [],
            ])->header('Cache-Control', 'no-store, private');
        }

        $likeQuery = addcslashes($query, '\\%_');

        $columns = ['place_name', 'latitude', 'longitude', 'source'];
        $hasAttribution = Schema::connection('mysql')->hasColumn('map_places', 'attribution');
        $hasAttributionUrl = Schema::connection('mysql')->hasColumn('map_places', 'attribution_url');

        if ($hasAttribution) {
            $columns[] = 'attribution';
        }

        if ($hasAttributionUrl) {
            $columns[] = 'attribution_url';
        }

        $places = MapPlace::query()
            ->active()
            ->whereIn('source', $searchableSources)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNotNull('place_name')
            ->where('place_name', '<>', '')
            ->where('normalized_name', 'like', '%' . $likeQuery . '%')
            ->orderBy('normalized_name')
            ->limit(10)
            ->get($columns)
            ->map(static fn (MapPlace $place): array => [
                'name' => $place->place_name,
                'latitude' => (float) $place->latitude,
                'longitude' => (float) $place->longitude,
                'source' => $place->source,
                'attribution' => $place->getAttribute('attribution'),
                'attribution_url' => $place->getAttribute('attribution_url'),
            ])
            ->values();

        return response()->json([
            'search_available' => true,
            'data' => $places,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        if (config('services.map_provider', 'google') !== 'open') {
            throw ValidationException::withMessages([
                'provider' => 'บันทึกข้อมูลจาก Google Places ลงฐานข้อมูลถาวรไม่ได้',
            ]);
        }

        if (!Schema::connection('mysql')->hasColumn('map_places', 'attribution')
            || !Schema::connection('mysql')->hasColumn('map_places', 'attribution_url')) {
            return response()->json([
                'message' => 'กรุณารัน migration สำหรับข้อมูลเครดิตสถานที่ก่อนบันทึกผล Geoapify',
            ], 503);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'attribution' => ['required', 'string', 'max:255'],
            'attribution_url' => ['nullable', 'url', 'regex:/^https?:\/\//i', 'max:2048'],
        ]);

        $latitude = number_format(round((float) $validated['latitude'], 8), 8, '.', '');
        $longitude = number_format(round((float) $validated['longitude'], 8), 8, '.', '');
        $name = preg_replace('/\s+/u', ' ', trim($validated['name'])) ?? '';
        $normalizedName = mb_strtolower($name, 'UTF-8');

        $place = DB::connection('mysql')->transaction(function () use ($latitude, $longitude, $name, $normalizedName, $validated): array {
            $existing = MapPlace::query()
                ->where('latitude', $latitude)
                ->where('longitude', $longitude)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return ['place' => $existing, 'created' => false];
            }

            $created = MapPlace::query()->create([
                'place_name' => $name,
                'normalized_name' => $normalizedName,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'google_place_id' => null,
                'source' => 'geoapify',
                'attribution' => $validated['attribution'],
                'attribution_url' => $validated['attribution_url'] ?? null,
                'is_active' => true,
            ]);

            return ['place' => $created, 'created' => true];
        });

        return response()->json([
            'saved' => $place['created'],
            'duplicate' => !$place['created'],
        ])->header('Cache-Control', 'no-store, private');
    }
}
