<?php

namespace App\Jobs;

use App\Models\Company;
use App\Services\CompanyAuditService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RunCompanyAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Company $company)
    {
    }

    public function handle(CompanyAuditService $auditService): void
    {
        $auditService->run($this->company);

        $token = env('TELEGRAM_BOT_TOKEN');
        $chatId = env('TELEGRAM_CHAT_ID');

        if ($token && $chatId) {
            $this->company->refresh();
            $score = $this->company->scores()->latest('evaluated_at')->first();
            $deal = $this->company->deals()->where('stage', 'proposed')->latest()->first();
            $contacts = $this->company->contacts;

            $msg = "Audit completato: {$this->company->ragione_sociale}"
                 . ($this->company->forma_giuridica ? " ({$this->company->forma_giuridica})" : "") . "\n"
                 . "P.IVA: " . ($this->company->p_iva ?? 'N/D') . "\n"
                 . "Comune: " . ($this->company->indirizzo ?? 'N/D') . "\n"
                 . "Settore: " . ($this->company->settore ?? 'Generico') . "\n";

            if ($score) {
                $msg .= "Gap digitale: {$score->gap_score}/100 | Stato: {$score->stato_reale} | Potenziale: {$score->potenziale}\n";
            }

            if ($contacts->isNotEmpty()) {
                $msg .= "Contatti rilevati:\n";
                foreach ($contacts as $c) {
                    $msg .= "- {$c->nome} {$c->cognome}";
                    if ($c->email_personale) $msg .= " ({$c->email_personale})";
                    if ($c->cellulare_diretto) $msg .= " [{$c->cellulare_diretto}]";
                    $msg .= "\n";
                }
            } else {
                if ($this->company->email_generica) {
                    $msg .= "Email: {$this->company->email_generica}\n";
                }
                if ($this->company->telefono_centralino) {
                    $msg .= "Tel: {$this->company->telefono_centralino}\n";
                }
            }

            if ($deal) {
                $msg .= "Deal proposto: EUR " . number_format((float) $deal->valore_stimato, 2, ',', '.')
                      . " ({$deal->fascia_proposta} - {$deal->modalita_pagamento})\n"
                      . "Apri dashboard per approvare con 1-click.";
            } else {
                $msg .= "Nessun deal proposto al momento.";
            }

            try {
                $url = sprintf('https://%s/bot%s/sendMessage', 'api.telegram.org', $token);
                Http::timeout(15)->post($url, [
                    'chat_id' => $chatId,
                    'text' => $msg,
                ]);
            } catch (\Throwable $e) {
                Log::error('KESTREL Telegram notify error', ['error' => $e->getMessage()]);
            }
        }

        try {
            \Illuminate\Support\Facades\Cache::increment('kestrel:stats:jobs_completed');
        } catch (\Throwable $e) {
            $val = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0) + 1;
            \Illuminate\Support\Facades\Cache::forever('kestrel:stats:jobs_completed', $val);
        }
    }
}
