<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OverpassDiscoveryService
{
    protected static array $endpoints = [
        'https://overpass-api.de/api/interpreter',
        'https://lz4.overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass.openstreetmap.fr/api/interpreter',
    ];

    public static function discover(string $settore, string $zona, int $limit = 10): array
    {
        $tagFilter = self::getTagFilter($settore);

        // 1. Try Area-based query across endpoints
        $queryArea = <<<OVERPASS
[out:json][timeout:20];
area["name"~"{$zona}",i]->.searchArea;
(
  node[{$tagFilter}](area.searchArea);
  way[{$tagFilter}](area.searchArea);
);
out center {$limit};
OVERPASS;

        $elements = self::executeOverpassQuery($queryArea);

        // 2. If Area-based query returns empty, try Coordinate around-based query via Nominatim
        if (empty($elements)) {
            $coords = self::geocodeZona($zona);
            if ($coords) {
                $lat = $coords['lat'];
                $lng = $coords['lng'];
                $queryAround = <<<OVERPASS
[out:json][timeout:20];
(
  node[{$tagFilter}](around:15000,{$lat},{$lng});
  way[{$tagFilter}](around:15000,{$lat},{$lng});
);
out center {$limit};
OVERPASS;
                $elements = self::executeOverpassQuery($queryAround);
            }
        }

        if (empty($elements)) {
            return [];
        }

        $companies = [];
        foreach ($elements as $el) {
            $tags = $el['tags'] ?? [];
            $name = $tags['name'] ?? null;
            if (!$name) {
                continue;
            }

            $lat = $el['lat'] ?? ($el['center']['lat'] ?? null);
            $lng = $el['lon'] ?? ($el['center']['lon'] ?? null);
            
            $indirizzo = trim(
                ($tags['addr:street'] ?? '') . ' ' . 
                ($tags['addr:housenumber'] ?? '') . ', ' . 
                ($tags['addr:city'] ?? $zona)
            );
            if ($indirizzo === ', ' . $zona || $indirizzo === $zona) {
                $indirizzo = $zona;
            }

            $telefono = $tags['phone'] ?? ($tags['contact:phone'] ?? null);
            $sitoWeb = $tags['website'] ?? ($tags['contact:website'] ?? null);

            $companies[] = [
                'ragione_sociale' => $name,
                'indirizzo' => trim($indirizzo),
                'lat' => $lat,
                'lng' => $lng,
                'telefono_centralino' => $telefono,
                'sito_web' => $sitoWeb,
                'forma_giuridica' => null,
                'p_iva' => null,
                'settore' => $settore,
                'nicchia_merceologica' => $tags['shop'] ?? ($tags['amenity'] ?? ($tags['tourism'] ?? null)),
                'comune' => $tags['addr:city'] ?? $zona,
                'email' => $tags['email'] ?? ($tags['contact:email'] ?? null),
                'referente' => null,
            ];

            if (count($companies) >= $limit) {
                break;
            }
        }

        return $companies;
    }

    protected static function getTagFilter(string $settore): string
    {
        $settoreLower = strtolower($settore);
        $tagFilter = 'shop~"."';

        if (str_contains($settoreLower, 'ristor') || str_contains($settoreLower, 'bar') || str_contains($settoreLower, 'pizz') || str_contains($settoreLower, 'caff') || str_contains($settoreLower, 'pub') || str_contains($settoreLower, 'cib') || str_contains($settoreLower, 'gastronom')) {
            $tagFilter = 'amenity~"restaurant|cafe|bar|pub|fast_food|pizzeria"';
        } elseif (str_contains($settoreLower, 'estetic') || str_contains($settoreLower, 'parrucchier') || str_contains($settoreLower, 'beauty') || str_contains($settoreLower, 'capell')) {
            $tagFilter = 'shop~"hairdresser|beauty"';
        } elseif (str_contains($settoreLower, 'hotel') || str_contains($settoreLower, 'albergo') || str_contains($settoreLower, 'b&b') || str_contains($settoreLower, 'turism') || str_contains($settoreLower, 'alloggi') || str_contains($settoreLower, 'agriturism')) {
            $tagFilter = 'tourism~"hotel|guest_house|hostel|apartment|agritourism"';
        } elseif (str_contains($settoreLower, 'officin') || str_contains($settoreLower, 'meccanic') || str_contains($settoreLower, 'auto') || str_contains($settoreLower, 'riparazion')) {
            $tagFilter = 'shop~"car_repair"';
        }

        return $tagFilter;
    }

    protected static function executeOverpassQuery(string $query): array
    {
        foreach (self::$endpoints as $endpoint) {
            try {
                $response = Http::timeout(20)
                    ->withUserAgent('KestrelOverpassScout/1.0')
                    ->asForm()
                    ->post($endpoint, [
                        'data' => $query,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                    $elements = $data['elements'] ?? [];
                    if (!empty($elements)) {
                        return $elements;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('KESTREL Overpass endpoint failed', ['endpoint' => $endpoint, 'error' => $e->getMessage()]);
            }
        }

        return [];
    }

    protected static function geocodeZona(string $zona): ?array
    {
        try {
            $resp = Http::timeout(10)
                ->withUserAgent('KestrelB2BScout/1.0')
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $zona . ', Italia',
                    'format' => 'json',
                    'limit' => 1,
                ]);

            if ($resp->successful() && !empty($resp->json())) {
                $data = $resp->json()[0];
                if (isset($data['lat'], $data['lon'])) {
                    return [
                        'lat' => (float) $data['lat'],
                        'lng' => (float) $data['lon'],
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL OverpassDiscoveryService geocodeZona error', ['zona' => $zona, 'error' => $e->getMessage()]);
        }

        return null;
    }
}
