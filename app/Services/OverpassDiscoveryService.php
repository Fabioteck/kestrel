<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OverpassDiscoveryService
{
    protected array $mirrors = [
        'https://' . 'overpass-api.de' . '/api/interpreter',
        'https://' . 'lz4.overpass-api.de' . '/api/interpreter',
        'https://' . 'overpass.kumi.systems' . '/api/interpreter',
        'https://' . 'overpass.openstreetmap.fr' . '/api/interpreter',
    ];

    public function discover(string $settore, string $zona, int $limit = 10, string $rawPrompt = ''): array
    {
        $limit = max(1, min(25, $limit));
        $tagFilters = $this->resolveOsmFilters($settore, $rawPrompt);
        if (empty($tagFilters)) {
            return array();
        }

        $coords = $this->geocodeZone($zona);
        if (!$coords) {
            return array();
        }

        $fetchCount = $limit * 3;
        $clauses = array();
        foreach ($tagFilters as $tf) {
            $clauses[] = "node(around:4500,{$coords['lat']},{$coords['lng']}){$tf}[\"name\"][\"disused:amenity\"!~\".\"][\"abandoned:amenity\"!~\".\"][\"disused:shop\"!~\".\"];";
            $clauses[] = "way(around:4500,{$coords['lat']},{$coords['lng']}){$tf}[\"name\"][\"disused:amenity\"!~\".\"][\"abandoned:amenity\"!~\".\"][\"disused:shop\"!~\".\"];";
        }

        $ql = "[out:json][timeout:18];(" . implode('', $clauses) . ");out center {$fetchCount};";

        $elements = $this->queryMirrors($ql);
        $results = array();
        $seenNames = array();

        foreach ($elements as $el) {
            $tags = $el['tags'] ?? array();
            $name = trim((string)($tags['name'] ?? ''));
            if ($name === '') continue;

            $normKey = mb_strtolower(preg_replace('/[^a-z0-9]/i', '', $name));
            if ($normKey === '' || isset($seenNames[$normKey])) continue;
            $seenNames[$normKey] = true;

            $lat = isset($el['lat']) ? (float)$el['lat'] : (isset($el['center']['lat']) ? (float)$el['center']['lat'] : null);
            $lng = isset($el['lon']) ? (float)$el['lon'] : (isset($el['center']['lon']) ? (float)$el['center']['lon'] : null);

            $street = trim((string)($tags['addr:street'] ?? ''));
            $house = trim((string)($tags['addr:housenumber'] ?? ''));
            $postcode = trim((string)($tags['addr:postcode'] ?? ''));
            $rawCity = trim((string)($tags['addr:city'] ?? ''));
            if ($rawCity !== '' && mb_strtolower($rawCity) !== mb_strtolower(trim($zona))) {
                continue;
            }
            $city = $rawCity !== '' ? $rawCity : $zona;

            $addrParts = array();
            if ($street !== '') $addrParts[] = trim($street . ($house !== '' ? " {$house}" : ''));
            $cityPart = trim(($postcode !== '' ? "{$postcode} " : '') . $city);
            if ($cityPart !== '') $addrParts[] = $cityPart;

            $phone = $tags['phone'] ?? $tags['contact:phone'] ?? $tags['mobile'] ?? null;
            $website = $tags['website'] ?? $tags['contact:website'] ?? null;
            $nicchia = $tags['cuisine'] ?? $tags['craft'] ?? $tags['office'] ?? $tags['healthcare'] ?? $tags['amenity'] ?? $tags['shop'] ?? $tags['tourism'] ?? null;

            $results[] = array(
                'ragione_sociale' => $name,
                'indirizzo' => implode(', ', $addrParts),
                'settore' => $settore,
                'nicchia_merceologica' => $nicchia ? ucfirst(str_replace(array('_', ';'), array(' ', ', '), (string)$nicchia)) : null,
                'lat' => $lat,
                'lng' => $lng,
                'telefono_centralino' => $phone ? trim((string)$phone) : null,
                'sito_web' => $website ? rtrim(trim((string)$website), '/') : null,
            );

            if (count($results) >= $limit) break;
        }

        return $results;
    }

    protected function resolveOsmFilters(string $settore, string $rawPrompt): array
    {
        $resolved = app(\App\Services\ItalianReferenceService::class)->resolveSettore($rawPrompt . ' ' . $settore);
        return $resolved['osm_tags'] ?? [];
    }

    protected function geocodeZone(string $zona): ?array
    {
        $ref = app(\App\Services\ItalianReferenceService::class)->resolveComune($zona);
        if (!empty($ref['coords'])) {
            return $ref['coords'];
        }

        $key = mb_strtolower(trim($zona));
        return \Illuminate\Support\Facades\Cache::rememberForever('kestrel:geo:' . md5($key), function () use ($zona) {
            try {
                $resp = Http::timeout(8)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->withUserAgent('KestrelLeadEngine/2.0 (contact@kestrel.local)')
                    ->get('https://' . 'nominatim.openstreetmap.org' . '/search', [
                        'format' => 'json',
                        'q' => trim($zona) . ', Italia',
                        'limit' => 1,
                    ]);
                if ($resp->successful() && !empty($resp->json()[0])) {
                    return [
                        'lat' => (float)$resp->json()[0]['lat'],
                        'lng' => (float)$resp->json()[0]['lon'],
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('KESTREL Overpass geocode error', ['error' => $e->getMessage()]);
            }
            return null;
        });
    }

    protected function queryMirrors(string $ql): array
    {
        foreach ($this->mirrors as $endpoint) {
            try {
                $resp = Http::timeout(18)
                    ->asForm()
                    ->withUserAgent('KestrelLeadEngine/2.0')
                    ->post($endpoint, ['data' => $ql]);

                if ($resp->successful() && is_array($resp->json('elements'))) {
                    return $resp->json('elements');
                }
            } catch (\Throwable $e) {
                Log::warning('KESTREL Overpass mirror failed', ['mirror' => $endpoint, 'error' => $e->getMessage()]);
            }
        }
        return [];
    }
}
