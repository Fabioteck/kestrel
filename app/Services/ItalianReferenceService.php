<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ItalianReferenceService
{
    protected static ?array $comuniCache = null;
    protected static ?array $settoriCache = null;

    protected array $provinciaPrefissi = [
        'RO' => ['0425', '0426'],
        'PD' => ['049', '0429'],
        'VE' => ['041', '0421'],
        'VR' => ['045', '0442'],
        'VI' => ['0444', '0445', '0424'],
        'TV' => ['0422', '0423', '0438'],
        'BL' => ['0437', '0439', '0435', '0436'],
        'FE' => ['0532', '0533'],
        'BO' => ['051', '0542'],
        'RA' => ['0544', '0545', '0546'],
        'FC' => ['0543', '0547'],
        'RN' => ['0541'],
        'MO' => ['059', '0535', '0536'],
        'RE' => ['0522'],
        'PR' => ['0521', '0524', '0525'],
        'PC' => ['0523'],
        'MI' => ['02'],
        'MB' => ['039', '0362'],
        'BG' => ['035', '0363', '0345', '0346'],
        'BS' => ['030', '0364', '0365'],
        'TO' => ['011'],
        'RM' => ['06'],
        'NA' => ['081'],
        'FI' => ['055'],
    ];

    protected array $comuniCoords = [
        'rovigo' => ['lat' => 45.0703, 'lng' => 11.7902],
        'adria' => ['lat' => 45.0535, 'lng' => 12.0558],
        'porto viro' => ['lat' => 45.0186, 'lng' => 12.2164],
        'porto tolle' => ['lat' => 44.9486, 'lng' => 12.3236],
        'lendinara' => ['lat' => 45.0847, 'lng' => 11.5989],
        'badia polesine' => ['lat' => 45.0933, 'lng' => 11.4936],
        'occhiobello' => ['lat' => 44.9219, 'lng' => 11.5814],
        'taglio di po' => ['lat' => 45.0064, 'lng' => 12.2114],
        'rosolina' => ['lat' => 45.0711, 'lng' => 12.2389],
        'castelmassa' => ['lat' => 45.0169, 'lng' => 11.3125],
        'villadose' => ['lat' => 45.0719, 'lng' => 11.9014],
        'polesella' => ['lat' => 44.9617, 'lng' => 11.7453],
        'arquà polesine' => ['lat' => 45.0114, 'lng' => 11.7419],
        'ceregnano' => ['lat' => 45.0442, 'lng' => 11.8742],
        'fiesso umbertiano' => ['lat' => 44.9614, 'lng' => 11.6039],
        'trecenta' => ['lat' => 45.0281, 'lng' => 11.4547],
        'ariano nel polesine' => ['lat' => 44.9447, 'lng' => 12.1256],
        'loreo' => ['lat' => 45.0636, 'lng' => 12.1922],
        'chioggia' => ['lat' => 45.2189, 'lng' => 12.2792],
        'padova' => ['lat' => 45.4064, 'lng' => 11.8768],
        'ferrara' => ['lat' => 44.8381, 'lng' => 11.6198],
        'venezia' => ['lat' => 45.4408, 'lng' => 12.3155],
        'verona' => ['lat' => 45.4384, 'lng' => 10.9916],
        'vicenza' => ['lat' => 45.5455, 'lng' => 11.5354],
        'treviso' => ['lat' => 45.6669, 'lng' => 12.2430],
    ];

    public function getComuni(): array
    {
        if (self::$comuniCache === null) {
            $path = storage_path('app/comuni_italia.json');
            self::$comuniCache = file_exists($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
        }
        return self::$comuniCache;
    }

    public function getSettori(): array
    {
        if (self::$settoriCache === null) {
            $path = storage_path('app/settori_italia.json');
            self::$settoriCache = file_exists($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];
        }
        return self::$settoriCache;
    }

    public function resolveComune(string $query): ?array
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') return null;

        foreach ($this->getComuni() as $c) {
            if (mb_strtolower($c['nome']) === $needle) {
                $sigla = strtoupper($c['sigla'] ?? '');
                return [
                    'nome' => $c['nome'],
                    'provincia' => $c['provincia']['nome'] ?? '',
                    'sigla' => $sigla,
                    'regione' => $c['regione']['nome'] ?? '',
                    'cap' => $c['cap'] ?? [],
                    'prefissi' => $this->provinciaPrefissi[$sigla] ?? [],
                    'coords' => $this->comuniCoords[mb_strtolower($c['nome'])] ?? null,
                ];
            }
        }
        return null;
    }

    public function resolveSettore(string $query): ?array
    {
        $text = mb_strtolower(trim($query));
        if ($text === '') return null;

        foreach ($this->getSettori() as $item) {
            foreach ($item['triggers'] ?? [] as $trig) {
                $t = mb_strtolower(trim($trig));
                if ($t !== '' && preg_match('/\b' . preg_quote($t, '/') . '\b/u', $text)) {
                    return $item;
                }
            }
        }
        return null;
    }

    public function defaultWhitelist(): array
    {
        return [
            'ufficiocamerale.it',
            'informazione-aziende.it',
            'fatturatoitalia.it',
            'reportaziende.it',
            'registroimprese.it',
            'paginegialle.it',
            'paginebianche.it',
            'prontoimprese.it',
            'kompass.com',
            'icribis.com',
        ];
    }

    public function defaultBlacklist(): array
    {
        return [
            'amministrazionicomunali.it',
            'openalacarte.com',
            'coobiz.it',
            'wherevi.com',
            'wheree.com',
            'cylex.it',
            'hotfrog.it',
            'venderefacileaicinesi.com',
            'ilvenetoshopping.it',
            'tripadvisor.',
            'booking.com',
            'yelp.',
            'opentable.',
            'wikipedia.org',
            'amazon.',
            'ebay.',
            'subito.it',
            'immobiliare.it',
            'idealista.it',
            'pinterest.',
        ];
    }

    public function getDomainLists(): array
    {
        return Cache::remember('kestrel:osint:domain_lists', 300, function () {
            $wl = $this->defaultWhitelist();
            $bl = $this->defaultBlacklist();

            if (Schema::hasTable('settings')) {
                $dbWl = DB::table('settings')->where('key', 'osint_whitelist')->value('value');
                $dbBl = DB::table('settings')->where('key', 'osint_blacklist')->value('value');
                if ($dbWl) {
                    $parsed = json_decode($dbWl, true);
                    if (is_array($parsed)) $wl = $parsed;
                }
                if ($dbBl) {
                    $parsed = json_decode($dbBl, true);
                    if (is_array($parsed)) $bl = $parsed;
                }
            }

            return [
                'whitelist' => array_values(array_unique(array_filter(array_map('trim', $wl)))),
                'blacklist' => array_values(array_unique(array_filter(array_map('trim', $bl)))),
            ];
        });
    }

    public function saveDomainLists(array $whitelist, array $blacklist): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'osint_whitelist'],
                ['value' => json_encode(array_values(array_unique(array_filter(array_map('trim', $whitelist))))), 'updated_at' => now()]
            );
            DB::table('settings')->updateOrInsert(
                ['key' => 'osint_blacklist'],
                ['value' => json_encode(array_values(array_unique(array_filter(array_map('trim', $blacklist))))), 'updated_at' => now()]
            );
        }
        Cache::forget('kestrel:osint:domain_lists');
    }

    public function isBlacklistedUrl(string $url): bool
    {
        $low = mb_strtolower($url);
        $lists = $this->getDomainLists();
        foreach ($lists['blacklist'] as $bad) {
            if ($bad !== '' && str_contains($low, mb_strtolower($bad))) {
                return true;
            }
        }
        return false;
    }

    public function isWhitelistedUrl(string $url): bool
    {
        $low = mb_strtolower($url);
        $lists = $this->getDomainLists();
        foreach ($lists['whitelist'] as $good) {
            if ($good !== '' && str_contains($low, mb_strtolower($good))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Gate deterministico anti-omonimia intra-comunale (Stadio 4):
     * Verifica che la pagina corrisponda davvero all'azienda (token ragione sociale + settore + comune/CAP).
     */
    public function verifyEntityMatch(string $ragioneSociale, string $comune, string $settoreQuery, string $pageText, string $url): array
    {
        if ($this->isBlacklistedUrl($url)) {
            return ['ok' => false, 'reason' => 'URL in Blacklist'];
        }

        $lowText = mb_strtolower($pageText);
        $comuneInfo = $this->resolveComune($comune);

        // 1. Verifica geografica deterministica (Comune + CAP)
        if ($comuneInfo) {
            $comuneLow = mb_strtolower($comuneInfo['nome']);
            $provLow = mb_strtolower($comuneInfo['provincia']);
            if (!str_contains($lowText, $comuneLow) && ($provLow === '' || !str_contains($lowText, $provLow))) {
                return ['ok' => false, 'reason' => "Comune '{$comuneInfo['nome']}' assente nel testo"];
            }

            // Controllo CAP: se compaiono CAP di 5 cifre nel testo, almeno uno deve coincidere con il comune o la provincia
            if (preg_match_all('/\b(\d{5})\b/', $pageText, $capMatches)) {
                $foundCaps = array_unique($capMatches[1]);
                $validCaps = $comuneInfo['cap'];
                $provPrefix = !empty($validCaps) ? substr($validCaps[0], 0, 2) : null;
                $hasLocalCap = false;
                $hasForeignCap = false;
                foreach ($foundCaps as $fc) {
                    if (in_array($fc, $validCaps, true) || ($provPrefix && str_starts_with($fc, $provPrefix))) {
                        $hasLocalCap = true;
                    } elseif (preg_match('/^(0|1|2|3|4|5|6|7|8|9)\d{4}$/', $fc) && (int)$fc >= 10010 && (int)$fc <= 98168) {
                        $hasForeignCap = true;
                    }
                }
                if ($hasForeignCap && !$hasLocalCap) {
                    return ['ok' => false, 'reason' => 'CAP rilevato appartenente ad altra provincia'];
                }
            }
        }

        // 2. Verifica token distintivi della Ragione Sociale (es. Lavanderia Todaro != Idraulica Todaro)
        $cleanName = preg_replace('/\b(s\.?r\.?l\.?|s\.?n\.?c\.?|s\.?a\.?s\.?|s\.?p\.?a\.?|di|e|c\.?|&)\b/iu', ' ', mb_strtolower($ragioneSociale));
        $tokens = array_values(array_filter(preg_split('/\s+/u', trim($cleanName)), fn($t) => mb_strlen($t) >= 3));
        $matchedTokens = 0;
        foreach ($tokens as $tok) {
            if (str_contains($lowText, $tok)) {
                $matchedTokens++;
            }
        }
        if (!empty($tokens) && $matchedTokens < min(count($tokens), 2)) {
            return ['ok' => false, 'reason' => 'Token distintivi ragione sociale insufficienti'];
        }

        // 3. Verifica coerenza merceologica atomica (Settore -> include/exclude keywords)
        $settoreInfo = $this->resolveSettore($settoreQuery . ' ' . $ragioneSociale);
        if ($settoreInfo) {
            $headText = mb_substr($lowText, 0, 2500);
            foreach ($settoreInfo['exclude_keywords'] ?? [] as $ex) {
                if ($ex !== '' && preg_match('/\b' . preg_quote(mb_strtolower($ex), '/') . '\b/u', $headText)) {
                    return ['ok' => false, 'reason' => "Parola esclusa '{$ex}' rilevata (omonimia altro settore)"];
                }
            }
            $hasSectorKw = false;
            foreach ($settoreInfo['include_keywords'] ?? [] as $inc) {
                if ($inc !== '' && str_contains($lowText, mb_strtolower($inc))) {
                    $hasSectorKw = true;
                    break;
                }
            }
            if (!$hasSectorKw) {
                return ['ok' => false, 'reason' => "Nessuna keyword del settore '{$settoreInfo['settore']}' trovata"];
            }
        }

        return ['ok' => true, 'reason' => 'OK'];
    }
}
