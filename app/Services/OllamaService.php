<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaService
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

    public function parseCommand(string $prompt): array
    {
        $systemPrompt = <<<SYS
Estrai i dati dal messaggio e rispondi SOLO con un JSON in minuscolo.
REGOLE TASSATIVE:
1. Se il messaggio indica SOLO una categoria generica senza il nome proprio di una specifica azienda (es. "veterinario a rovigo", "bar ad adria", "gommisti"), imposta "ragione_sociale": null.
2. Non usare MAI valori fittizi o segnaposto (MAI "Nome Azienda", "Nome Cognome", "http://...", "Macro settore"). Usa null per ogni campo non presente nel messaggio.
Schema JSON:
{"action":"create","ragione_sociale":null,"forma_giuridica":null,"p_iva":null,"settore":null,"nicchia_merceologica":null,"comune":null,"sito_web":null,"referente":null}

Esempio input: "Aggiungi Plastica Veneta SRL a Rovigo, produce vasi da fiori, referente Marco Bianchi, sito https://plasticaveneta.it"
Esempio output: {"action":"create","ragione_sociale":"Plastica Veneta","forma_giuridica":"SRL","p_iva":null,"settore":"Materiali Plastici","nicchia_merceologica":"Produzione vasi da fiori","comune":"Rovigo","sito_web":"https://plasticaveneta.it","referente":"Marco Bianchi"}
SYS;

        try {
            $response = Http::timeout($this->timeout)
                ->post("{$this->url}/api/chat", [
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
                Log::info('KESTREL Ollama raw response', ['content' => $content]);
                if (is_string($content)) {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL Ollama exception', ['error' => $e->getMessage()]);
        }

        return [];
    }

    public function generateEmailDraft(Company $company, ?Contact $decisionMaker, Deal $deal): string
    {
        $contactName = $decisionMaker ? trim("{$decisionMaker->nome} {$decisionMaker->cognome}") : 'Titolare / Responsabile';
        $fullCompany = trim("{$company->ragione_sociale} {$company->forma_giuridica}");
        $businessFocus = trim("{$company->settore} - {$company->nicchia_merceologica}", ' -');

        $prompt = "Genera una bozza di email commerciale B2B personalizzata in italiano, pronta per Gmail.
Azienda: {$fullCompany}, Comune: {$company->indirizzo}, Settore e attività specifica: {$businessFocus}.
Destinatario: {$contactName}.
Note di contesto: {$company->riassunto}.
Proposta: {$deal->fascia_proposta}, Valore: {$deal->valore_stimato} EUR, Modalità: {$deal->modalita_pagamento}.
Scrivi Oggetto e Corpo dell'email facendo riferimento concreto alla loro attività specifica ({$company->nicchia_merceologica}).";

        try {
            $response = Http::timeout($this->timeout)
                ->post("{$this->url}/api/chat", [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'Sei un consulente B2B italiano concreto. Scrivi email brevi, mirate al settore del cliente, senza frasi fatte.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'stream' => false,
                ]);

            if ($response->successful()) {
                return $response->json('message.content') ?? '';
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL Ollama email error', ['error' => $e->getMessage()]);
        }

        return '';
    }

    public function extractCompanyData(string $text): array
    {
        $systemPrompt = "Estrai dal testo del documento aziendale i seguenti dati in formato JSON (se non presenti, metti null):
{\"p_iva\": \"...\", \"pec\": \"...\", \"indirizzo\": \"...\", \"stima_addetti\": 123, \"note_campo\": \"...\"}
Rispondi ESCLUSIVAMENTE con un oggetto JSON valido.";

        try {
            $response = Http::timeout($this->timeout)
                ->post("{$this->url}/api/chat", [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $text],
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
            Log::error('KESTREL Ollama extractCompanyData error', ['error' => $e->getMessage()]);
        }

        return [];
    }
}
