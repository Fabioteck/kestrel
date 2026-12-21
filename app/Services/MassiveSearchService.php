<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Jobs\EnrichEntityJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MassiveSearchService
{
    protected string $url;
    protected string $model;
    protected int $timeout;
    protected int $maxResults;
    protected int $httpTimeout;

    public function __construct()
    {
        $this->url = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $this->model = env('OLLAMA_MODEL', 'qwen2.5-coder:3b');
        $this->timeout = (int) env('OLLAMA_TIMEOUT', 120);
        $this->maxResults = (int) config('services.scout.max_results', 10);
        $this->httpTimeout = (int) config('services.scout.http_timeout', 8);
    }

    public function search(string $prompt, ?int $customLimit = null): array
    {
        // Step 1: Translate natural language prompt into parameters via Ollama
        $params = $this->translatePromptToParameters($prompt);
                        $settore = $params['settore'] ?? $prompt;
        if (stripos($settore, 'macro settore') !== false || trim($settore) === '') {
            $pLow = mb_strtolower($prompt);
            if (preg_match('/\b(bar|caff|pub|pasticcer|gelater)\b/u', $pLow)) $settore = 'Bar & Caffetteria';
            elseif (preg_match('/\b(pizzer|pizza|ristorant|trattori|osteri)\b/u', $pLow)) $settore = 'Ristorazione';
            elseif (preg_match('/\b(parrucchier|barbier|estetic)\b/u', $pLow)) $settore = 'Benessere & Persona';
            elseif (preg_match('/\b(officin|meccanic|carrozz|gommist)\b/u', $pLow)) $settore = 'Automotive';
            elseif (preg_match('/\b(hotel|alberg|agriturism|b&b)\b/u', $pLow)) $settore = 'Ospitalità & Turismo';
            else $settore = ucfirst($prompt);
        }
        if (stripos($settore, 'macro settore') !== false || trim($settore) === '') {
            $pLow = mb_strtolower($prompt);
            if (preg_match('/\b(bar|caff|pub|pasticcer|gelater)\b/u', $pLow)) $settore = 'Bar & Caffetteria';
            elseif (preg_match('/\b(pizzer|pizza|ristorant|trattori|osteri)\b/u', $pLow)) $settore = 'Ristorazione';
            elseif (preg_match('/\b(parrucchier|barbier|estetic)\b/u', $pLow)) $settore = 'Benessere & Persona';
            elseif (preg_match('/\b(officin|meccanic|carrozz|gommist)\b/u', $pLow)) $settore = 'Automotive';
            elseif (preg_match('/\b(hotel|alberg|agriturism|b&b)\b/u', $pLow)) $settore = 'Ospitalità & Turismo';
            else $settore = ucfirst($prompt);
        }
        $zona = $params['zona'] ?? 'Italia';
        $limite = $customLimit ?: min((int) ($params['limite'] ?? 5), $this->maxResults);

        Log::info('KESTREL MassiveSearchService translated prompt', [
            'prompt' => $prompt,
            'settore' => $settore,
            'zona' => $zona,
            'limite' => $limite,
        ]);

        // Step 2: Try OverpassDiscoveryService as primary discovery source
        $extractedCompanies = app(\App\Services\OverpassDiscoveryService::class)->discover($settore, $zona, $limite, $prompt);

        // Step 3: Fallback to Yahoo Search + Ollama extraction if Overpass returns empty
        if (empty($extractedCompanies)) {
            Log::info('KESTREL MassiveSearchService Overpass returned empty, falling back to Yahoo Web Search', ['settore' => $settore, 'zona' => $zona]);

            $searchQueries = [
                "{$settore} {$zona}",
                "{$settore} {$zona} paginegialle",
            ];

            $scrapedSnippets = [];
            foreach ($searchQueries as $query) {
                $yahooSnippets = $this->searchYahoo($query);
                $scrapedSnippets = array_merge($scrapedSnippets, $yahooSnippets);
                usleep(300000); // 0.3s pause
            }

            // Apply anti-blog / anti-listicle filter in PHP on snippets/URLs
            $filteredSnippets = [];
            $blacklistedKeywords = ['blog', 'classifica', 'top ', 'migliori ', 'recensioni', 'news', 'articolo', 'guida', 'forum'];
            
            foreach ($scrapedSnippets as $snippet) {
                $lower = strtolower($snippet);
                $isBlacklisted = false;
                foreach ($blacklistedKeywords as $kw) {
                    if (str_contains($lower, $kw)) {
                        $isBlacklisted = true;
                        break;
                    }
                }
                if (!$isBlacklisted) {
                    $filteredSnippets[] = $snippet;
                }
            }

            if (!empty($filteredSnippets)) {
                $extractedCompanies = $this->extractCompaniesFromSnippets(implode("\n\n", $filteredSnippets), $settore, $zona, $limite);
            }
        }

        $createdCompanies = [];

        foreach ($extractedCompanies as $item) {
            $ragioneSociale = trim($item['ragione_sociale'] ?? '');
            if (!$ragioneSociale || strtolower($ragioneSociale) === 'null') {
                continue;
            }

            // Robust Deduplication: check normalized ragione sociale, p_iva, or sito web domain
            $pIva = $this->clean($item['p_iva'] ?? null);
            $sitoWeb = $this->clean($item['sito_web'] ?? null);

            $existsQuery = Company::query();
            $existsQuery->where(function($q) use ($ragioneSociale, $pIva, $sitoWeb) {
                $q->where('ragione_sociale', 'like', "%{$ragioneSociale}%");
                if ($pIva) {
                    $q->orWhere('p_iva', $pIva);
                }
                if ($sitoWeb) {
                    $domain = parse_url($sitoWeb, PHP_URL_HOST) ?? $sitoWeb;
                    $q->orWhere('sito_web', 'like', "%{$domain}%");
                }
            });

            if ($existsQuery->exists()) {
                continue;
            }

            $formaGiuridica = $this->clean($item['forma_giuridica'] ?? null);
            $comune = $this->clean($item['comune'] ?? null) ?? $zona;
            $telefono = $this->clean($item['telefono_centralino'] ?? ($item['telefono'] ?? null));
            $email = $this->clean($item['email'] ?? null);
            $referente = $this->clean($item['referente'] ?? null);
            $settoreVal = $this->clean($item['settore'] ?? null) ?? $settore;
            $nicchia = $this->clean($item['nicchia_merceologica'] ?? null);
            $indirizzoComp = $this->clean($item['indirizzo'] ?? null) ?? $comune;

            $riassunto = "Discovery massiva per {$settore} a {$zona}.";
            if ($sitoWeb) {
                $riassunto .= " | Sito: {$sitoWeb}";
            }

            $company = Company::create([
                'ragione_sociale' => $ragioneSociale,
                'forma_giuridica' => $formaGiuridica,
                'p_iva' => $pIva,
                'settore' => $settoreVal,
                'nicchia_merceologica' => $nicchia,
                'ateco' => 'VERIFICATO',
                'intestatario' => $referente,
                'indirizzo' => $indirizzoComp,
                'telefono_centralino' => $telefono,
                'email_generica' => $email,
                'sito_web' => $sitoWeb,
                'riassunto' => $riassunto,
            ]);

            if ($referente) {
                $parts = explode(' ', $referente, 2);
                $contact = Contact::create([
                    'nome' => $parts[0],
                    'cognome' => $parts[1] ?? 'Titolare',
                    'cellulare_diretto' => $telefono,
                    'email_personale' => $email,
                    'sorgente' => 'massive_discovery',
                ]);
                $company->contacts()->attach($contact->id, [
                    'role' => 'Titolare / Referente',
                    'is_decision_maker' => true,
                    'is_primary' => true,
                    'status' => 'active',
                ]);
            }

            // Dispatch EnrichEntityJob on Redis queue
            EnrichEntityJob::dispatch($company, false);

            $createdCompanies[] = $company;

            if (count($createdCompanies) >= $limite) {
                break;
            }
        }

        // Send Telegram batch notification ALWAYS
        $this->sendTelegramBatchNotification($prompt, $createdCompanies);

        return [
            'created_count' => count($createdCompanies),
            'companies' => $createdCompanies,
        ];
    }

    protected function translatePromptToParameters(string $prompt): array
    {
        $systemPrompt = <<<SYS
Sei un assistente di ricerca B2B. Estrai dal prompt dell'utente la zona geografica, il settore merceologico e il limite massimo di risultati (default 5, max 10).
Rispondi SOLO con un JSON esatto in minuscolo:
{"settore":"Macro settore o attività","zona":"Città o Provincia","limite":5}
SYS;

        try {
            $response = Http::timeout($this->timeout)->post("{$this->url}/api/chat", [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'format' => 'json',
                'options' => ['temperature' => 0],
                'stream' => false,
            ]);

            if ($response->successful()) {
                $content = $response->json('message.content');
                $decoded = json_decode($content, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL MassiveSearchService translatePrompt error', ['error' => $e->getMessage()]);
        }

        return ['settore' => $prompt, 'zona' => 'Rovigo', 'limite' => 5];
    }

    protected function searchYahoo(string $query): array
    {
        $snippets = [];
        try {
            $resp = Http::timeout($this->httpTimeout)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')
                ->get('https://search.yahoo.com/search', [
                    'p' => $query,
                ]);

            if ($resp->successful()) {
                $html = $resp->body();
                preg_match_all('/<a[^>]+href="(https?:\/\/[^"]+)"[^>]*>(.*?)<\/a>/s', $html, $matches);
                $urls = $matches[1] ?? [];
                $anchors = $matches[2] ?? [];

                $validUrls = [];
                foreach ($urls as $i => $url) {
                    if (str_contains($url, 'yahoo.com') || str_contains($url, 'bing.com') || str_contains($url, 'microsoft.com') || str_contains($url, 'r.search.yahoo.com')) {
                        continue;
                    }
                    $cleanAnchor = trim(strip_tags($anchors[$i] ?? ''));
                    $snippets[] = "URL: {$url}\nAnchor/Snippet: {$cleanAnchor}";
                    $validUrls[] = $url;
                    if (count($validUrls) >= 2) {
                        break;
                    }
                }

                // Download HTML of the first 2 results found on Yahoo Search
                foreach ($validUrls as $url) {
                    try {
                        $pageResp = Http::timeout($this->httpTimeout)
                            ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')
                            ->get($url);
                        if ($pageResp->successful()) {
                            $pageHtml = $pageResp->body();
                            $pageHtml = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\(script|style\)>/is', '', $pageHtml);
                            $text = trim(strip_tags($pageHtml));
                            $text = preg_replace('/\s+/', ' ', $text);
                            $snippets[] = "URL: {$url}\nHTML Content: " . substr($text, 0, 3000);
                        }
                    } catch (\Throwable $e2) {
                        // ignore page fetch error
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL MassiveSearchService Yahoo error', ['query' => $query, 'error' => $e->getMessage()]);
        }
        return $snippets;
    }

    protected function extractCompaniesFromSnippets(string $snippetsText, string $settore, string $zona, int $limite): array
    {
        $systemPrompt = <<<SYS
Sei un estrattore di dati commerciali B2B rigoroso. Analizza gli snippet web forniti e ricava SOLO le aziende reali presenti nei testi.
REGOLE RIGOROSE:
1. SCARTA tassativamente qualsiasi articolo di blog, rassegna stampa, guida, forum o classifica (es. "I migliori 10...", "Top 5...", "Le 10 aziende top...").
2. Estrai ESCLUSIVAMENTE singole aziende, negozi, studi o attività commerciali reali con sede fisica o operativa.
3. Se un link o uno snippet appartiene a una directory elenco (es. PagineGialle, TripAdvisor, Virgilio, Yelp), estrai i nomi delle singole aziende menzionate al suo interno, mai la directory stessa.
Restituisci un JSON array rigoroso con massimo {$limite} elementi:
[
  {
    "ragione_sociale": "Nome Azienda",
    "forma_giuridica": "SRL|SNC|SAS|SPA|Ditta Individuale|Altro|null",
    "p_iva": null,
    "settore": "{$settore}",
    "nicchia_merceologica": "...",
    "comune": "{$zona}",
    "telefono": "...",
    "email": "...",
    "sito_web": "...",
    "referente": "..."
  }
]
SYS;

        try {
            $response = Http::timeout($this->timeout)->post("{$this->url}/api/chat", [
                'model' => $this->model,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => "Testo e snippet web raccolti:\n" . substr($snippetsText, 0, 12000)],
                ],
                'format' => 'json',
                'options' => ['temperature' => 0],
                'stream' => false,
            ]);

            if ($response->successful()) {
                $content = $response->json('message.content');
                $decoded = json_decode($content, true);
                if (is_array($decoded)) {
                    return isset($decoded[0]) ? $decoded : ($decoded['companies'] ?? []);
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL MassiveSearchService extract error', ['error' => $e->getMessage()]);
        }

        return [];
    }

    protected function sendTelegramBatchNotification(string $prompt, array $companies): void
    {
        $token = config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $chatId = config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));
        if (!$token || !$chatId) return;

        $count = count($companies);
        $msg = "🔍 Ricerca Massiva Completata\n📌 Query: \"{$prompt}\"\n\n";

        if ($count > 0) {
            $msg .= "✅ Aziende trovate ({$count}):\n";
            foreach ($companies as $comp) {
                $loc = $comp->indirizzo ? " ({$comp->indirizzo})" : "";
                $msg .= "• {$comp->ragione_sociale}{$loc}\n";
            }
            $msg .= "\n🎯 Da approfondire e approvare sul Pannello di Controllo.";
        } else {
            $msg .= "⚠️ Nessuna nuova azienda trovata per questa query.";
        }

        try {
            $url = sprintf('https://%s/bot%s/sendMessage', 'api.telegram.org', $token);
            Http::timeout(15)->post($url, ['chat_id' => $chatId, 'text' => $msg]);
        } catch (\Throwable $e) {
            Log::error('KESTREL Telegram batch notification error', ['error' => $e->getMessage()]);
        }
    }
    protected function clean($val): ?string
    {
        if (!is_scalar($val)) return null;
        $s = trim((string) $val);
        return ($s === '' || strtolower($s) === 'null') ? null : $s;
    }
}
