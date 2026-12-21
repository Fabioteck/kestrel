<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\CompanyDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ProjectArtifactService
{
    protected OllamaService $ollamaService;

    public function __construct(OllamaService $ollamaService)
    {
        $this->ollamaService = $ollamaService;
    }

    public function generateForDeal(Deal $deal): void
    {
        // 1. Mark deal as audited / approved
        $deal->update([
            'stage' => 'audited',
            'approved_at' => Carbon::now(),
        ]);

        $company = $deal->company;
        $slug = Str::slug($company->ragione_sociale);
        $folderName = "projects/{$company->id}-{$slug}";
        
        Storage::disk('local')->makeDirectory("{$folderName}/01-audit");
        Storage::disk('local')->makeDirectory("{$folderName}/02-proposte");
        Storage::disk('local')->makeDirectory("{$folderName}/03-materiali");
        Storage::disk('local')->makeDirectory("{$folderName}/04-allegati-cliente");

        $yearMonth = Carbon::now()->format('Y-m');

        // 2. Audit Report
        $latestSnapshot = $company->snapshots()->latest('checked_at')->first();
        $latestScore = $company->scores()->latest('evaluated_at')->first();

        $auditHtml = "<h1>Audit Report - {$company->ragione_sociale}</h1>"
            . "<p>Data: " . Carbon::now()->toDateTimeString() . "</p>"
            . "<p>P.IVA: {$company->p_iva} | ATECO: {$company->ateco}</p>"
            . "<hr>"
            . "<h3>Metriche Tecniche</h3>"
            . "<ul>"
            . "<li>HTTP Status: " . ($latestSnapshot?->http_status ?? 'N/D') . "</li>"
            . "<li>SSL Valido: " . ($latestSnapshot?->has_valid_ssl ? 'Sì' : 'No') . "</li>"
            . "<li>Mobile Friendly: " . ($latestSnapshot?->is_mobile_friendly ? 'Sì' : 'No') . "</li>"
            . "<li>Tempo di Caricamento: " . ($latestSnapshot?->load_time_ms ?? 'N/D') . " ms</li>"
            . "</ul>"
            . "<h3>Valutazione Score</h3>"
            . "<p>Gap Score: " . ($latestScore?->gap_score ?? 'N/D') . "/100</p>"
            . "<p>Stato Reale: " . ($latestScore?->stato_reale ?? 'N/D') . "</p>"
            . "<p>Potenziale: " . ($latestScore?->potenziale ?? 'N/D') . "</p>";

        $auditFileName = "01-audit/audit-{$yearMonth}.html";
        Storage::disk('local')->put("{$folderName}/{$auditFileName}", $auditHtml);

        CompanyDocument::create([
            'company_id' => $company->id,
            'deal_id' => $deal->id,
            'type' => 'audit_report',
            'file_path' => "{$folderName}/{$auditFileName}",
            'version' => 1,
            'generated_at' => Carbon::now(),
        ]);

        // 3. Proposta commerciale con listino
        $propostaHtml = "<h1>Proposta Commerciale - {$company->ragione_sociale}</h1>"
            . "<p>Fascia Proposta: {$deal->fascia_proposta}</p>"
            . "<p>Valore Stimato: € " . number_format($deal->valore_stimato, 2, ',', '.') . "</p>"
            . "<p>Modalità Pagamento: {$deal->modalita_pagamento}</p>"
            . "<hr>"
            . "<h3>Listino di Riferimento</h3>"
            . "<ul>"
            . "<li><strong>Fascia 1 (Vetrina):</strong> ~1000€ una tantum / 1500€ anno</li>"
            . "<li><strong>Fascia 2 (Custom):</strong> 2000€ - 5000€</li>"
            . "<li><strong>Fascia 3 (ERP / Enterprise):</strong> 3000€ - 5000€/anno o 1500€ x 3 anni</li>"
            . "</ul>";

        $sanitizedFascia = Str::slug($deal->fascia_proposta);
        $propostaFileName = "02-proposte/proposta-{$sanitizedFascia}.html";
        Storage::disk('local')->put("{$folderName}/{$propostaFileName}", $propostaHtml);

        CompanyDocument::create([
            'company_id' => $company->id,
            'deal_id' => $deal->id,
            'type' => 'proposal',
            'file_path' => "{$folderName}/{$propostaFileName}",
            'version' => 1,
            'generated_at' => Carbon::now(),
        ]);

        // 4. Bozza email
        $decisionMaker = $company->contacts()->wherePivot('is_decision_maker', true)->first() 
            ?? $company->contacts()->first();

        $emailDraft = '';
        if ($decisionMaker) {
            $emailDraft = $this->ollamaService->generateEmailDraft($company, $decisionMaker, $deal);
        }

        if (empty($emailDraft)) {
            $emailDraft = "Oggetto: Opportunità di digitalizzazione e crescita per {$company->ragione_sociale}\n\n"
                . "Gentile " . ($decisionMaker ? "{$decisionMaker->nome} {$decisionMaker->cognome}" : "Titolare") . ",\n\n"
                . "Abbiamo analizzato la presenza digitale di {$company->ragione_sociale} evidenziando importanti margini di miglioramento.\n"
                . "Proponiamo la soluzione {$deal->fascia_proposta} per un valore stimato di € " . number_format($deal->valore_stimato, 2, ',', '.') . " ({$deal->modalita_pagamento}).\n\n"
                . "Restiamo a disposizione per un breve confronto.\n\nCordiali saluti.";
        }

        $emailFileName = "03-materiali/bozza-email.txt";
        Storage::disk('local')->put("{$folderName}/{$emailFileName}", $emailDraft);

        CompanyDocument::create([
            'company_id' => $company->id,
            'deal_id' => $deal->id,
            'type' => 'email_draft',
            'file_path' => "{$folderName}/{$emailFileName}",
            'version' => 1,
            'generated_at' => Carbon::now(),
        ]);
    }
}
