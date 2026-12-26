<?php

namespace App\Console\Commands;

use App\Http\Controllers\DashboardController;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\Contact;
use App\Services\OllamaService;
use App\Services\TelegramScoutService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class TelegramPollCommand extends Command
{
    protected $signature = 'telegram:poll';
    protected $description = 'Long-polling bot Telegram per ricerca singola, cattura lead e schede/documenti';

    public function handle(TelegramScoutService $scout): int
    {
        $token = env('TELEGRAM_BOT_TOKEN', env('TELEGRAM_TOKEN'));
        $allowedChatId = (string) env('TELEGRAM_CHAT_ID');
        if (!$token) {
            $this->error('TELEGRAM_BOT_TOKEN mancante nel .env');
            return 1;
        }
        $baseUrl = sprintf('https://%s/bot%s', 'api.telegram.org', $token);
        $offset = 0;
        $this->info("KESTREL Telegram Scout avviato...");

        while (true) {
            try {
                $res = Http::timeout(35)->get($baseUrl . '/getUpdates', ['offset' => $offset, 'timeout' => 25]);
                if ($res->successful()) {
                    foreach ($res->json('result', []) as $update) {
                        $offset = $update['update_id'] + 1;
                        $msg = $update['message'] ?? null;
                        if (!$msg || empty($msg['text'])) continue;
                        $chatId = (string) ($msg['chat']['id'] ?? '');
                        $text = trim($msg['text']);
                        if ($allowedChatId && $chatId !== $allowedChatId) continue;
                        if (!$allowedChatId && $chatId) $allowedChatId = $chatId;

                        if ($text === '/start' || $text === '/help') {
                            $this->reply($baseUrl, $chatId, "KESTREL Scout attivo!\n• /cerca <azienda> — Ricerca singola + OSINT\n• /scheda <azienda> — Scheda e allegati\n• /doc <id> — Scarica file allegato\n• /rubrica <nome> — Cerca contatto\n• Testo libero — Salva bozza lead");
                            continue;
                        }
                        if (preg_match('/^\/cerca(?:@\w+)?\s+(.+)$/i', $text, $m)) { $this->handleCercaCommand($baseUrl, $chatId, trim($m[1])); continue; }
                        if (preg_match('/^\/scheda(?:@\w+)?\s+(.+)$/i', $text, $m)) { $this->handleSchedaCommand($baseUrl, $chatId, trim($m[1])); continue; }
                        if (preg_match('/^\/doc(?:@\w+)?\s+(\d+)$/i', $text, $m)) { $this->handleDocCommand($baseUrl, $chatId, (int) $m[1]); continue; }
                        if (preg_match('/^\/rubrica(?:@\w+)?\s+(.+)$/i', $text, $m)) { $this->handleRubricaCommand($baseUrl, $chatId, trim($m[1])); continue; }

                        $data = $scout->parseAndSave($text);
                        $c = $data['contact']; $comp = $data['company'];
                        $this->reply($baseUrl, $chatId, "Bozza salvata!\nContatto: {$c->nome} {$c->cognome}\nTel: " . ($c->cellulare_diretto ?: 'N/D') . "\nAzienda: {$comp->ragione_sociale} ({$comp->indirizzo})\nNote: {$data['note']}");
                    }
                }
            } catch (\Throwable $e) {
                $this->error("Errore polling: " . $e->getMessage());
                sleep(3);
            }
        }
    }

    private function handleCercaCommand(string $baseUrl, string $chatId, string $prompt): void
    {
        $this->reply($baseUrl, $chatId, "Avvio Ricerca Singola per: \"{$prompt}\"...\nTi avviso qui a fine arricchimento.");
        try {
            $req = Request::create('/command', 'POST', ['prompt' => $prompt, 'search_mode' => 'single']);
            app(DashboardController::class)->executeCommand($req, app(OllamaService::class));
        } catch (\Throwable $e) {
            $this->reply($baseUrl, $chatId, "Errore /cerca: " . $e->getMessage());
        }
    }

    private function handleSchedaCommand(string $baseUrl, string $chatId, string $query): void
    {
        $companies = Company::with(['contacts', 'deals', 'documents'])->where('ragione_sociale', 'ilike', "%{$query}%")->limit(3)->get();
        if ($companies->isEmpty()) { $this->reply($baseUrl, $chatId, "Nessuna azienda trovata per '{$query}'."); return; }
        foreach ($companies as $comp) {
            $lock = $comp->is_locked ? ' [BLOCCATA]' : '';
            $lines = ["SCHEDA AZIENDA #{$comp->id}{$lock}", "{$comp->ragione_sociale}", "P.IVA: " . ($comp->p_iva ?: 'N/D') . " | Settore: " . ($comp->settore ?: 'N/D'), "Indirizzo: " . ($comp->indirizzo ?: 'N/D'), "Tel: " . ($comp->telefono_centralino ?: 'N/D') . " | Email: " . ($comp->email_generica ?: 'N/D'), "Sito: " . ($comp->sito_web ?: 'Assente')];
            if ($comp->contacts->isNotEmpty()) $lines[] = "Referenti: " . $comp->contacts->map(fn($c) => trim("{$c->nome} {$c->cognome}") . ($c->cellulare_diretto ? " ({$c->cellulare_diretto})" : ''))->implode(', ');
            if ($comp->deals->isNotEmpty()) $lines[] = "Trattative: " . $comp->deals->map(fn($d) => "{$d->title} [{$d->stage}]")->implode(' | ');
            if ($comp->descrizione_ai) $lines[] = "\nBrief AI:\n" . mb_substr($comp->descrizione_ai, 0, 500);
            if ($comp->documents->isNotEmpty()) {
                $lines[] = "\nDocumenti Allegati (usa /doc <ID>):";
                foreach ($comp->documents as $doc) $lines[] = "• /doc {$doc->id} — " . ($doc->title ?: basename($doc->file_path)) . " ({$doc->type})";
            } else { $lines[] = "\nDocumenti Allegati: Nessuno."; }
            $this->reply($baseUrl, $chatId, implode("\n", $lines));
        }
    }

    private function handleDocCommand(string $baseUrl, string $chatId, int $docId): void
    {
        $doc = CompanyDocument::with('company')->find($docId);
        if (!$doc) { $this->reply($baseUrl, $chatId, "Documento #{$docId} non trovato."); return; }
        $fullPath = Storage::disk('local')->exists($doc->file_path) ? Storage::disk('local')->path($doc->file_path) : (file_exists(storage_path('app/' . ltrim($doc->file_path, '/'))) ? storage_path('app/' . ltrim($doc->file_path, '/')) : $doc->file_path);
        if (!$fullPath || !file_exists($fullPath)) { $this->reply($baseUrl, $chatId, "File non trovato sul server per #{$docId}."); return; }
        Http::timeout(30)->attach('document', file_get_contents($fullPath), basename($fullPath))->post($baseUrl . '/sendDocument', ['chat_id' => $chatId, 'caption' => ($doc->title ?: basename($fullPath)) . ($doc->company ? " — {$doc->company->ragione_sociale}" : '')]);
    }

    private function handleRubricaCommand(string $baseUrl, string $chatId, string $query): void
    {
        $contacts = Contact::with('companies')->where(fn($q) => $q->where('nome', 'ilike', "%{$query}%")->orWhere('cognome', 'ilike', "%{$query}%"))->limit(5)->get();
        if ($contacts->isEmpty()) { $this->reply($baseUrl, $chatId, "Nessun contatto trovato per '{$query}'."); return; }
        $blocks = $contacts->map(fn($c) => "CONTATTO #{$c->id}: {$c->nome} {$c->cognome}\nTel: " . ($c->cellulare_diretto ?: 'N/D') . "\nEmail: " . ($c->email_personale ?: 'N/D') . "\nAziende: " . ($c->companies->pluck('ragione_sociale')->implode(', ') ?: 'Nessuna'))->toArray();
        $this->reply($baseUrl, $chatId, implode("\n\n", $blocks));
    }

    private function reply(string $baseUrl, string $chatId, string $text): void
    {
        Http::post($baseUrl . '/sendMessage', ['chat_id' => $chatId, 'text' => $text]);
    }
}
