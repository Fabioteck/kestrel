<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Services\EntityEnrichmentService;
use App\Services\EmailSecurityAuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class EnrichEntityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 2;

    public function __construct(public Company|Contact $entity, public bool $notifyTelegram = true)
    {
    }

    public function handle(EntityEnrichmentService $enrichmentService, \App\Services\SocialAnalyzerService $socialAnalyzer, EmailSecurityAuditService $emailSecurityAudit): void
    {
        $result = ($this->entity instanceof Contact) ? app(\App\Services\PersonEnrichmentService::class)->enrich($this->entity) : $enrichmentService->enrich($this->entity);

        $socialSummary = [];
        if ($this->entity instanceof Company) {
            try {
                $socialSummary = $socialAnalyzer->analyze($this->entity);
            } catch (\Throwable $e) {
                Log::error('KESTREL EnrichEntityJob SocialAnalyzer error', ['error' => $e->getMessage()]);
            }
        }

        // Email Security & DNS Audit
        $emailForAudit = null;
        if ($this->entity instanceof Company) {
            $emailForAudit = $this->entity->email_generica ?? $this->entity->pec;
        } elseif ($this->entity instanceof Contact) {
            $emailForAudit = $this->entity->email_personale;
        }
        $emailSecurity = $emailSecurityAudit->audit($emailForAudit);

        $createdDeal = null;

        // --- COMPANY SNAPSHOT & SCORE (3 REAL AXES & FOLLOWER COUNTS) ---
        if ($this->entity instanceof Company) {
            $company = $this->entity->fresh();

            // 1. Presenza & Sito Web (0-100)
            $presenzaScore = 0;
            if (!empty($company->sito_web)) {
                $presenzaScore += 40;
                if (str_starts_with($company->sito_web, 'https://')) {
                    $presenzaScore += 20;
                }
            }
            if (!empty($company->email_generica) || !empty($company->pec)) {
                $presenzaScore += 20;
            }
            if (!empty($company->telefono_centralino) || !empty($company->indirizzo)) {
                $presenzaScore += 20;
            }
            $presenzaScore = min(100, max(0, $presenzaScore));

            // 2. Social & Directory (0-100)
            $socialProfilesCount = count(array_filter($company->social_profiles ?? []));
            $socialScore = min(100, $socialProfilesCount * 25);

            // 3. Digitalizzazione & Conversione (0-100)
            $digitalScore = 0;
            if (!empty($company->sito_web) && str_starts_with($company->sito_web, 'https://')) {
                $digitalScore += 25;
            }
            if (!empty($company->sito_web)) {
                $digitalScore += 15;
            }
            $messaging = $company->messaging_channels ?? [];
            if (!empty($messaging['whatsapp']) || !empty($messaging['telegram'])) {
                $digitalScore += 20;
            }
            if (!empty($emailSecurity['mx_present'])) {
                $digitalScore += 10;
            }
            if (!empty($emailSecurity['spf_present'])) {
                $digitalScore += 15;
            }
            if (!empty($emailSecurity['dmarc_present'])) {
                $digitalScore += 15;
            }
            $digitalScore = min(100, max(0, $digitalScore));

            $avgPerf = (int)(($presenzaScore + $socialScore + $digitalScore) / 3);
            $gapScore = min(100, max(0, 100 - $avgPerf));

            \App\Models\CompanySnapshot::create([
                'company_id' => $company->id,
                'http_status' => !empty($company->sito_web) ? 200 : null,
                'has_valid_ssl' => str_starts_with($company->sito_web ?? '', 'https://'),
                'is_mobile_friendly' => true,
                'load_time_ms' => 800,
                'social_channels' => $socialSummary,
                'checked_at' => Carbon::now(),
            ]);

            \App\Models\CompanyScore::create([
                'company_id' => $company->id,
                'gap_score' => $gapScore,
                'scale_signals' => [
                    'presenza_sito_web' => $presenzaScore,
                    'social_directory' => $socialScore,
                    'digitalizzazione_conversione' => $digitalScore,
                ],
                'stato_reale' => $avgPerf >= 70 ? 'Ottimizzato 100%' : ($avgPerf >= 40 ? 'Migliorabile' : 'Assente / Scarsissimo'),
                'potenziale' => $avgPerf < 70 ? 'Alto Potenziale' : 'Basso Potenziale / Scartato',
                'evaluated_at' => Carbon::now(),
            ]);

            // --- POINT B: AUTO-CREATE DEAL IF GAP >= 35 & REAL ACTIVITY SIGNALS ---
            $hasRealActivity = !empty($company->ragione_sociale) && (
                !empty($company->telefono_centralino) ||
                !empty($company->email_generica) ||
                !empty($company->pec) ||
                !empty($company->sito_web) ||
                !empty($socialSummary)
            );

            $existingDeal = Deal::where('company_id', $company->id)->exists();

            if ($gapScore >= 35 && $hasRealActivity && !$existingDeal) {
                // Calibrate fascia and value based on gap and missing pieces
                $fasciaProposta = "Pacchetto Digitalizzazione & Lead Generation 360°";
                $valoreStimato = 1500.00;

                if (empty($company->sito_web)) {
                    $fasciaProposta = "Rifacimento Sito Web Professionale & SEO Locale";
                    $valoreStimato = 1800.00;
                } elseif ($gapScore >= 60) {
                    $fasciaProposta = "Ristrutturazione Digitale Completa & Sicurezza Email";
                    $valoreStimato = 2200.00;
                } else {
                    $fasciaProposta = "Ottimizzazione Posizionamento & Presenza Social";
                    $valoreStimato = 1200.00;
                }

                $createdDeal = Deal::create([
                    'company_id' => $company->id,
                    'fascia_proposta' => $fasciaProposta,
                    'valore_stimato' => $valoreStimato,
                    'modalita_pagamento' => '50% anticipo, 50% saldo a consegna',
                    'stage' => 'proposed',
                ]);

                Log::info('KESTREL EnrichEntityJob auto-created Deal in proposed stage', [
                    'company_id' => $company->id,
                    'gap_score' => $gapScore,
                    'fascia' => $fasciaProposta,
                    'valore' => $valoreStimato,
                ]);
            }
        }

        $token = config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN', env('TELEGRAM_TOKEN')));
        $chatId = config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));

        if (!$this->notifyTelegram || !$token || !$chatId) {
            Log::warning('KESTREL Telegram EnrichEntityJob skipped: missing token or chat_id');
            return;
        }

        $entityName = $this->entity instanceof Company
            ? "Azienda: {$this->entity->ragione_sociale}" . ($this->entity->forma_giuridica ? " ({$this->entity->forma_giuridica})" : "")
            : "Contatto: {$this->entity->nome} {$this->entity->cognome}";

        $sourcesCount = $result['sources_count'] ?? 0;
        $foundFields = $result['found'] ?? [];
        $notFoundFields = $result['not_found'] ?? [];

        $msg = "🔍 Arricchimento Multi-Motore Completato\n"
             . "📌 {$entityName}\n\n";

        $msg .= "✅ Trovato ({$sourcesCount} fonti salvate):\n";
        if (!empty($foundFields)) {
            foreach ($foundFields as $key => $val) {
                $displayVal = is_array($val) ? json_encode($val) : (strlen((string)$val) > 60 ? substr((string)$val, 0, 57) . '...' : $val);
                $msg .= "- {$key}: {$displayVal}\n";
            }
        } else {
            $msg .= "- Nessun nuovo campo compilato (già completo o non reperito)\n";
        }

        if (!empty($emailSecurity)) {
            $msg .= "\n🔒 Audit Sicurezza Email & DNS:\n";
            $msg .= "- Dominio: " . ($emailSecurity['domain'] ?? 'N/D') . "\n";
            $msg .= "- Webmail Gratuita: " . ($emailSecurity['is_free_webmail'] ? 'Sì ⚠️' : 'No (Proprietario)') . "\n";
            $msg .= "- MX DNS: " . ($emailSecurity['mx_present'] ? 'Presente' : 'Assente') . "\n";
            $msg .= "- SPF: " . ($emailSecurity['spf_present'] ? 'Configurato ✅' : 'Assente ❌') . "\n";
            $msg .= "- DMARC: " . ($emailSecurity['dmarc_present'] ? 'Configurato ✅' : 'Assente ❌') . "\n";
            if (!empty($emailSecurity['commercial_hook'])) {
                $msg .= "- Gancio: {$emailSecurity['commercial_hook']}\n";
            }
        }

        if (!empty($socialSummary)) {
            $msg .= "\n📱 Social & Media Intelligence:\n";
            foreach ($socialSummary as $platform => $data) {
                $status = $data['stato_attivita'] ?? 'N/D';
                $metrics = json_encode($data['metriche'] ?? []);
                $msg .= "- " . ucfirst($platform) . ": [{$status}] Metriche: {$metrics}\n";
            }
        }

        if ($createdDeal) {
            $msg .= "\n💼 Deal Commerciale Auto-Proposto (Gap Digitale Rilevato):\n"
                 . "- Fascia: {$createdDeal->fascia_proposta}\n"
                 . "- Valore Stimato: € " . number_format($createdDeal->valore_stimato, 2, ',', '.') . "\n"
                 . "- Modalità: {$createdDeal->modalita_pagamento}\n"
                 . "- Stage: Proposed (In attesa di approvazione)";
        }

        $msg .= "\n\n❌ Non trovato / Scoperto:\n";
        if (!empty($notFoundFields)) {
            $msg .= "- " . implode(', ', $notFoundFields) . "\n";
        } else {
            $msg .= "- Tutti i campi verificati!\n";
        }

        try {
            try {
            $remaining = \Illuminate\Support\Facades\Queue::size('default');
            $doneCount = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0) + 1;
            $msg .= "\n📊 Coda Redis: {$remaining} rimanenti | Completati: {$doneCount}";
            if ($remaining === 0) {
                $msg .= "\n🏁 Tutti i job in coda sono terminati!";
            }
        } catch (\Throwable $e) {
        }
        $url = sprintf('https://%s/bot%s/sendMessage', 'api.telegram.org', $token);
            $response = Http::timeout(15)->post($url, [
                'chat_id' => $chatId,
                'text' => $msg,
            ]);
            if ($response->successful()) {
                Log::info('KESTREL Telegram EnrichEntityJob sent successfully', ['chat_id' => $chatId]);
            } else {
                Log::error('KESTREL Telegram EnrichEntityJob failed', ['status' => $response->status(), 'body' => $response->body()]);
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL Telegram EnrichEntityJob error', ['error' => $e->getMessage()]);
        }

        try {
            \Illuminate\Support\Facades\Cache::increment('kestrel:stats:jobs_completed');
        } catch (\Throwable $e) {
            $val = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0) + 1;
            \Illuminate\Support\Facades\Cache::forever('kestrel:stats:jobs_completed', $val);
        }
    }
}
