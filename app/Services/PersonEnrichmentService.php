<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\IntelligenceSource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class PersonEnrichmentService
{
    protected string $ollamaUrl;
    protected string $ollamaModel;
    protected int $httpTimeout = 10;

    public function __construct()
    {
        $this->ollamaUrl = rtrim(config('services.ollama.url', 'http://192.168.178.186:11434'), '/');
        $this->ollamaModel = config('services.ollama.model', 'qwen2.5:7b');
    }

    public function enrich(Contact $contact): array
    {
        $fullName = trim("{$contact->nome} {$contact->cognome}");
        $company = $contact->companies()->first();
        $companyName = $company?->ragione_sociale ?? '';
        $cleanCompany = trim(preg_replace('/\b(s\.?r\.?l\.?|s\.?p\.?a\.?|s\.?n\.?c\.?|s\.?a\.?s\.?)\b/ui', '', $companyName));
        $comune = $this->extractComune($company?->indirizzo ?? '');

        $anchors = array_values(array_filter(array_unique([
            mb_strtolower($cleanCompany),
            mb_strtolower($comune),
            'rovigo',
            'delta del po',
        ]), fn($v) => mb_strlen($v) >= 4));

        $queries = [];
        if ($cleanCompany !== '') {
            $queries[] = "\"{$fullName}\" \"{$cleanCompany}\"";
        }
        if ($comune !== '') {
            $queries[] = "\"{$fullName}\" \"{$comune}\"";
        }
        $queries[] = "\"{$fullName}\" " . ($comune ?: 'Italia') . " site:https://linkedin.com";

        $verifiedUrls = [];
        $verifiedEvidence = [];
        $allAnchoredText = '';

        foreach ($queries as $q) {
            foreach ($this->searchYahooClean($q) as $item) {
                $url = $item['url'];
                $snippet = $item['title'] . ' - ' . $item['snippet'];
                $haystack = mb_strtolower($url . ' ' . $snippet);

                $hasSurname = !empty($contact->cognome) && str_contains($haystack, mb_strtolower($contact->cognome));
                $hasAnchor = empty($anchors) || collect($anchors)->contains(fn($a) => str_contains($haystack, $a));

                if ($hasSurname && $hasAnchor) {
                    $verifiedUrls[$url] = $this->categorizePersonUrl($url);
                    $verifiedEvidence[] = "Fonte ({$url}): {$snippet}";
                    $allAnchoredText .= "\n" . $snippet;

                    if (!preg_match('/(linkedin\.com|facebook\.com|instagram\.com)/i', $url) && count($verifiedEvidence) <= 5) {
                        $pageText = $this->fetchCleanPageText($url);
                        if ($pageText && str_contains(mb_strtolower($pageText), mb_strtolower((string)$contact->cognome))) {
                            $verifiedEvidence[] = "Estratto da {$url}: " . mb_substr($pageText, 0, 1500);
                            $allAnchoredText .= "\n" . $pageText;
                        }
                    }
                }
            }
        }

        $found = [];
        $notFound = [];

        $email = $this->extractPersonalEmail($allAnchoredText, (string)$contact->nome, (string)$contact->cognome);
        $mobile = $this->extractItalianMobile($allAnchoredText);

        $linkedin = null;
        $socialProfiles = [];
        foreach ($verifiedUrls as $u => $cat) {
            if (preg_match('/linkedin\.com\/in\/[a-zA-Z0-9_-]+/i', $u) && !$linkedin) {
                $linkedin = strtok($u, '?');
            } elseif (preg_match('/instagram\.com\/([a-zA-Z0-9._]+)/i', $u, $im) && !in_array(strtolower($im[1]), ['p', 'reel', 'explore', 'accounts'])) {
                $socialProfiles['instagram'] = strtok($u, '?');
            } elseif (preg_match('/facebook\.com\/([a-zA-Z0-9.]+)/i', $u, $fm) && !in_array(strtolower($fm[1]), ['sharer', 'share', 'watch', 'groups', 'events', 'pages']) && !ctype_digit($fm[1])) {
                $socialProfiles['facebook'] = strtok($u, '?');
            }
        }

        $carriera = null;
        if (!empty($verifiedEvidence)) {
            $evidenceBlock = mb_substr(implode("\n", $verifiedEvidence), 0, 2800);
            $carriera = $this->summarizeVerifiedCareer($fullName, $cleanCompany, $comune, $evidenceBlock);
        }

        $updateData = [];
        if (!$contact->email_personale && $email) {
            $updateData['email_personale'] = $email;
            $found['email_personale'] = $email;
        }
        if (!$contact->cellulare_diretto && $mobile) {
            $updateData['cellulare_diretto'] = $mobile;
            $found['cellulare_diretto'] = $mobile;
        }
        if (!$contact->linkedin_url && $linkedin) {
            $updateData['linkedin_url'] = $linkedin;
            $found['linkedin_url'] = $linkedin;
        }
        if (!empty($socialProfiles)) {
            $updateData['social_profiles'] = array_merge($contact->social_profiles ?? [], $socialProfiles);
            foreach ($socialProfiles as $k => $v) {
                $found["social_{$k}"] = $v;
            }
        }
        if ($carriera) {
            $updateData['carriera_note'] = $carriera;
            $found['carriera_note'] = $carriera;
        }

        if (!empty($updateData)) {
            $contact->update($updateData);
        }

        $sourcesCount = 0;
        foreach ($verifiedUrls as $url => $category) {
            IntelligenceSource::updateOrCreate(
                [
                    'sourceable_type' => Contact::class,
                    'sourceable_id' => $contact->id,
                    'url' => $url,
                ],
                [
                    'category' => $category,
                    'claim_summary' => "Fonte OSINT verificata per {$fullName}",
                    'raw_snippet' => mb_substr($allAnchoredText, 0, 400),
                    'captured_at' => Carbon::now(),
                ]
            );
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

    protected function searchYahooClean(string $query): array
    {
        $items = [];
        try {
            $resp = Http::timeout($this->httpTimeout)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124.0 Safari/537.36')
                ->get('https://yahoo.com', ['p' => $query]);

            if (!$resp->successful()) {
                return [];
            }

            $html = $resp->body();
            preg_match_all('/<div[^>]+class="[^"]*algo[^"]*"[^>]*>(.*?)<\/div>\s*<\/li>/is', $html, $blocks);
            $chunks = !empty($blocks[1]) ? $blocks[1] : [$html];

            foreach ($chunks as $chunk) {
                if (!preg_match('/<a[^>]+href="(https?:\/\/[^"]+)"[^>]*>(.*?)<\/a>/is', $chunk, $lm)) {
                    continue;
                }
                $url = $lm[1];
                if (str_contains($url, 'https://yahoo.com') && preg_match('/\/RU=([^\/]+)\//', $url, $rm)) {
                    $url = urldecode($rm[1]);
                }
                if (str_contains($url, 'yahoo.com') || str_contains($url, 'bing.com') || str_contains($url, 'microsoft.com')) {
                    continue;
                }
                if (!filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }
                $title = trim(strip_tags($lm[2]));
                $plain = trim(preg_replace('/\s+/', ' ', strip_tags($chunk)));
                $items[] = [
                    'url' => rtrim($url, '/'),
                    'title' => $title,
                    'snippet' => mb_substr($plain, 0, 450),
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('KESTREL PersonEnrichmentService search error', ['query' => $query, 'error' => $e->getMessage()]);
        }
        return array_slice($items, 0, 5);
    }

    protected function fetchCleanPageText(string $url): ?string
    {
        try {
            $resp = Http::timeout(8)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36')
                ->get($url);
            if (!$resp->successful()) {
                return null;
            }
            $html = preg_replace('/<(script|style|nav|footer|header)[^>]*>.*?<\/\1>/is', ' ', $resp->body());
            return trim(preg_replace('/\s+/', ' ', strip_tags((string)$html)));
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function extractPersonalEmail(string $text, string $nome, string $cognome): ?string
    {
        if (!preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $matches)) {
            return null;
        }
        $n = mb_strtolower(trim($nome));
        $c = mb_strtolower(trim($cognome));
        foreach ($matches[0] as $raw) {
            $em = mb_strtolower($raw);
            if (preg_match('/^(info|amministrazione|contatti|booking|prenotazioni|pec|segreteria|ufficio|noreply|privacy|support|webmaster)@/', $em)) {
                continue;
            }
            if (($n !== '' && str_contains($em, $n)) || ($c !== '' && str_contains($em, $c))) {
                return $em;
            }
        }
        return null;
    }

    protected function extractItalianMobile(string $text): ?string
    {
        if (preg_match('/(?:cell\.?|mobile|tel\.?|telefono|whatsapp|contatto)\D{0,15}((?:\+39\s*)?3\d{2}[\s\.-]?\d{6,7})\b/ui', $text, $m)) {
            $digits = preg_replace('/\D+/', '', $m[1]);
            if (str_starts_with($digits, '39') && strlen($digits) === 12) {
                $digits = substr($digits, 2);
            }
            if (strlen($digits) === 10 && str_starts_with($digits, '3')) {
                return $digits;
            }
        }
        return null;
    }

    protected function summarizeVerifiedCareer(string $fullName, string $company, string $comune, string $evidence): ?string
    {
        $sys = <<<SYS
Sei un analista OSINT B2B. Riassumi in massimo 2 frasi in italiano il ruolo e l'attività professionale reale di "{$fullName}" basandoti ESCLUSIVAMENTE sulle evidenze fornite.
REGOLE TASSATIVE:
1. NON menzionare mai motori di ricerca, Yahoo, Google o siti web tecnici.
2. NON inventare titoli, studi o esperienze non scritti nelle evidenze.
3. Se nelle evidenze non ci sono informazioni chiare sull'attività della persona, rispondi esattamente: NULL
SYS;
        $usr = "Persona: {$fullName}\nAzienda: {$company}\nComune: {$comune}\nEvidenze:\n{$evidence}";
        try {
            $resp = Http::timeout(20)->post("{$this->ollamaUrl}/api/generate", [
                'model' => $this->ollamaModel,
                'system' => $sys,
                'prompt' => $usr,
                'stream' => false,
                'options' => ['temperature' => 0.1],
            ]);
            if ($resp->successful()) {
                $out = trim((string)($resp->json('response') ?? ''));
                if ($out === '' || strtoupper($out) === 'NULL' || str_contains(mb_strtolower($out), 'yahoo') || str_contains(mb_strtolower($out), 'non sono presenti informazioni')) {
                    return null;
                }
                return $out;
            }
        } catch (\Throwable $e) {
            Log::warning('KESTREL PersonEnrichmentService Ollama error', ['error' => $e->getMessage()]);
        }
        return null;
    }

    protected function extractComune(string $address): string
    {
        if (preg_match('/\b\d{5}\s+([A-Za-zÀ-ÿ\'\s]+?)(?:\s*\(|,|$)/u', $address, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/,\s*([A-Za-zÀ-ÿ\'\s]+?)(?:\s*\(|$)/u', $address, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    protected function categorizePersonUrl(string $url): string
    {
        $u = strtolower($url);
        if (str_contains($u, 'linkedin.com')) return 'LinkedIn';
        if (str_contains($u, 'instagram.com')) return 'Instagram';
        if (str_contains($u, 'facebook.com')) return 'Facebook';
        if (str_contains($u, 'ufficiocamerale') || str_contains($u, 'registroimprese')) return 'Visura Camerale';
        return 'Stampa / Web Locale';
    }
}
