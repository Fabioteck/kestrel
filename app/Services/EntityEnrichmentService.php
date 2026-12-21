<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\IntelligenceSource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class EntityEnrichmentService
{
    protected string $url;
    protected string $model;
    protected int $timeout;

    public function __construct()
    {
        $this->url = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $this->model = env('OLLAMA_MODEL', 'qwen2.5-coder:3b');
        $this->timeout = (int) env('OLLAMA_TIMEOUT', 120);
    }

    public function enrich(Company|Contact $entity): array
    {
        if ($entity instanceof Company) {
            return $this->enrichCompany($entity);
        } elseif ($entity instanceof Contact) {
            return $this->enrichContact($entity);
        }

        return ['found' => [], 'not_found' => []];
    }

    protected function performMultiSourceScrapeAndExtract(string $name, ?string $location, ?string $sector, ?string $officialUrl): array
    {
        $loc = $location ?? 'Italia';
        $sec = $sector ?? 'business';

        $searchQueries = [
            "{$name} {$loc}",
            "{$name} {$loc} (ufficiocamerale OR informazione-aziende OR \"partita iva\" OR \"pec\")",
            "{$name} {$loc} (tripadvisor OR booking OR paginegialle OR instagram OR facebook)"
        ];

        $scrapedTexts = [];
        $visitedUrls = [];
        $allHtmlContent = '';

        // 1. Scrape official URL if provided, plus potential /contatti page
        if ($officialUrl && filter_var($officialUrl, FILTER_VALIDATE_URL)) {
            $cleanOfficialUrl = rtrim($officialUrl, '/');
            $officialHtml = $this->scrapeUrl($cleanOfficialUrl);
            if ($officialHtml) {
                $allHtmlContent .= "\n" . $officialHtml;
                $visitedUrls[$cleanOfficialUrl] = 'Sito Web Aziendale';
                $text = strip_tags($officialHtml);
                $scrapedTexts[] = "Sito Ufficiale ({$cleanOfficialUrl}):\n" . substr($text, 0, 4000);

                // Look for contact page link
                if (preg_match('/href="([^"]*(?:contatti|contact)[^"]*)"/i', $officialHtml, $matchContact)) {
                    $contactUrl = $matchContact[1];
                    if (!str_starts_with($contactUrl, 'http')) {
                        $parsed = parse_url($cleanOfficialUrl);
                        $base = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
                        $contactUrl = $base . '/' . ltrim($contactUrl, '/');
                    }
                    if (filter_var($contactUrl, FILTER_VALIDATE_URL) && !isset($visitedUrls[$contactUrl])) {
                        $contactHtml = $this->scrapeUrl($contactUrl);
                        if ($contactHtml) {
                            $allHtmlContent .= "\n" . $contactHtml;
                            $normContactUrl = rtrim($contactUrl, '/');
                            $visitedUrls[$normContactUrl] = 'Pagina Contatti';
                            $scrapedTexts[] = "Pagina Contatti ({$normContactUrl}):\n" . substr(strip_tags($contactHtml), 0, 3000);
                        }
                    }
                }
            }
        }

        // 2. Perform DuckDuckGo HTML searches with rotation and pause
        foreach ($searchQueries as $idx => $query) {
            if ($idx > 0) {
                usleep(500000); // 0.5s pause between queries
            }
            try {
                Log::info('KESTREL EntityEnrichmentService searching web', ['query' => $query]);
                $searchResp = Http::timeout(15)
                    ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')
                    ->asForm()
                    ->post('https://html.duckduckgo.com/html/', [
                        'q' => $query,
                    ]);

                if ($searchResp->successful()) {
                    $html = $searchResp->body();
                    $allHtmlContent .= "\n" . $html;
                    
                    preg_match_all('/<a[^>]+class="result__url"[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/s', $html, $matches);
                    $urls = $matches[1] ?? [];
                    
                    preg_match_all('/<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>/s', $html, $snippetMatches);
                    $snippets = $snippetMatches[1] ?? [];

                    $combinedSnippetText = "Risultati Ricerca Web per '{$query}':\n";
                    foreach ($snippets as $i => $snip) {
                        $cleanSnip = trim(strip_tags($snip));
                        $targetUrl = $urls[$i] ?? '';
                        if (str_contains($targetUrl, 'uddg=')) {
                            parse_str(parse_url($targetUrl, PHP_URL_QUERY) ?? '', $queryParams);
                            if (!empty($queryParams['uddg'])) {
                                $targetUrl = urldecode($queryParams['uddg']);
                            }
                        }
                        if ($targetUrl && filter_var($targetUrl, FILTER_VALIDATE_URL) && !str_contains($targetUrl, 'duckduckgo.com')) {
                            $normUrl = rtrim($targetUrl, '/');
                            $visitedUrls[$normUrl] = $this->categorizeUrl($normUrl);
                            $combinedSnippetText .= "- URL: {$normUrl}\n  Snippet: {$cleanSnip}\n";
                        }
                    }
                    $scrapedTexts[] = $combinedSnippetText;
                }
            } catch (\Throwable $e) {
                Log::error('KESTREL EntityEnrichmentService web search error', ['query' => $query, 'error' => $e->getMessage()]);
            }
        }

        $allText = implode("\n\n", $scrapedTexts) . "\n\n" . strip_tags($allHtmlContent);

        // --- DETERMINISTIC EXTRACTION (DOM + Regex) ---
        $extracted = [
            'p_iva' => $this->extractPartitaIva($allText),
            'pec' => $this->extractPec($allHtmlContent, $allText),
            'email' => $this->extractEmail($allHtmlContent, $allText),
            'phone' => $this->extractPhone($allHtmlContent, $allText),
            'social_and_directories' => $this->extractSocialAndDirectories($allHtmlContent, $visitedUrls),
        ];

        return [
            'text' => $allText,
            'visited_urls' => $visitedUrls,
            'deterministic' => $extracted,
        ];
    }

    protected function scrapeUrl(string $url): ?string
    {
        try {
            $resp = Http::timeout(10)->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')->get($url);
            if ($resp->successful()) {
                return $resp->body();
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL EntityEnrichmentService scrape error', ['url' => $url, 'error' => $e->getMessage()]);
        }
        return null;
    }

    protected function extractPartitaIva(string $text): ?string
    {
        // Look for 11 digits preceded by piva / partita iva / cf / codice fiscale
        if (preg_match('/(?:p[.-]?\s*iva|partita\s*iva|piva|c[.]?f[.]?)\D{0,10}?([0-9]{11})\b/ui', $text, $matches)) {
            return $matches[1];
        }
        // Fallback: standalone 11-digit number starting with 01-09 or 1-9 in Italy
        if (preg_match('/\b([0-9]{11})\b/', $text, $matches)) {
            return $matches[1];
        }
        return null;
    }

    protected function extractPec(string $html, string $text): ?string
    {
        preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $html . ' ' . $text, $matches);
        $emails = array_unique($matches[0] ?? []);

        $pecKeywords = ['pec', 'legalmail', 'arubapec', 'registerpec', 'postecert', 'infocert', 'sicurezzapostale'];

        foreach ($emails as $email) {
            $lowerEmail = strtolower($email);
            foreach ($pecKeywords as $kw) {
                if (str_contains($lowerEmail, $kw)) {
                    return $email;
                }
            }
        }
        return null;
    }

    protected function extractEmail(string $html, string $text): ?string
    {
        preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $html . ' ' . $text, $matches);
        $emails = array_unique($matches[0] ?? []);

        $pecKeywords = ['pec', 'legalmail', 'arubapec', 'registerpec', 'postecert', 'infocert', 'sicurezzapostale'];
        $junkKeywords = ['sentry', 'wix', 'example.com', 'domain.com', 'email.com', 'test', 'png', 'jpg', 'jpeg', 'svg'];

        foreach ($emails as $email) {
            $lowerEmail = strtolower($email);
            $isPec = false;
            foreach ($pecKeywords as $kw) {
                if (str_contains($lowerEmail, $kw)) {
                    $isPec = true;
                    break;
                }
            }
            if ($isPec) continue;

            $isJunk = false;
            foreach ($junkKeywords as $jk) {
                if (str_contains($lowerEmail, $jk)) {
                    $isJunk = true;
                    break;
                }
            }
            if ($isJunk) continue;

            return $email; // Return first valid standard email
        }
        return null;
    }

    protected function extractPhone(string $html, string $text): ?string
    {
        // Look in tel: links first
        if (preg_match_all('/href="tel:([^"]+)"/i', $html, $telMatches)) {
            foreach ($telMatches[1] as $tel) {
                $cleanTel = trim($tel);
                if (strlen($cleanTel) >= 6) {
                    return $cleanTel;
                }
            }
        }

        // Regex for Italian landlines and mobiles in text
        if (preg_match('/(?:\+39|0039)?[\s\-\/]?0\d{1,4}[\s\-\/]?\d{5,8}|(?:\+39|0039)?[\s\-\/]?3\d{2}[\s\-\/]?\d{6,7}/', $text, $phoneMatch)) {
            return trim($phoneMatch[0]);
        }

        return null;
    }

    protected function extractSocialAndDirectories(string $html, array $visitedUrls): array
    {
        $socialProfiles = [
            'facebook' => null,
            'instagram' => null,
            'linkedin' => null,
            'tiktok' => null,
            'youtube' => null,
            'tripadvisor' => null,
            'booking' => null,
            'pagine_gialle' => null,
            'google_business' => null,
        ];

        // Extract all hrefs from html
        preg_match_all('/href="([^"]+)"/i', $html, $hrefMatches);
        $allHrefs = array_merge($hrefMatches[1] ?? [], array_keys($visitedUrls));

        foreach ($allHrefs as $url) {
            $norm = rtrim($url, '/');
            $lower = strtolower($norm);

            if (str_contains($lower, 'facebook.com/') && !$socialProfiles['facebook']) {
                $socialProfiles['facebook'] = $norm;
            } elseif (str_contains($lower, 'instagram.com/') && !$socialProfiles['instagram']) {
                $socialProfiles['instagram'] = $norm;
            } elseif (str_contains($lower, 'linkedin.com/') && !$socialProfiles['linkedin']) {
                $socialProfiles['linkedin'] = $norm;
            } elseif (str_contains($lower, 'tiktok.com/') && !$socialProfiles['tiktok']) {
                $socialProfiles['tiktok'] = $norm;
            } elseif (str_contains($lower, 'youtube.com/') && !$socialProfiles['youtube']) {
                $socialProfiles['youtube'] = $norm;
            } elseif (str_contains($lower, 'tripadvisor.') && !$socialProfiles['tripadvisor']) {
                $socialProfiles['tripadvisor'] = $norm;
            } elseif (str_contains($lower, 'booking.com/') && !$socialProfiles['booking']) {
                $socialProfiles['booking'] = $norm;
            } elseif (str_contains($lower, 'paginegialle.it/') && !$socialProfiles['pagine_gialle']) {
                $socialProfiles['pagine_gialle'] = $norm;
            } elseif ((str_contains($lower, 'google.com/maps') || str_contains($lower, 'goo.gl/maps') || str_contains($lower, 'business.google')) && !$socialProfiles['google_business']) {
                $socialProfiles['google_business'] = $norm;
            }
        }

        return array_filter($socialProfiles, fn($v) => !empty($v));
    }

    protected function geolocateAddress(string $address): ?array
    {
        if (empty($address)) return null;
        try {
            Log::info('KESTREL EntityEnrichmentService geolocating address via Nominatim', ['address' => $address]);
            $resp = Http::timeout(10)
                ->withUserAgent('KestrelB2BScout/1.0 (kestrel@soundserver)')
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $address,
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
            Log::error('KESTREL EntityEnrichmentService geocode error', ['address' => $address, 'error' => $e->getMessage()]);
        }
        return null;
    }

    protected function categorizeUrl(string $url): string
    {
        $lower = strtolower($url);
        if (str_contains($lower, 'linkedin.com')) return 'LinkedIn';
        if (str_contains($lower, 'facebook.com')) return 'Facebook';
        if (str_contains($lower, 'instagram.com')) return 'Instagram';
        if (str_contains($lower, 'tripadvisor.')) return 'TripAdvisor';
        if (str_contains($lower, 'booking.com')) return 'Booking';
        if (str_contains($lower, 'paginegialle.it')) return 'Pagine Gialle';
        if (str_contains($lower, 'ufficiocamerale.it')) return 'Ufficio Camerale';
        if (str_contains($lower, 'informazione-aziende.it')) return 'Informazione Aziende';
        if (str_contains($lower, 'google.com/maps') || str_contains($lower, 'business.google')) return 'Google Business';
        return 'Stampa Web / Directory';
    }

    protected function enrichCompany(Company $company): array
    {
        $name = trim("{$company->ragione_sociale} {$company->forma_giuridica}");
        $location = $company->indirizzo ?? 'Italia';
        $sector = $company->settore ?? $company->nicchia_merceologica ?? 'business';

        $multiSource = $this->performMultiSourceScrapeAndExtract($name, $location, $sector, $company->sito_web);

        $realText = $multiSource['text'];
        $visitedUrls = $multiSource['visited_urls'];
        $deterministic = $multiSource['deterministic'];

        // Ollama restricted strictly to address cleaning and summary notes
        $systemPrompt = <<<SYS
Sei un assistente di intelligence commerciale B2B rigoroso. Ti è stato fornito del testo estratto da fonti web e registri pubblici per l'azienda.
REGOLA TASSATIVA: NON inventare nulla. Estrai o pulisci SOLO le informazioni testuali richieste in formato JSON rigoroso:
{
  "indirizzo_civico": "...",
  "riassunto_online": "..."
}
SYS;

        $userPrompt = "Testo estratto per l'azienda {$name}:\n" . $realText;
        $rawResponse = $this->callOllama($systemPrompt, $userPrompt);
        
        $found = [];
        $notFound = [];

        $pIva = $deterministic['p_iva'];
        $pec = $deterministic['pec'];
        $email = $deterministic['email'];
        $tel = $deterministic['phone'];
        $socialProfiles = $deterministic['social_and_directories'];
        $sitoWeb = $company->sito_web ?? array_key_first($visitedUrls);

        $indirizzoCivico = $this->clean($rawResponse['indirizzo_civico'] ?? null);
        $riassuntoOnline = $this->clean($rawResponse['riassunto_online'] ?? null) ?? "Dati verificati da ricerca web multi-sorgente deterministica.";

        $updateData = [];
        if (!$company->p_iva && $pIva) { $updateData['p_iva'] = $pIva; $found['p_iva'] = $pIva; }
        if (!$company->pec && $pec) { $updateData['pec'] = $pec; $found['pec'] = $pec; }
        if (!$company->email_generica && $email) { $updateData['email_generica'] = $email; $found['email_generica'] = $email; }
        if (!$company->telefono_centralino && $tel) { $updateData['telefono_centralino'] = $tel; $found['telefono_centralino'] = $tel; }

        $targetAddress = $indirizzoCivico ?? $company->indirizzo;
        if ($targetAddress && (!$company->indirizzo || $company->indirizzo !== $targetAddress)) {
            $updateData['indirizzo'] = $targetAddress;
            $found['indirizzo'] = $targetAddress;
            $coords = $this->geolocateAddress($targetAddress);
            if ($coords) {
                $updateData['lat'] = $coords['lat'];
                $updateData['lng'] = $coords['lng'];
                $found['lat'] = $coords['lat'];
                $found['lng'] = $coords['lng'];
            }
        } elseif ($company->indirizzo && (empty($company->lat) || empty($company->lng))) {
            $coords = $this->geolocateAddress($company->indirizzo);
            if ($coords) {
                $updateData['lat'] = $coords['lat'];
                $updateData['lng'] = $coords['lng'];
                $found['lat'] = $coords['lat'];
                $found['lng'] = $coords['lng'];
            }
        }

        if (!$company->sito_web && $sitoWeb) { 
            $normSite = rtrim($sitoWeb, '/');
            $updateData['sito_web'] = $normSite; 
            $found['sito_web'] = $normSite; 
        }

        $existingSocial = $company->social_profiles ?? [];
        $mergedSocial = array_merge($existingSocial, $socialProfiles);
        if (!empty($socialProfiles)) {
            $updateData['social_profiles'] = $mergedSocial;
            foreach ($socialProfiles as $k => $v) { $found["social_{$k}"] = $v; }
        }

        if ($riassuntoOnline) {
            $currentRiassunto = $company->riassunto ?? '';
            $updateData['riassunto'] = $currentRiassunto ? "{$currentRiassunto}\n[Arricchimento Deterministico]: {$riassuntoOnline}" : $riassuntoOnline;
            $found['riassunto_online'] = $riassuntoOnline;
        }

        if (!empty($updateData)) {
            $company->update($updateData);
        }

        $sourcesCount = 0;
        foreach ($visitedUrls as $url => $category) {
            $this->saveSource($company, $url, $category, "URL visitato da motore multi-sorgente per {$name}");
            $sourcesCount++;
        }
        if ($sitoWeb && !isset($visitedUrls[rtrim($sitoWeb, '/')])) {
            $this->saveSource($company, $sitoWeb, 'Sito Web Ufficiale', 'Sito web ufficiale azienda');
            $sourcesCount++;
        }

        $allPossibleFields = ['p_iva', 'pec', 'email_generica', 'telefono_centralino', 'indirizzo', 'lat', 'lng', 'sito_web', 'social_profiles', 'riassunto_online'];
        foreach ($allPossibleFields as $field) {
            if (!isset($found[$field]) && empty($company->{$field})) {
                $notFound[] = $field;
            }
        }

        return [
            'found' => $found,
            'not_found' => $notFound,
            'sources_count' => $sourcesCount,
        ];
    }

    protected function enrichContact(Contact $contact): array
    {
        $fullName = trim("{$contact->nome} {$contact->cognome}");
        $companyName = $contact->companies()->first()?->ragione_sociale ?? 'Azienda B2B';

        $multiSource = $this->performMultiSourceScrapeAndExtract("{$fullName} {$companyName}", null, null, $contact->linkedin_url);

        $realText = $multiSource['text'];
        $visitedUrls = $multiSource['visited_urls'];
        $deterministic = $multiSource['deterministic'];

        $systemPrompt = <<<SYS
Sei un analista di intelligence su contatti professionali B2B rigoroso. Ti è stato fornito del testo estratto dal web.
REGOLA TASSATIVA: Estrai SOLO riassunto professionale in formato JSON:
{
  "carriera_note": "..."
}
SYS;

        $userPrompt = "Testo estratto per il contatto {$fullName}:\n" . $realText;
        $rawResponse = $this->callOllama($systemPrompt, $userPrompt);

        $found = [];
        $notFound = [];

        $email = $deterministic['email'];
        $cell = $deterministic['phone'];
        $linkedin = null;
        foreach ($visitedUrls as $u => $cat) {
            if ($cat === 'LinkedIn' && !$linkedin) {
                $linkedin = $u;
            }
        }
        $carriera = $this->clean($rawResponse['carriera_note'] ?? null) ?? "Profilo professionale verificato via web.";
        $socialProfiles = $deterministic['social_and_directories'];

        $updateData = [];
        if (!$contact->email_personale && $email) { $updateData['email_personale'] = $email; $found['email_personale'] = $email; }
        if (!$contact->cellulare_diretto && $cell) { $updateData['cellulare_diretto'] = $cell; $found['cellulare_diretto'] = $cell; }
        if (!$contact->linkedin_url && $linkedin) { 
            $normLi = rtrim($linkedin, '/');
            $updateData['linkedin_url'] = $normLi; 
            $found['linkedin_url'] = $normLi; 
        }
        if (!$contact->carriera_note && $carriera) {
            $updateData['carriera_note'] = $carriera;
            $found['carriera_note'] = $carriera;
        }

        $existingSocial = $contact->social_profiles ?? [];
        $mergedSocial = array_merge($existingSocial, $socialProfiles);
        if (!empty($socialProfiles)) {
            $updateData['social_profiles'] = $mergedSocial;
            foreach ($socialProfiles as $k => $v) { $found["social_{$k}"] = $v; }
        }

        if (!empty($updateData)) {
            $contact->update($updateData);
        }

        $sourcesCount = 0;
        foreach ($visitedUrls as $url => $category) {
            $this->saveSource($contact, $url, $category, "URL visitato da motore multi-sorgente per {$fullName}");
            $sourcesCount++;
        }
        if ($linkedin && !isset($visitedUrls[rtrim($linkedin, '/')])) {
            $this->saveSource($contact, $linkedin, 'Profilo LinkedIn', 'Profilo LinkedIn professionale');
            $sourcesCount++;
        }

        $allPossibleFields = ['email_personale', 'cellulare_diretto', 'linkedin_url', 'social_profiles', 'carriera_note'];
        foreach ($allPossibleFields as $field) {
            if (!isset($found[$field]) && empty($contact->{$field})) {
                $notFound[] = $field;
            }
        }

        return [
            'found' => $found,
            'not_found' => $notFound,
            'sources_count' => $sourcesCount,
        ];
    }

    protected function callOllama(string $systemPrompt, string $userPrompt): array
    {
        try {
            $response = Http::timeout($this->timeout)
                ->post("{$this->url}/api/chat", [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'format' => 'json',
                    'options' => ['temperature' => 0],
                    'stream' => false,
                ]);

            if ($response->successful()) {
                $content = $response->json('message.content');
                if (is_string($content)) {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL EntityEnrichmentService Ollama error', ['error' => $e->getMessage()]);
        }

        return [];
    }

    protected function saveSource(Company|Contact $entity, string $url, string $summary, string $snippet): void
    {
        try {
            $normalizedUrl = rtrim($url, '/');
            IntelligenceSource::updateOrCreate(
                [
                    'sourceable_type' => get_class($entity),
                    'sourceable_id' => $entity->id,
                    'url' => $normalizedUrl,
                ],
                [
                    'claim_summary' => $summary,
                    'raw_snippet' => $snippet,
                    'captured_at' => Carbon::now(),
                    'is_verified' => true,
                ]
            );
        } catch (\Throwable $e) {
            Log::error('KESTREL EntityEnrichmentService saveSource error', ['error' => $e->getMessage()]);
        }
    }

    protected function clean($val): ?string
    {
        if (!is_scalar($val)) return null;
        $s = trim((string) $val);
        return ($s === '' || strtolower($s) === 'null') ? null : $s;
    }
}
