<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyScore;
use App\Models\CompanySnapshot;
use App\Models\Deal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class CompanyAuditService
{
    public function run(Company $company): void
    {
        $url = $company->sito_web ?? $company->url ?? $company->website ?? $company->sito ?? null;

        $httpStatus = null;
        $hasValidSsl = false;
        $loadTimeMs = null;
        $isMobileFriendly = false;
        $canaliEsterni = [
            'facebook' => false,
            'instagram' => false,
            'linkedin' => false,
            'youtube' => false,
            'booking' => false,
            'tripadvisor' => false,
        ];

        if ($url) {
            $startTime = microtime(true);
            try {
                $response = Http::timeout(10)
                    ->withUserAgent('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36')->withOptions(['verify' => false, 'allow_redirects' => true])
                    ->get($url);

                $endTime = microtime(true);
                $loadTimeMs = (int) (($endTime - $startTime) * 1000);
                $httpStatus = $response->status();
                $hasValidSsl = str_starts_with($url, 'https') && $httpStatus < 500;

                $body = $response->body();
                $isMobileFriendly = str_contains(strtolower($body), 'name="viewport"') || str_contains(strtolower($body), "name='viewport'");

                $canaliEsterni['facebook'] = str_contains($body, 'facebook.com');
                $canaliEsterni['instagram'] = str_contains($body, 'instagram.com');
                $canaliEsterni['linkedin'] = str_contains($body, 'linkedin.com');
                $canaliEsterni['youtube'] = str_contains($body, 'youtube.com');
                $canaliEsterni['booking'] = str_contains($body, 'booking.com');
                $canaliEsterni['tripadvisor'] = str_contains($body, 'tripadvisor.');
            } catch (\Throwable $e) {
                $httpStatus = 0;
                $hasValidSsl = false;
                $loadTimeMs = 0;
            }
        }

        // Previous snapshot for delta metrics
        $previousSnapshot = $company->snapshots()->latest('checked_at')->first();
        $deltaMetrics = [];

        if ($previousSnapshot) {
            $deltaMetrics = [
                'load_time_ms_diff' => $loadTimeMs !== null && $previousSnapshot->load_time_ms !== null ? $loadTimeMs - $previousSnapshot->load_time_ms : null,
                'http_status_changed' => $previousSnapshot->http_status !== $httpStatus,
                'ssl_status_changed' => $previousSnapshot->has_valid_ssl !== $hasValidSsl,
            ];
        }

        CompanySnapshot::create([
            'company_id' => $company->id,
            'http_status' => $httpStatus,
            'has_valid_ssl' => $hasValidSsl,
            'is_mobile_friendly' => $isMobileFriendly,
            'load_time_ms' => $loadTimeMs,
            'canali_esterni' => $canaliEsterni,
            'delta_metrics' => $deltaMetrics,
            'checked_at' => Carbon::now(),
        ]);

        // Calculate Score & Gap
        $gapScore = 0;
        if ($httpStatus !== 200) {
            $gapScore += 50;
        }
        if (!$hasValidSsl) {
            $gapScore += 20;
        }
        if (!$isMobileFriendly) {
            $gapScore += 20;
        }
        if ($loadTimeMs === null || $loadTimeMs > 2500) {
            $gapScore += 10;
        }

        $gapScore = min(100, max(0, $gapScore));

        // stato_reale: Ottimizzato 100% | Migliorabile | Assente / Scarsissimo
        if ($httpStatus === 200 && $hasValidSsl && $isMobileFriendly && $loadTimeMs && $loadTimeMs < 1500) {
            $statoReale = 'Ottimizzato 100%';
        } elseif ($httpStatus === 200 && ($hasValidSsl || $isMobileFriendly)) {
            $statoReale = 'Migliorabile';
        } else {
            $statoReale = 'Assente / Scarsissimo';
        }

        // potenziale: Alto Potenziale | Basso Potenziale / Scartato
        $potenziale = ($statoReale !== 'Ottimizzato 100%') ? 'Alto Potenziale' : 'Basso Potenziale / Scartato';

        CompanyScore::create([
            'company_id' => $company->id,
            'gap_score' => $gapScore,
            'scale_signals' => [
                'missing_ssl' => !$hasValidSsl,
                'missing_mobile' => !$isMobileFriendly,
                'slow_load' => $loadTimeMs > 2500,
            ],
            'stato_reale' => $statoReale,
            'potenziale' => $potenziale,
            'evaluated_at' => Carbon::now(),
        ]);

        // Deal creation/update rule
        if ($potenziale === 'Alto Potenziale' && $statoReale !== 'Ottimizzato 100%') {
            $valoreStimato = max(500, $gapScore * 25);
            
            // Regola listino: < 1000 -> una_tantum, >= 1000 -> pluriennale
            $modalitaPagamento = ($valoreStimato < 1000) ? 'una_tantum' : 'pluriennale';
            $fasciaProposta = ($valoreStimato < 1000) ? '< 1000' : '>= 1000';

            Deal::updateOrCreate(
                [
                    'company_id' => $company->id,
                    'stage' => 'proposed',
                ],
                [
                    'fascia_proposta' => $fasciaProposta,
                    'valore_stimato' => $valoreStimato,
                    'modalita_pagamento' => $modalitaPagamento,
                ]
            );
        }
    }
}
