<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TelegramScoutService
{
    public function parseAndSave(string $rawText): array
    {
        $url = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $model = env('OLLAMA_MODEL', 'qwen2.5-coder:3b');
        $timeout = (int) env('OLLAMA_TIMEOUT', 120);

        $systemPrompt = <<<SYS
Sei un analista CRM B2B. Dal messaggio libero dell'utente estrai i dati aziendali e metti tutte le osservazioni extra in "note".
Rispondi SOLO con questo JSON esatto in minuscolo:
{"nome":"Nome","cognome":"Cognome","azienda":"Ragione Sociale senza forma giuridica","forma_giuridica":"Ditta Individuale|SNC|SAS|SRL|SRLS|SPA|Altro|null","p_iva":"null","telefono":"Numero","email":"null","comune":"Rovigo","settore":"Macro-settore","nicchia_merceologica":"Cosa fa/produce nello specifico","stima_addetti":null,"note":"Osservazioni libere"}

Esempio input: "Luigi Astolfi, Plastica Veneta SRL, 3331234567, auto rossa targata Padova, 15 dipendenti a Rovigo, produce vasi da fiori"
Esempio output: {"nome":"Luigi","cognome":"Astolfi","azienda":"Plastica Veneta","forma_giuridica":"SRL","p_iva":null,"telefono":"3331234567","email":null,"comune":"Rovigo","settore":"Materiali Plastici","nicchia_merceologica":"Produzione vasi da fiori","stima_addetti":15,"note":"Auto rossa targata Padova, 15 dipendenti"}
SYS;

        $parsed = [];
        try {
            $response = Http::timeout($timeout)->post("{$url}/api/chat", [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $rawText],
                ],
                'format' => 'json',
                'options' => ['temperature' => 0],
                'stream' => false,
            ]);

            if ($response->successful()) {
                $content = $response->json('message.content');
                Log::info('KESTREL Telegram Ollama raw', ['content' => $content]);
                $parsed = json_decode($content, true) ?: [];
            }
        } catch (\Throwable $e) {
            Log::error('KESTREL Telegram Ollama error', ['error' => $e->getMessage()]);
        }

        $nome = $this->clean($parsed['nome'] ?? null) ?? 'Contatto';
        $cognome = $this->clean($parsed['cognome'] ?? null) ?? 'Da Verificare';
        $azienda = $this->clean($parsed['azienda'] ?? null) ?? "Bozza {$nome} {$cognome}";
        $forma = $this->clean($parsed['forma_giuridica'] ?? null);
        $pIva = $this->clean($parsed['p_iva'] ?? null);
        $telefono = $this->clean($parsed['telefono'] ?? null);
        $email = $this->clean($parsed['email'] ?? null);
        $comune = $this->clean($parsed['comune'] ?? null) ?? 'Rovigo';
        $settore = $this->clean($parsed['settore'] ?? null);
        $nicchia = $this->clean($parsed['nicchia_merceologica'] ?? null);
        $note = $this->clean($parsed['note'] ?? null) ?? $rawText;
        $addetti = is_numeric($parsed['stima_addetti'] ?? null) ? (int) $parsed['stima_addetti'] : null;

        $contact = Contact::create([
            'nome' => $nome,
            'cognome' => $cognome,
            'email_personale' => $email,
            'cellulare_diretto' => $telefono,
            'note' => "Note campo: {$note}\n[Raw: {$rawText}]",
            'sorgente' => 'telegram_bot',
        ]);

        $company = Company::create([
            'ragione_sociale' => $azienda,
            'forma_giuridica' => $forma,
            'p_iva' => $pIva,
            'ateco' => 'DA_VERIFICARE',
            'settore' => $settore,
            'nicchia_merceologica' => $nicchia,
            'intestatario' => trim("{$nome} {$cognome}"),
            'indirizzo' => $comune,
            'telefono_centralino' => $telefono,
            'email_generica' => $email,
            'stima_addetti' => $addetti,
            'note_campo' => $note,
            'riassunto' => "[BOZZA DA VERIFICARE] {$note}",
        ]);

        $company->contacts()->attach($contact->id, [
            'role' => 'Titolare / Contatto Campo',
            'is_decision_maker' => true,
            'is_primary' => true,
            'status' => 'active',
        ]);

        return compact('contact', 'company', 'note');
    }

    private function clean($val): ?string
    {
        if (!is_scalar($val)) return null;
        $s = trim((string) $val);
        return ($s === '' || strtolower($s) === 'null') ? null : $s;
    }
}
