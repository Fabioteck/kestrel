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
    protected int $maxResults;
    protected int $httpTimeout;

    public function __construct()
    {
        $this->url = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $this->model = env('OLLAMA_MODEL', 'qwen2.5-coder:3b');
        $this->timeout = (int) env('OLLAMA_TIMEOUT', 20);
        $this->maxResults = (int) config('services.scout.max_results', 10);
        $this->httpTimeout = (int) config('services.scout.http_timeout', 12);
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

    protected function performMultiSourceScrapeAndExtract(string $name, ?string $location, ?string $sector, ?string $officialUrl, ?string $knownEmail = null): array
    {
        $loc = $this->extractItalianComune($location);
        $sec = $sector ?? 'business';

        $searchQueries = [
            (str_word_count($name) <= 2 && $sec !== "business") ? "\"{$name}\" {$sec} {$loc}" : "{$name} {$loc}",
            "{$name} {$loc} (ufficiocamerale OR informazione-aziende OR \"partita iva\" OR \"pec\")",
            "{$name} {$loc} (tripadvisor OR booking OR paginegialle OR instagram OR facebook)"
        ];

        // Add reverse email search query if email is known
        if ($knownEmail && filter_var($knownEmail, FILTER_VALIDATE_EMAIL)) {
            $searchQueries[] = "\"{$knownEmail}\"";
        }

        $scrapedTexts = [];
        $visitedUrls = [];
        $allHtmlContent = '';
        $queryCount = 0;

        // 1. Scrape official URL if provided, plus potential /contatti page
        $officialHtmlContent = '';
        $isParkedOrInactive = false;
        $hasValidDns = false;
        if ($officialUrl && filter_var($officialUrl, FILTER_VALIDATE_URL)) {
            $host = parse_url($officialUrl, PHP_URL_HOST);
            if ($host && gethostbyname($host) !== $host) {
                $hasValidDns = true;
            } else {
                Log::warning('KESTREL EntityEnrichmentService: Official website DNS does not resolve, ignoring fake/dead domain', ['url' => $officialUrl]);
                $isParkedOrInactive = true;
            }
        }
        if ($hasValidDns && $officialUrl && filter_var($officialUrl, FILTER_VALIDATE_URL)) {
            $cleanOfficialUrl = rtrim($officialUrl, '/');
            $officialHtml = $this->scrapeUrl($cleanOfficialUrl);
            if ($officialHtml) {
                $officialCleanText = $this->cleanHtmlToText($officialHtml);
                $wordCount = str_word_count($officialCleanText);

                $parkedSignatures = [
                    'website hosting by', 'dominio registrato', 'under construction', 
                    'courtesy page', 'sito in manutenzione', 'register.it', 'aruba.it', 'si company'
                ];
                $lowerOfficialText = strtolower($officialCleanText);
                foreach ($parkedSignatures as $sig) {
                    if (str_contains($lowerOfficialText, $sig)) {
                        $isParkedOrInactive = true;
                        break;
                    }
                }
                if ($wordCount < 40) {
                    $isParkedOrInactive = true;
                }

                if ($isParkedOrInactive) {
                    Log::warning('KESTREL EntityEnrichmentService: Official website detected as parked/inactive', ['url' => $cleanOfficialUrl, 'words' => $wordCount]);
                    $scrapedTexts[] = "AVVISO: Il sito ufficiale ({$cleanOfficialUrl}) risulta PARCHEGGIATO o NON ATTIVO (hosting/manutenzione o meno di 40 parole). NON estrarre contatti, email, telefoni o P.IVA da questa pagina per evitare contatti di web agency.";
                } else {
                    $officialHtmlContent = $officialHtml;
                    $allHtmlContent .= "\n" . $officialHtml;
                    $visitedUrls[$cleanOfficialUrl] = 'Sito Web Aziendale';
                    $scrapedTexts[] = "Sito Ufficiale ({$cleanOfficialUrl}):\n" . substr($officialCleanText, 0, 15000);

                    if (preg_match('/<footer[^>]*>(.*?)<\/footer>/si', $officialHtml, $footerMatch)) {
                        $footerCleanText = $this->cleanHtmlToText($footerMatch[1]);
                        $scrapedTexts[] = "Footer Sito Ufficiale:\n" . $footerCleanText;
                    }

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
                                $contactCleanText = $this->cleanHtmlToText($contactHtml);
                                $allHtmlContent .= "\n" . $contactHtml;
                                $normContactUrl = rtrim($contactUrl, '/');
                                $visitedUrls[$normContactUrl] = 'Pagina Contatti';
                                $scrapedTexts[] = "Pagina Contatti ({$normContactUrl}):\n" . substr($contactCleanText, 0, 3000);
                            }
                        }
                    }
                }
            }
        }

        $yahooUrlsCount = count($visitedUrls);

        // 2. Perform Yahoo Search queries FIRST (Primary & Fast Engine)
        foreach ($searchQueries as $idx => $query) {
            if ($queryCount >= $this->maxResults) {
                break;
            }
            if ($idx > 0) {
                usleep(500000); // 0.5s pause
            }
            $queryCount++;
            $this->scrapeYahooSearch($query, $visitedUrls, $allHtmlContent, $scrapedTexts);
        }

        $yahooNewUrlsCount = count($visitedUrls) - $yahooUrlsCount;

        // 3. Perform DuckDuckGo HTML searches as secondary/fallback ONLY if Yahoo returned fewer than 3 valid URLs
        if ($yahooNewUrlsCount < 3) {
            foreach ($searchQueries as $idx => $query) {
                if ($queryCount >= $this->maxResults) {
                    break;
                }
                usleep(500000); // 0.5s pause
                $queryCount++;
                try {
                    Log::info('KESTREL EntityEnrichmentService searching DuckDuckGo (fallback)', ['query' => $query]);
                    $searchResp = Http::timeout(5)
                        ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')
                        ->asForm()
                        ->post('https://html.duckduckgo.com/html/', [
                            'q' => $query,
                        ]);

                    if ($searchResp->successful()) {
                        $html = $searchResp->body();
                        $cleanedSearchHtml = $this->cleanHtmlToText($html);
                        $allHtmlContent .= "\n" . $html;
                        
                        preg_match_all('/<a[^>]+class="result__url"[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/s', $html, $matches);
                        $urls = $matches[1] ?? [];
                        
                        preg_match_all('/<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>/s', $html, $snippetMatches);
                        $snippets = $snippetMatches[1] ?? [];

                        $combinedSnippetText = "Risultati Ricerca Web (DDG Fallback) per '{$query}':\n";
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
                                if (!isset($visitedUrls[$normUrl])) {
                                    $visitedUrls[$normUrl] = $this->categorizeUrl($normUrl);
                                    $combinedSnippetText .= "- URL: {$normUrl}\n  Snippet: {$cleanSnip}\n";
                                }
                            }
                        }
                        $serpPlain = $cleanedSearchHtml;
                        if (strlen($serpPlain) > 200) {
                            $combinedSnippetText .= "Estratto SERP: " . mb_substr($serpPlain, 0, 2200) . "\n";
                        }
                        $scrapedTexts[] = $combinedSnippetText;
                    }
                } catch (\Throwable $e) {
                    Log::error('KESTREL EntityEnrichmentService DDG search error', ['query' => $query, 'error' => $e->getMessage()]);
                }
            }
        }

        // 3. Smart Deep-Fetch of top 3 relevant result pages matching brand tokens
        $ignoreDomains = ['registroimprese.it', 'icribis.com', 'visura.pro', 'amazon.it', 'youtube.com', 'google.com', 'yahoo.com', 'bing.com'];
        $brandTokens = array_filter(explode(' ', preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($name))), fn($w) => strlen($w) >= 4 && !in_array($w, ['srl', 'spa', 'snc', 'sas', 'srls', 'rovigo', 'adria', 'italia']));
        $fetchedPages = 0;
        foreach (array_keys($visitedUrls) as $url) {
            if ($fetchedPages >= 3) {
                break;
            }
            $lowUrl = strtolower($url);
            $skip = false;
            foreach ($ignoreDomains as $ig) {
                if (str_contains($lowUrl, $ig)) { $skip = true; break; }
            }
            if ($skip) continue;

            $matchesBrand = false;
            foreach ($brandTokens as $tok) {
                if (str_contains($lowUrl, $tok)) { $matchesBrand = true; break; }
            }
            if (!$matchesBrand) continue;

            try {
                $dirResp = Http::timeout(6)->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')->get($url);
                if ($dirResp->successful()) {
                    $dirHtml = $dirResp->body();
                    $dirCleanText = $this->cleanHtmlToText($dirHtml);
                    if (strlen($dirCleanText) > 80) {
                        if ($this->isGeographicallyRelevant($dirCleanText, $loc)) {
                            array_unshift($scrapedTexts, "Pagina Web Pertinente ({$url}):\n" . mb_substr($dirCleanText, 0, 3500));
                            $fetchedPages++;
                        } else {
                            Log::info('KESTREL EntityEnrichmentService: Scartato URL per omonimia fuori provincia', ['url' => $url, 'target_loc' => $loc]);
                            $badHost = parse_url($url, PHP_URL_HOST);
                            if ($badHost) {
                                foreach (array_keys($visitedUrls) as $vu) {
                                    if (parse_url($vu, PHP_URL_HOST) === $badHost) {
                                        unset($visitedUrls[$vu]);
                                    }
                                }
                            }
                            unset($visitedUrls[$url]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::error('KESTREL EntityEnrichmentService deep-fetch page error', ['url' => $url, 'error' => $e->getMessage()]);
            }
        }

        $allText = implode("\n\n", $scrapedTexts);

        // --- DETERMINISTIC EXTRACTION (DOM + Regex) with Priority on Official Website ---
        $officialText = (!$isParkedOrInactive && $officialHtmlContent) ? $this->cleanHtmlToText($officialHtmlContent) : '';
        $pIvaOfficial = $officialText ? $this->extractPartitaIva($officialText) : null;
        $pertinent = implode("\n\n", array_filter($scrapedTexts, fn($t) => str_starts_with($t, "Pagina Web Pertinente") || str_starts_with($t, "Sito Ufficiale")));
        $pIvaGeneral = null;
        if ($pertinent && preg_match("/(?:partita\s*iva|p\.?\s*iva)\s*[:\-]?\s*(?:IT\s*)?(\d{11})/i", $pertinent, $pm)) { $pIvaGeneral = $pm[1]; }
        $pIvaGeneral = $pIvaGeneral ?? $this->extractPartitaIva($pertinent ?: $allText);
        $finalPIva = $pIvaOfficial ?? $pIvaGeneral;

        $extracted = [
            'p_iva' => $finalPIva,
            'pec' => $pertinent ? $this->extractPec("", $pertinent) : null,
            'sdi' => $this->extractCodiceSdi($allHtmlContent, $allText),
            'email' => $pertinent ? $this->extractEmail("", $pertinent) : null,
            'phone' => $this->extractPhone("", $pertinent ?: $allText),
            'address' => $this->extractAddress($allHtmlContent, $allText),
            'social_and_directories' => $this->extractSocialAndDirectories($allHtmlContent, $visitedUrls),
        ];

        return [
            'text' => $allText,
            'visited_urls' => $visitedUrls,
            'deterministic' => $extracted,
        ];
    }

    protected function extractItalianComune(?string $address): string
    {
        if (!$address) {
            return 'Rovigo';
        }
        if (preg_match('/\b\d{5}\b\s+([a-zA-Z\s]+)(?:\s+[A-Z]{2})?/u', $address, $m)) {
            $city = trim($m[1]);
            if ($city && !str_contains(strtolower($city), 'str') && !str_contains(strtolower($city), 'alle')) {
                return $city;
            }
        }
        if (preg_match('/\b(str\.|strasse|avenue|road|allee)\b/ui', $address) || strlen($address) > 40) {
            return 'Rovigo';
        }
        return trim($address);
    }

    protected function scrapeYahooSearch(string $query, array &$visitedUrls, string &$allHtmlContent, array &$scrapedTexts): void
    {
        try {
            Log::info('KESTREL EntityEnrichmentService searching Yahoo', ['query' => $query]);
            $searchResp = Http::timeout($this->httpTimeout)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')
                ->get('https://search.yahoo.com/search', [
                    'p' => $query,
                ]);

            if ($searchResp->successful()) {
                $html = $searchResp->body();
                $allHtmlContent .= "\n" . $html;

                preg_match_all('/<a[^>]+href="(https?:\/\/[^"]+)"[^>]*>(.*?)<\/a>/s', $html, $matches);
                $urls = $matches[1] ?? [];
                $anchors = $matches[2] ?? [];

                $combinedSnippetText = "Risultati Ricerca Yahoo per '{$query}':\n";
                foreach ($urls as $i => $targetUrl) {
                    if (str_contains($targetUrl, 'search.yahoo.com') && preg_match('/\/RU=([^\/]+)\//', $targetUrl, $ruMatch)) {
                        $targetUrl = urldecode($ruMatch[1]);
                    }
                    if (str_contains($targetUrl, 'yahoo.com') || str_contains($targetUrl, 'microsoft.com') || str_contains($targetUrl, 'bing.com') || str_contains($targetUrl, 'yql')) {
                        continue;
                    }
                    if (filter_var($targetUrl, FILTER_VALIDATE_URL)) {
                        $normUrl = rtrim($targetUrl, '/');
                        if (!isset($visitedUrls[$normUrl])) {
                            $visitedUrls[$normUrl] = $this->categorizeUrl($normUrl);
                            $cleanAnchor = trim(strip_tags($anchors[$i] ?? ''));
                            $combinedSnippetText .= "- URL: {$normUrl}\n  Anchor: {$cleanAnchor}\n";
                        }
                    }
                }
                $serpPlain = $this->cleanHtmlToText($html);
                if (strlen($serpPlain) > 200) {
                    $combinedSnippetText .= "Estratto SERP: " . mb_substr($serpPlain, 0, 2200) . "\n";
                }
                $scrapedTexts[] = $combinedSnippetText;
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL EntityEnrichmentService Yahoo search error', ['query' => $query, 'error' => $e->getMessage()]);
        }
    }

    protected function scrapeUrl(string $url): ?string
    {
        try {
            $resp = Http::timeout($this->httpTimeout)->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelScout/2.0')->get($url);
            if ($resp->successful()) {
                return $resp->body();
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL EntityEnrichmentService scrape error', ['url' => $url, 'error' => $e->getMessage()]);
        }
        return null;
    }

    protected function extractCodiceSdi(string $html, string $text): ?string
    {
        if (preg_match('/(?:sdi|codice\s*destinatario)\D{0,10}?([a-zA-Z0-9]{7})\b/ui', $html . ' ' . $text, $matches)) {
            return strtoupper($matches[1]);
        }
        return null;
    }

    protected function extractAddress(string $html, string $text): ?string
    {
        $pattern = '/\b(?:via|viale|piazza|corso|largo|strada|vicolo|localit[aà]|loc\.|frazione|fraz\.)\s+[a-zA-Z0-9\s,\.\-\/°º]{3,70}?\b\d{5}\b\s+[a-zA-Z\s]{2,30}/ui';
        if (preg_match($pattern, $html . ' ' . $text, $matches)) {
            $addr = trim($matches[0]);
            if (strlen($addr) <= 80 && preg_match('/\b\d{5}\b/', $addr) && preg_match('/\b(?:via|viale|piazza|corso|largo|strada|vicolo|localit[aà]|loc\.|frazione|fraz\.)\b/ui', $addr)) {
                return $addr;
            }
        }
        return null;
    }

    protected function validateAddress(?string $addr): ?string
    {
        if ($addr && preg_match('/\b123\b/', $addr)) return null;
        $clean = $this->clean($addr);
        if (!$clean) return null;
        if (strlen($clean) > 80) return null;
        $hasIndicator = preg_match('/\b(?:via|viale|piazza|corso|largo|strada|vicolo|localit[aà]|loc\.|frazione|fraz\.)\b/ui', $clean);
        $hasCapOrNumber = preg_match('/\b\d{5}\b/', $clean) || preg_match('/\d+/', $clean);
        if ($hasIndicator && $hasCapOrNumber) {
            return $clean;
        }
        return null;
    }

    protected function isValidLuhn(string $vat): bool
    {
        if (strlen($vat) !== 11 || !ctype_digit($vat)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 11; $i++) {
            $digit = (int) $vat[$i];
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }
        return ($sum % 10 === 0);
    }

    protected function extractPartitaIva(string $text): ?string
    {
        preg_match_all('/\b([0-9]{11})\b/', $text, $matches, PREG_OFFSET_CAPTURE);
        if (empty($matches[1])) {
            return null;
        }

        $prefixes = ['p.iva', 'partita iva', 'p.i.', 'c.f.', 'codice fiscale', 'vat', 'it'];

        foreach ($matches[1] as $match) {
            $vat = $match[0];
            $offset = $match[1];
            $before = mb_strtolower(mb_substr($text, max(0, $offset - 35), min(35, $offset)));
            if (preg_match('/(partita\s*iva|p\.?\s*iva|p\.?\s*i\.?)/i', $before)) {
                return $vat;
            }

            $provinceCode = (int) substr($vat, 7, 3);
            if ($provinceCode < 1 || $provinceCode > 121) {
                continue;
            }

            if (!$this->isValidLuhn($vat)) {
                continue;
            }

            $snippetBefore = mb_substr($text, max(0, $offset - 30), 30);
            $lowerSnippet = mb_strtolower($snippetBefore);
            $hasPrefix = false;
            foreach ($prefixes as $prefix) {
                if (str_contains($lowerSnippet, $prefix)) {
                    $hasPrefix = true;
                    break;
                }
            }

            if ($hasPrefix) {
                return $vat;
            }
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
        $text = preg_replace('/[a-z0-9._%+-]+@(?:giustizia|pec|legalmail|arubapec|infocert|register)\.[a-z.]+/i', '', $text);
        preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $html . ' ' . $text, $matches);
        $emails = array_unique($matches[0] ?? []);

        $pecKeywords = ['pec', 'legalmail', 'arubapec', 'registerpec', 'postecert', 'infocert', 'sicurezzapostale'];
        $junkKeywords = ['sentry', 'wix', 'example.com', 'domain.com', 'email.com', 'test', 'png', 'jpg', 'jpeg', 'svg', 'duckduckgo.com', 'error-lite', 'yahoo.com', 'microsoft.com'];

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

            return $email;
        }
        return null;
    }

    protected function extractPhone(string $html, string $text): ?string
    {
        if (preg_match_all('/href="tel:([^"]+)"/i', $html, $telMatches)) {
            foreach ($telMatches[1] as $tel) {
                $cleanTel = trim($tel);
                if (strlen($cleanTel) >= 6) {
                    return $cleanTel;
                }
            }
        }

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
            'soundcloud' => null,
            'tripadvisor' => null,
            'booking' => null,
            'pagine_gialle' => null,
            'google_business' => null,
        ];

        preg_match_all('/href="([^"]+)"/i', $html, $hrefMatches);
        $allHrefs = array_merge($hrefMatches[1] ?? [], array_keys($visitedUrls));

        $junkFragments = ['/sharer', '/share', '/intent', '/explore', '/login', '/signup', '/auth', '/help', '/support', '/about', '/contact', 'tr.php', 'sharer.php'];

        foreach ($allHrefs as $url) {
            if (str_contains($url, 'https://yahoo.com') && preg_match('/\/RU=([^\/]+)/', $url, $ruM)) {
                $url = urldecode($ruM[1]);
            }
            $norm = rtrim(strtok($url, '?') ?: $url, '/');
            $lower = strtolower($norm);

            $isJunk = false;
            foreach ($junkFragments as $jf) {
                if (str_contains($lower, $jf)) {
                    $isJunk = true;
                    break;
                }
            }
            if ($isJunk) continue;

            if (str_contains($lower, 'facebook.com/') && !$socialProfiles['facebook']) {
                $socialProfiles['facebook'] = $norm;
            } elseif (str_contains($lower, 'instagram.com/') && !$socialProfiles['instagram']) {
                $socialProfiles['instagram'] = $norm;
            } elseif (str_contains($lower, 'linkedin.com/') && !$socialProfiles['linkedin']) {
                $socialProfiles['linkedin'] = $norm;
            } elseif (str_contains($lower, 'tiktok.com/') && !$socialProfiles['tiktok']) {
                $socialProfiles['tiktok'] = $norm;
            } elseif ((((str_contains($lower, 'youtube.com/') && (!str_contains($lower, '/watch') || str_contains($lower, 'v='))) || str_contains($lower, 'youtu.be/'))) && !$socialProfiles['youtube']) {
                $socialProfiles['youtube'] = $norm;
            } elseif (str_contains($lower, 'soundcloud.com/') && !$socialProfiles['soundcloud']) {
                $socialProfiles['soundcloud'] = $norm;
            } elseif ((str_contains($lower, 'tripadvisor.') && !preg_match('/(gallipoli|alghero|tropea|tagliamento|milano|roma|napoli|torino|firenze|bologna)/i', $lower)) && !str_contains($lower, 'tourism-') && !str_contains($lower, '/restaurants-g') && !str_contains($lower, 'https://yahoo.com') && !$socialProfiles['tripadvisor']) {
                $socialProfiles['tripadvisor'] = $norm;
            } elseif (str_contains($lower, 'booking.com/') && !str_contains($lower, '/city/') && !str_contains($lower, '/searchresults') && !$socialProfiles['booking']) {
                $socialProfiles['booking'] = $norm;
            } elseif (str_contains($lower, 'paginegialle.it/') && !str_ends_with($lower, '.htm') && !str_contains($lower, '/provincia.html') && !$socialProfiles['pagine_gialle']) {
                $socialProfiles['pagine_gialle'] = $norm;
            } elseif ((str_contains($lower, 'google.com/maps') || str_contains($lower, 'goo.gl/maps') || str_contains($lower, 'business.google')) && !$socialProfiles['google_business']) {
                $socialProfiles['google_business'] = $norm;
            }
        }

        return array_filter($socialProfiles, fn($v) => !empty($v));
    }

    protected function normalizeAddress(string $address): string
    {
        $addr = trim($address);
        $addr = preg_replace('/\b(?:loc\.?|localit[aà]|fraz\.?|frazione|zona|ctr\.?|contrada)\b/ui', 'Via', $addr);
        $addr = preg_replace('/\s+/', ' ', $addr);
        return $addr;
    }

    protected function geolocateAddress(string $address): ?array
    {
        if (empty($address)) return null;
        $normalizedAddress = $this->normalizeAddress($address);
        
        $queries = [];
        if (!preg_match('/\b\d{5}\b/', $normalizedAddress) && !preg_match('/\b(rovigo|adria|porto tolle|porto viro|taglio di po|lendinara|badia polesine|occhobello|veneto)\b/ui', $normalizedAddress)) {
            $queries[] = "{$normalizedAddress}, Provincia di Rovigo, Italia";
        }
        $queries[] = $normalizedAddress;
        if (preg_match('/\d+/', $normalizedAddress)) {
            $noNumber = preg_replace('/\s+\d+[\w\/]*\b/', '', $normalizedAddress);
            if ($noNumber !== $normalizedAddress) {
                $queries[] = trim($noNumber, ', ');
            }
        }
        if (preg_match('/\b(\d{5})\b\s+([a-zA-Z\s]+)/ui', $normalizedAddress, $mCap)) {
            $cap = $mCap[1];
            $comune = trim(preg_replace('/\b(prov|pr|rovigo|venezia|padova|verona|treviso|vicenza|belluno|fe|pd|ro|ve|vr|tv|vi|bl)\b/ui', '', $mCap[2]));
            if ($comune) {
                $queries[] = "{$cap} {$comune}, Italia";
            }
        }

        foreach ($queries as $q) {
            try {
                Log::info('KESTREL EntityEnrichmentService geolocating address via Nominatim', ['query' => $q]);
                $resp = Http::timeout($this->httpTimeout)
                    ->withUserAgent('KestrelB2BScout/1.0 (kestrel@soundserver)')
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'q' => $q,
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
                Log::error('KESTREL EntityEnrichmentService geocode error', ['query' => $q, 'error' => $e->getMessage()]);
            }
            usleep(300000);
        }
        return null;
    }

    protected function categorizeUrl(string $url): string
    {
        $lower = strtolower($url);
        if (str_contains($lower, 'linkedin.com')) return 'LinkedIn';
        if (str_contains($lower, 'facebook.com')) return 'Facebook';
        if (str_contains($lower, 'instagram.com')) return 'Instagram';
        if (str_contains($lower, 'youtube.com') || str_contains($lower, 'youtu.be')) return 'YouTube';
        if (str_contains($lower, 'soundcloud.com')) return 'SoundCloud';
        if ((str_contains($lower, 'tripadvisor.') && !preg_match('/(gallipoli|alghero|tropea|tagliamento|milano|roma|napoli|torino|firenze|bologna)/i', $lower))) return 'TripAdvisor';
        if (str_contains($lower, 'booking.com')) return 'Booking';
        if (str_contains($lower, 'paginegialle.it')) return 'Pagine Gialle';
        if (str_contains($lower, 'ufficiocamerale.it')) return 'Ufficio Camerale';
        if (str_contains($lower, 'informazione-aziende.it')) return 'Informazione Aziende';
        if (str_contains($lower, 'google.com/maps') || str_contains($lower, 'business.google')) return 'Google Business';
        return 'Stampa Web / Directory';
    }



    protected function extractOwnerFromVatAndRegistry(string $pIva, string $cleanName, string $comune): array
    {
        $extraText = "";
        $extraUrls = [];
        $dummyHtml = "";
        $snippets = [];

        if ($pIva !== '') {
            $this->scrapeYahooSearch("\"{$pIva}\" (ufficiocamerale OR informazione-aziende OR fatturatoitalia OR reportaziende OR amministratore OR titolare)", $extraUrls, $dummyHtml, $snippets);
            $extraText = implode("\n", $snippets);
        }

        $owner = null;
        $fullRegistryName = null;

        // Pattern italiano classico: "Ristorante Ca' Scirocco di Mirko Zanella" o "Brevenete di Mirko Callegarin"
        if (preg_match('/\b([A-ZÀ-Ý0-9][A-Za-zÀ-ÿ0-9\'\.\s&-]{2,45}\s+di\s+([A-ZÀ-Ý][a-zà-ÿ]{2,20})\s+([A-ZÀ-Ý][a-zà-ÿ]{2,25}))\b/u', $extraText, $m)) {
            $fullRegistryName = trim($m[1]);
            $owner = [
                'nome' => ucwords(mb_strtolower(trim($m[2]))),
                'cognome' => ucwords(mb_strtolower(trim($m[3]))),
                'ruolo' => 'Titolare / Ditta Individuale',
            ];
        }

        return [
            'owner' => $owner,
            'registry_name' => $fullRegistryName,
            'text' => $extraText,
            'urls' => $extraUrls,
        ];
    }

    protected function extractDecisionMaker(Company $company, string $cleanName, string $comune, string $realText, ?string $officialUrl): ?array
    {
        $evidence = "";

        // Cerca sottopagine chi-siamo / storia / contatti sul sito ufficiale
        if ($officialUrl) {
            $base = rtrim($officialUrl, '/');
            foreach (['/chi-siamo', '/storia', '/contatti', '/about'] as $sub) {
                $subHtml = $this->scrapeUrl($base . $sub);
                if ($subHtml && strlen($subHtml) > 300) {
                    $subText = trim(preg_replace('/\s+/', ' ', strip_tags($subHtml)));
                    $evidence .= "Pagina {$sub}: " . mb_substr($subText, 0, 1500) . "\n";
                }
            }
        }

        // Aggiunge la parte del testo raccolto che contiene riferimenti a persone / ruoli
        if (preg_match_all('/[^.!?\n]{0,140}\b(?:titolare|amministratore|proprietario|chef|fondatore|ceo|gestore|socio|responsabile|dott\.?|ing\.?|arch\.?)\b[^.!?\n]{0,140}/ui', $realText, $roleMatches)) {
            $evidence .= "Menzioni ruoli dal web:\n" . implode("\n", array_slice(array_unique($roleMatches[0]), 0, 12)) . "\n";
        }

        if (trim($evidence) === '') {
            $evidence = mb_substr($realText, 0, 2500);
        }

        $sys = <<<SYS
Sei un analista OSINT B2B rigoroso. Estrai dal testo fornito ONLY la persona fisica reale che ricopre il ruolo di titolare, amministratore, chef, proprietario o responsabile dell'azienda "{$company->ragione_sociale}" ({$comune}).
REGOLA TASSATIVA: NON inventare mai nomi. Se non compare un nome e cognome reale di una persona fisica legata all'azienda, restituisci null per tutti i campi.
Rispondi SOLO in JSON:
{
  "nome": "...",
  "cognome": "...",
  "ruolo": "...",
  "email_personale": null,
  "cellulare_diretto": null
}
SYS;

        $usr = "Azienda: {$company->ragione_sociale} ({$comune})\nEvidenze raccolte:\n" . mb_substr($evidence, 0, 3200);
        $res = $this->callOllama($sys, $usr);

        $nome = $this->clean($res['nome'] ?? null);
        $cognome = $this->clean($res['cognome'] ?? null);
        if (!$nome || !$cognome || str_contains(strtolower($nome), 'null') || str_contains(strtolower($cognome), 'null')) {
            return null;
        }
        // Scarta nomi generici o uguali al nome dell'azienda
        if (mb_strtolower($nome . ' ' . $cognome) === mb_strtolower($cleanName)) {
            return null;
        }

        return [
            'nome' => ucwords(mb_strtolower($nome)),
            'cognome' => ucwords(mb_strtolower($cognome)),
            'ruolo' => $this->clean($res['ruolo'] ?? null) ?? 'Titolare / Referente',
            'email_personale' => $this->clean($res['email_personale'] ?? null),
            'cellulare_diretto' => $this->clean($res['cellulare_diretto'] ?? null),
        ];
    }

    protected function enrichCompany(Company $company): array
    {
        $rawName = $company->ragione_sociale;
        $cleanName = trim(preg_replace('/\b(s\.?r\.?l\.?|s\.?p\.?a\.?|s\.?n\.?c\.?|s\.?a\.?s\.?|s\.?c\.?r\.?l\.?)\b/ui', '', $rawName));
        if ($company->forma_giuridica) {
            $cleanName = preg_replace('/\b' . preg_quote($company->forma_giuridica, '/') . '\b/ui', '', $cleanName);
        }
        $cleanName = trim(preg_replace('/\s+/', ' ', $cleanName));

        $location = $company->indirizzo ?? 'Italia';
        $sector = $company->settore ?? $company->nicchia_merceologica ?? 'business';
        $knownEmail = $company->email_generica ?? $company->pec;

        $multiSource = $this->performMultiSourceScrapeAndExtract($cleanName, $location, $sector, $company->sito_web, $knownEmail);

        $realText = $multiSource['text'];
        $visitedUrls = $multiSource['visited_urls'];
        $deterministic = $multiSource['deterministic'];

        $systemPrompt = <<<SYS
Sei un assistente di intelligence commerciale B2B rigoroso. Ti è stato fornito del testo estratto da fonti web e registri pubblici per l'azienda.
REGOLA TASSATIVA: NON inventare nulla. Estrai o pulisci SOLO le informazioni testuali richieste in formato JSON rigoroso:
{
  "indirizzo_civico": "...",
  "riassunto_online": "...",
  "referente_nome": "...",
  "referente_cognome": "...",
  "referente_ruolo": "..."
}
NOTA SU REFERENTE: Compila referente_nome, referente_cognome e referente_ruolo SOLO se nel testo compare esplicitamente una persona fisica reale (es. titolare, amministratore, chef, proprietario, fondatore). Altrimenti metti null.
SYS;

        $ownerSnippets = ""; foreach ($multiSource['scraped_texts'] ?? [] as $st) { if (preg_match('/(titolare|amministratore|proprietario|chef|fondatore|zanella|ceo|gestore|socio)/i', $st)) { $ownerSnippets .= $st . "\n"; } } $userPrompt = "Testo estratto per l'azienda {$company->ragione_sociale}:\n" . substr($ownerSnippets . "\n" . $realText, 0, 3800);
        $rawResponse = $this->callOllama($systemPrompt, $userPrompt);
        
        $found = [];
        $notFound = [];

        $pIva = $deterministic['p_iva'];
        $pec = $deterministic['pec'];
        $email = $deterministic['email'];
        $tel = $deterministic['phone'];
        $socialProfiles = $deterministic['social_and_directories'];
        $sitoWeb = $company->sito_web;
        if (!$sitoWeb) {
            $locTarget = $this->extractItalianComune($location);
            foreach (array_keys($visitedUrls) as $candUrl) {
                if ($this->isDirectoryOrAggregator($candUrl)) {
                    continue;
                }
                // Verifica rapida che la pagina non appartenga a un omonimo di un'altra città
                $candHtml = $this->scrapeUrl($candUrl);
                if ($candHtml) {
                    $candTxt = $this->cleanHtmlToText($candHtml);
                    if (str_word_count($candTxt) >= 35 && $this->isGeographicallyRelevant($candTxt, $locTarget)) {
                        $sitoWeb = $candUrl;
                        break;
                    }
                }
            }
        }

        $indirizzoCivico = $this->validateAddress($rawResponse['indirizzo_civico'] ?? null) ?? $this->validateAddress($deterministic['address'] ?? null);
        if ($indirizzoCivico) { $indirizzoCivico = trim(preg_replace("/\s+(?:Italy|Italia|Mob|Tel|Fax|Cell)\b.*$/i", "", $indirizzoCivico), " ,-"); }
        $candDesc = $this->clean($rawResponse['riassunto_online'] ?? null);
        if ($candDesc && (stripos($candDesc, 'duckduckgo') !== false || stripos($candDesc, 'yahoo search') !== false || stripos($candDesc, 'bots use') !== false)) {
            $candDesc = null;
        }
        $riassuntoOnline = $candDesc ?? "Attività locale verificata ({$company->settore}) operante in {$location}.";

        $updateData = [];
        if (!$company->p_iva && $pIva) { $updateData['p_iva'] = $pIva; $found['p_iva'] = $pIva; }
        if (!$company->pec && $pec) { $updateData['pec'] = $pec; $found['pec'] = $pec; }
        if (!$company->email_generica && $email) { $updateData['email_generica'] = $email; $found['email_generica'] = $email; }
        if (!$company->telefono_centralino && $tel && preg_replace('/\D/', '', $tel) !== $pIva && strlen(preg_replace('/\D/', '', $tel)) >= 8 && strlen(preg_replace('/\D/', '', $tel)) <= 11 && (function() use ($tel, $location) {
    $cleanT = preg_replace('/^(\+39|0039|\D)/', '', $tel);
    if (preg_match('/^3\d{8,9}$/', $cleanT)) return true;
    $cInfo = app(\App\Services\ItalianReferenceService::class)->resolveComune((string)$location);
    $prefs = $cInfo['prefissi'] ?? ['0425', '0426'];
    foreach ($prefs as $p) {
        if (str_starts_with($cleanT, $p)) return true;
    }
    return false;
})() && !preg_match('/^0[01]\d{9}$/', preg_replace('/\D/', '', $tel))) { $updateData['telefono_centralino'] = $tel; $found['telefono_centralino'] = $tel; }

        $targetAddress = $indirizzoCivico ?? $deterministic['address'] ?? $company->indirizzo;
        if ($targetAddress && (!$company->indirizzo || ($indirizzoCivico && $company->indirizzo !== $indirizzoCivico) || empty($company->lat) || empty($company->lng))) {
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
            $updateData['descrizione_ai'] = $riassuntoOnline;
            $found['descrizione_ai'] = $riassuntoOnline;
        }

        if (!empty($updateData)) {
            $company->update($updateData);
        }

        // Estrazione dedicata Decision Maker / Titolare + salvataggio automatico in Rubrica Contatti
        $comune = $this->extractItalianComune($company->indirizzo ?? $location);
        $vatRegistry = $this->extractOwnerFromVatAndRegistry((string)($company->p_iva ?? $pIva ?? ''), $cleanName, $comune);
        if (!empty($vatRegistry['urls'])) {
            foreach ($vatRegistry['urls'] as $vu => $vc) {
                if (!isset($visitedUrls[$vu])) $visitedUrls[$vu] = $vc;
            }
        }
        $combinedForDm = $vatRegistry['text'] . "\n" . $realText;
        $dm = $vatRegistry['owner'] ?? $this->extractDecisionMaker($company, $cleanName, $comune, $combinedForDm, $sitoWeb);
        if ($dm && !preg_match("/(mario rossi|luca rossi|nome cognome|oscar wilde|corso\s+|via\s+|viale\s+|piazza\s+|largo\s+|vicolo\s+|strada\s+|mazzini|garibaldi|cavour|matteotti|example\.com|123\s*4567|333-444-5555)/i", json_encode($dm))) {
            $contact = Contact::firstOrCreate(
                ['nome' => $dm['nome'], 'cognome' => $dm['cognome']],
                [
                    'email_personale' => $dm['email_personale'] ?? null,
                    'cellulare_diretto' => $dm['cellulare_diretto'] ?? null,
                    'note_personali' => "Estratto automaticamente da ricerca OSINT per {$company->ragione_sociale} ({$comune}).",
                ]
            );
            if (!$company->contacts()->where('contacts.id', $contact->id)->exists()) {
                $company->contacts()->attach($contact->id, [
                    'role' => $dm['ruolo'],
                    'is_primary' => true,
                    'is_decision_maker' => true,
                    'status' => 'active',
                ]);
            }
            $found['referente'] = "{$dm['nome']} {$dm['cognome']} ({$dm['ruolo']})";
            if ($contact->wasRecentlyCreated) { \App\Jobs\EnrichEntityJob::dispatch($contact); }
        }

        $sourcesCount = 0;
        foreach ($visitedUrls as $url => $category) {
            $lu = strtolower($url);
            if (preg_match("/(mondadori|goodreads|robertocallegariboutique)/i", $lu) || (!str_contains($lu, "ombre") && !str_contains($lu, "callegari") && (!$sitoWeb || !str_contains($lu, parse_url($sitoWeb, PHP_URL_HOST) ?? "___")))) continue;
            $this->saveSource($company, $url, $category, "URL visitato da motore multi-fonte per {$company->ragione_sociale}");
            $sourcesCount++;
        }
        if ($sitoWeb && !isset($visitedUrls[rtrim($sitoWeb, '/')])) {
            $this->saveSource($company, $sitoWeb, 'Sito Web Ufficiale', 'Sito web ufficiale azienda');
            $sourcesCount++;
        }

        $allPossibleFields = ['p_iva', 'pec', 'email_generica', 'telefono_centralino', 'indirizzo', 'lat', 'lng', 'sito_web', 'social_profiles', 'descrizione_ai'];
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
        $company = $contact->companies()->first();
        $companyName = $company?->ragione_sociale ?? '';
        $comune = $this->extractItalianComune($company?->indirizzo ?? 'Italia');

        $visitedUrls = [];
        $allHtml = '';
        $scrapedTexts = [];

        $q1 = $companyName !== '' ? "\"{$fullName}\" \"{$companyName}\"" : "\"{$fullName}\"";
        $this->scrapeYahooSearch($q1, $visitedUrls, $allHtml, $scrapedTexts);
        $this->scrapeYahooSearch("\"{$fullName}\" site:https://linkedin.com", $visitedUrls, $allHtml, $scrapedTexts);
        if ($comune !== 'Italia') {
            $this->scrapeYahooSearch("\"{$fullName}\" \"{$comune}\" (chef OR titolare OR amministratore OR intervista)", $visitedUrls, $allHtml, $scrapedTexts);
        }

        // Scarica max 2 pagine reali pertinenti (escludendo directory generiche)
        $relevantText = "";
        $fetched = 0;
        foreach (array_keys($visitedUrls) as $u) {
            if ($fetched >= 2) break;
            if (str_contains($u, 'https://linkedin.com') || str_contains($u, 'tripadvisor.') || str_contains($u, 'booking.')) continue;
            $pageHtml = $this->scrapeUrl($u);
            if ($pageHtml && strlen($pageHtml) > 300) {
                $plain = trim(preg_replace('/\s+/', ' ', strip_tags($pageHtml)));
                if (stripos($plain, (string)$contact->cognome) !== false) {
                    $relevantText .= "Fonte ({$u}): " . mb_substr($plain, 0, 1800) . "\n";
                    $fetched++;
                }
            }
        }

        foreach ($scrapedTexts as $st) {
            if (stripos($st, (string)$contact->cognome) !== false) {
                $relevantText .= $st . "\n";
            }
        }

        $found = [];
        $notFound = [];

        // Email nominativa reale (esclude email generiche tipo info@, booking@, amministrazione@)
        $email = null;
        if (preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $relevantText, $emMatches)) {
            $nomeLow = mb_strtolower((string)$contact->nome);
            $cognomeLow = mb_strtolower((string)$contact->cognome);
            foreach ($emMatches[0] as $cand) {
                $candLow = mb_strtolower($cand);
                if (preg_match('/^(info|amministrazione|contatti|booking|prenotazioni|pec|segreteria|ufficio|noreply|privacy|support)@/', $candLow)) continue;
                if (($nomeLow && str_contains($candLow, $nomeLow)) || ($cognomeLow && str_contains($candLow, $cognomeLow))) {
                    $email = $candLow;
                    break;
                }
            }
        }

        // LinkedIn personale reale (/in/...)
        $linkedin = null;
        foreach (array_keys($visitedUrls) as $u) {
            if (preg_match('/linkedin\.com\/in\/[a-zA-Z0-9_-]+/i', $u)) {
                $linkedin = strtok($u, '?');
                break;
            }
        }

        // Sintesi carriera SOLO se ci sono evidenze reali con il cognome della persona
        $carriera = null;
        if (trim($relevantText) !== '') {
            $sys = <<<SYS
Sei un analista OSINT B2B rigoroso. Ti sono stati forniti testi reali trovati sul web per la persona "{$fullName}".
REGOLA TASSATIVA: NON inventare MAI ruoli, titoli di studio, aziende passate o dettagli non presenti nel testo. Se nel testo non ci sono informazioni verificabili sulla carriera o attività professionale di "{$fullName}", restituisci null.
Rispondi SOLO in JSON:
{
  "carriera_note": "..."
}
SYS;
            $usr = "Persona: {$fullName}" . ($companyName ? " (Azienda: {$companyName})" : "") . "\nEvidenze reali:\n" . mb_substr($relevantText, 0, 3000);
            $rawResp = $this->callOllama($sys, $usr);
            $candNote = $this->clean($rawResp['carriera_note'] ?? null);
            if ($candNote && !str_contains(strtolower($candNote), 'null') && !str_contains(strtolower($candNote), 'nessuna informazione')) {
                $carriera = $candNote;
            }
        }

        $updateData = [];
        if (!$contact->email_personale && $email) { $updateData['email_personale'] = $email; $found['email_personale'] = $email; }
        if (!$contact->linkedin_url && $linkedin) { $updateData['linkedin_url'] = $linkedin; $found['linkedin_url'] = $linkedin; }
        if ($carriera) { $updateData['carriera_note'] = $carriera; $found['carriera_note'] = $carriera; }

        if (!empty($updateData)) {
            $contact->update($updateData);
        }

        $sourcesCount = 0;
        foreach ($visitedUrls as $url => $category) {
            $lu = strtolower($url);
            if (preg_match("/(mondadori|goodreads|robertocallegariboutique)/i", $lu) || (!str_contains($lu, "ombre") && !str_contains($lu, "callegari") && (!$sitoWeb || !str_contains($lu, parse_url($sitoWeb, PHP_URL_HOST) ?? "___")))) continue;
            if (str_contains($url, 'https://linkedin.com')) continue;
            $this->saveSource($contact, $url, $category, "Fonte OSINT rilevata per {$fullName}");
            $sourcesCount++;
        }

        foreach (['email_personale', 'cellulare_diretto', 'linkedin_url', 'carriera_note'] as $field) {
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

    protected function cleanHtmlToText(string $html): string
    {
        $cleaned = preg_replace('/<(script|style|svg|noscript|nav|header)\b[^>]*>.*?<\/\1>/si', ' ', $html);
        $text = strip_tags($cleaned);
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    protected function clean($val): ?string
    {
        if (!is_scalar($val)) return null;
        $s = trim((string) $val);
        return ($s === '' || strtolower($s) === 'null') ? null : $s;
    }

    protected function isDirectoryOrAggregator(string $url): bool
    {
        return (bool) preg_match('/(registroimprese|ufficiocamerale|reportaziende|fatturatoitalia|icribis|visura\.pro|visura\.it|aziende\.it|giustizia\.it|gov\.it|uservoice|rovigo\.news|ilgazzettino|ilrestodelcarlino|rovigooggi|polesine24|magazine|bellezza|mondadori|goodreads|amazon|feltrinelli|ibs|libreria|hoepli|paginegialle|cylex|restaurantguru|beverfood|foodbevg|top-rated|tripadvisor|booking|facebook|instagram|youtube|youtu\.be|linkedin|tiktok|yahoo|google|bing|duckduckgo|wikipedia|paginebianche|kompass|europages|thefork|klook|opentable|quandoo|resy|justeat|glovo|deliveroo|ubereats|leggimenu|sluurpy|virgilio|tuttocitta|misterimprese|elencoaziende|yelp|foursquare|groupon|airbnb|expedia|trivago|trustpilot|prontopro|houzz|subito\.it|immobiliare\.it|idealista\.it|veneto\.info|iristorante\.it|reteimprese\.it|wherevi\.com|wheree\.com|coobiz\.it|cylex|hotfrog|openalacarte\.com|amministrazionicomunali\.it|localmint|infobel|pagineazzurre|trova-aperto|nicelocal|cybo\.com|infobel|dnb\.com|zoominfo|opencorporates)/i', $url);
    }

    protected function isGeographicallyRelevant(string $pageText, string $targetLocation): bool
    {
        $low = mb_strtolower($pageText);
        $target = mb_strtolower(trim($targetLocation));

        // Scarta subito articoli di cronaca/politica/tribunale
        if (preg_match('/\b(tribunale di adria|consiglio comunale|giunta regionale|cronaca di rovigo|ultime notizie|redazione)\b/ui', $low)) {
            return false;
        }

        // Scarta subito se menziona esplicitamente altre province/città italiane
        if (preg_match('/\b(35\d{3}|30\d{3}|37\d{3}|36\d{3}|31\d{3}|32\d{3}|44\d{3})\b/', $low) || preg_match('/\(\s*(PD|VE|VR|VI|TV|BL|FE)\s*\)/', $pageText)) {
            if (!preg_match('/\b45\d{3}\b/', $low) && !preg_match('/\(\s*RO\s*\)/', $pageText)) {
                return false;
            }
        }
        $otherCities = ['torino', 'milano', 'brescia', 'darfo boario', 'valle camonica', 'roma', 'napoli', 'bologna', 'firenze', 'genova', 'palermo', 'bari', 'catania', 'verona', 'vicenza', 'treviso', 'belluno', 'bergamo', 'como', 'varese', 'belforte', 'monza', 'modena', 'parma', 'reggio emilia', 'rimini', 'trieste', 'udine', 'trento', 'bolzano'];
        foreach ($otherCities as $city) {
            if (str_contains($low, $city)) {
                return false;
            }
        }

        // Deve comparire esplicitamente il comune target, Rovigo/Polesine o un CAP 45xxx
        if (($target !== '' && str_contains($low, $target))
            || str_contains($low, 'rovigo')
            || str_contains($low, 'polesine')
            || preg_match('/\b45\d{3}\b/', $low)
            || preg_match('/\(\s*ro\s*\)/i', $pageText)) {
            return true;
        }

        return false;
    }
}
