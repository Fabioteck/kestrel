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
        $tagFilter = $this->resolveOsmFilter($settore, $rawPrompt);
        $coords = $this->geocodeZone($zona);

        if (!$coords) {
            return [];
        }

        $fetchCount = $limit * 3;
        $ql = "[out:json][timeout:15];("
            . "node(around:8500,{$coords['lat']},{$coords['lng']}){$tagFilter}[\"name\"][\"disused:amenity\"!~\".\"][\"abandoned:amenity\"!~\".\"][\"disused:shop\"!~\".\"];"
            . "way(around:8500,{$coords['lat']},{$coords['lng']}){$tagFilter}[\"name\"][\"disused:amenity\"!~\".\"][\"abandoned:amenity\"!~\".\"][\"disused:shop\"!~\".\"];"
            . ");out center {$fetchCount};";

        $elements = $this->queryMirrors($ql);
        $results = [];
        $seenNames = [];

        foreach ($elements as $el) {
            $tags = $el['tags'] ?? [];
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
            $city = trim((string)($tags['addr:city'] ?? $zona));

            $addrParts = [];
            if ($street !== '') $addrParts[] = trim($street . ($house !== '' ? " {$house}" : ''));
            $cityPart = trim(($postcode !== '' ? "{$postcode} " : '') . $city);
            if ($cityPart !== '') $addrParts[] = $cityPart;

            $phone = $tags['phone'] ?? $tags['contact:phone'] ?? $tags['mobile'] ?? null;
            $website = $tags['website'] ?? $tags['contact:website'] ?? null;
            $nicchia = $tags['cuisine'] ?? $tags['amenity'] ?? $tags['shop'] ?? $tags['tourism'] ?? null;

            $results[] = [
                'ragione_sociale' => $name,
                'indirizzo' => implode(', ', $addrParts),
                'settore' => $settore,
                'nicchia_merceologica' => $nicchia ? ucfirst(str_replace(['_', ';'], [' ', ', '], (string)$nicchia)) : null,
                'lat' => $lat,
                'lng' => $lng,
                'telefono_centralino' => $phone ? trim((string)$phone) : null,
                'sito_web' => $website ? rtrim(trim((string)$website), '/') : null,
            ];

            if (count($results) >= $limit) break;
        }

        return $results;
    }

    protected function resolveOsmFilter(string $settore, string $rawPrompt): string
    {
        $text = mb_strtolower(trim($rawPrompt . ' ' . $settore));

        if (preg_match('/\b(pizzeri[ae]?|pizza)\b/u', $text)) {
            return '["amenity"~"restaurant|fast_food"]["cuisine"~"pizza",i]';
        }
        if (preg_match('/\b(kebab|panin[io]?|hamburger|piadineri[ae]?)\b/u', $text)) {
            return '["amenity"="fast_food"]';
        }
        if (preg_match('/\b(bar|caff[eè]|caffetteri[ae]?|pub|birreri[ae]?|pasticceri[ae]?|gelateri[ae]?)\b/u', $text)) {
            return '["amenity"~"cafe|bar|pub"]';
        }
        if (preg_match('/\b(ristorant[ei]?|trattori[ae]?|osteri[ae]?|ristorazione)\b/u', $text)) {
            return '["amenity"~"restaurant|fast_food|pub"]';
        }
        if (preg_match('/\b(parrucchier[ei]?|barbier[ei]?|acconciator[ei]?)\b/u', $text)) {
            return '["shop"="hairdresser"]';
        }
        if (preg_match('/\b(estetic[ao]?|estetist[ae]?|bellezza|centro estetico)\b/u', $text)) {
            return '["shop"~"beauty|cosmetics"]';
        }
        if (preg_match('/\b(officin[ae]?|meccanic[oi]?|carrozzieri[ae]?|gommist[ai]?|autofficin[ae]?)\b/u', $text)) {
            return '["shop"~"car_repair|tyres"]';
        }
        if (preg_match('/\b(hotel|alberg[oi]?|agriturism[oi]?|b&b|allogg[io]?)\b/u', $text)) {
            return '["tourism"~"hotel|guest_house|agritourism|bed_and_breakfast|motel"]';
        }
        return '["shop"~"."]';
    }
    protected function geocodeZone(string $zona): ?array
    {
        try {
            $resp = Http::timeout(8)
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
