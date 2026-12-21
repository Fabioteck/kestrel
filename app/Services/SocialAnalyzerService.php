<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SocialAnalyzerService
{
    protected string $url;
    protected string $model;
    protected int $timeout;

    public function __construct()
    {
        $this->url = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $this->model = env('OLLAMA_MODEL', 'qwen2.5-coder:3b');
        $this->timeout = (int) env('OLLAMA_TIMEOUT', 20);
    }

    public function analyze(Company $company): array
    {
        $socialProfiles = $company->social_profiles ?? [];
        if (empty($socialProfiles)) {
            return [];
        }

        $analyzedChannels = [];

        foreach ($socialProfiles as $platform => $profileUrl) {
            if (!is_string($profileUrl) || !filter_var($profileUrl, FILTER_VALIDATE_URL)) {
                continue;
            }

            // 1. Scrape OpenGraph tags & page snippet
            $ogData = $this->scrapeOpenGraph($profileUrl);
            
            // 2. Search web for site:profileUrl to get index snippets
            $searchSnippet = $this->searchProfileMetrics($profileUrl, $platform, $company->ragione_sociale);

            $combinedText = ($ogData['title'] ?? '') . ' ' . ($ogData['description'] ?? '') . ' ' . $searchSnippet;
            $followerCount = $this->extractFollowerCount($combinedText);

            // 3. 100% Deterministic analysis without slow Ollama calls (under 10-12s total)
            $hasOg = !empty($ogData['title']) || !empty($ogData['description']);
            $hasSnippet = !empty(trim($searchSnippet));
            $statoAttivita = ($hasOg || $hasSnippet) ? 'attivo' : 'non verificabile';
            
            $frequenzaStimata = $hasOg ? 'Profilo verificato online' : 'Non specificata';
            $temiContenuti = null;
            if ($hasOg && !empty($ogData['description'])) {
                $temiContenuti = substr($ogData['description'], 0, 160);
            } elseif ($hasSnippet) {
                $temiContenuti = 'Attività rilevata da snippet web';
            }

            $analyzedChannels[$platform] = [
                'url' => $profileUrl,
                'og_title' => $ogData['title'] ?? null,
                'og_description' => $ogData['description'] ?? null,
                'stato_attivita' => $statoAttivita,
                'frequenza_stimata' => $frequenzaStimata,
                'temi_contenuti' => $temiContenuti,
                'interazioni_note' => $hasSnippet ? 'Snippet SERP indicizzato' : null,
                'metriche' => [
                    'followers' => $followerCount,
                    'posts_count' => null,
                    'video_count' => null,
                    'tracks_count' => null,
                ],
                'analysed_at' => Carbon::now()->toIso8601String(),
            ];
        }

        if (!empty($analyzedChannels)) {
            $latestSnapshot = $company->snapshots()->latest('checked_at')->first();
            if ($latestSnapshot) {
                $existingSocial = $latestSnapshot->social_channels ?? [];
                $latestSnapshot->update([
                    'social_channels' => array_merge($existingSocial, $analyzedChannels),
                ]);
            } else {
                CompanySnapshot::create([
                    'company_id' => $company->id,
                    'social_channels' => $analyzedChannels,
                    'checked_at' => Carbon::now(),
                ]);
            }

            $this->updateSocialScoreAxis($company, $analyzedChannels);
        }

        return $analyzedChannels;
    }

    protected function scrapeOpenGraph(string $url): array
    {
        $og = ['title' => null, 'description' => null, 'image' => null];
        try {
            $resp = Http::timeout(8)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelSocialScout/2.0')
                ->get($url);
            if ($resp->successful()) {
                $html = $resp->body();
                if (preg_match('/<meta[^>]+property="og:title"[^>]+content="([^"]+)"/i', $html, $m) ||
                    preg_match('/<meta[^>]+content="([^"]+)"[^>]+property="og:title"/i', $html, $m)) {
                    $og['title'] = html_entity_decode(trim($m[1]));
                }
                if (preg_match('/<meta[^>]+property="og:description"[^>]+content="([^"]+)"/i', $html, $m) ||
                    preg_match('/<meta[^>]+content="([^"]+)"[^>]+property="og:description"/i', $html, $m)) {
                    $og['description'] = html_entity_decode(trim($m[1]));
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL SocialAnalyzerService scrapeOpenGraph error', ['url' => $url, 'error' => $e->getMessage()]);
        }
        return $og;
    }

    protected function extractFollowerCount(string $text): ?int
    {
        if (preg_match('/([\d\.,]+)\s*(?:k|mila)?\s*(?:follower|followers|iscritti|fan|mi piace|likes)/ui', $text, $m)) {
            $numStr = str_replace(['.', ','], ['', ''], $m[1]);
            $num = (int)$numStr;
            if (str_contains(strtolower($m[0]), 'k') || str_contains(strtolower($m[0]), 'mila')) {
                $num *= 1000;
            }
            if ($num > 0) {
                return $num;
            }
        }
        if (preg_match('/(?:follower[s]?|iscritti|fan)\D{1,15}([\d\.,]+)/ui', $text, $m)) {
            $numStr = str_replace(['.', ','], ['', ''], $m[1]);
            $num = (int)$numStr;
            if ($num > 0) {
                return $num;
            }
        }
        return null;
    }

    protected function searchProfileMetrics(string $profileUrl, string $platform, string $companyName): string
    {
        try {
            $query = "site:{$profileUrl} OR \"{$companyName}\" {$platform}";
            $searchResp = Http::timeout(12)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) KestrelSocialScout/2.0')
                ->asForm()
                ->post('https://html.duckduckgo.com/html/', ['q' => $query]);

            if ($searchResp->successful()) {
                $html = $searchResp->body();
                preg_match_all('/<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>/s', $html, $snippetMatches);
                $snippets = $snippetMatches[1] ?? [];
                $text = '';
                foreach ($snippets as $snip) {
                    $text .= trim(strip_tags($snip)) . "\n";
                }
                return $text;
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL SocialAnalyzerService searchProfileMetrics error', ['url' => $profileUrl, 'error' => $e->getMessage()]);
        }
        return '';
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
            Log::error('KESTREL SocialAnalyzerService Ollama error', ['error' => $e->getMessage()]);
        }

        return [];
    }

    protected function updateSocialScoreAxis(Company $company, array $analyzedChannels): void
    {
        $latestScore = $company->scores()->latest('evaluated_at')->first();
        if ($latestScore) {
            $signals = $latestScore->scale_signals ?? [];
            $activeCount = count(array_filter($analyzedChannels, fn($c) => ($c['stato_attivita'] ?? '') === 'attivo'));
            $signals['active_social_channels'] = $activeCount;
            $latestScore->update(['scale_signals' => $signals]);
        }
    }
}
