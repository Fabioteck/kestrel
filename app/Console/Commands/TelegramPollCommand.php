<?php

namespace App\Console\Commands;

use App\Http\Controllers\DashboardController;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\Contact;
use App\Models\Deal;
use App\Services\OllamaService;
use App\Services\ProjectArtifactService;
use App\Services\TelegramScoutService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

class TelegramPollCommand extends Command
{
    protected $signature = 'telegram:poll';
    protected $description = 'Long-polling bot Telegram con Menu App, tastiera contestuale e azioni rapide';

    private array $pendingAction = [];

    public function handle(TelegramScoutService $scout): int
    {
        $token = env('TELEGRAM_BOT_TOKEN', env('TELEGRAM_TOKEN'));
        $allowedChatId = (string) env('TELEGRAM_CHAT_ID');
        if (!$token) {
            $this->error('TELEGRAM_BOT_TOKEN mancante nel .env');
            return 1;
        }

        $baseUrl = sprintf('https://%s/bot%s', 'api.telegram.org', $token);
        $this->registerBotMenu($baseUrl);

        $offset = 0;
        $this->info("KESTREL Telegram App avviata con menu contestuale...");

        while (true) {
            try {
                $res = Http::timeout(35)->get($baseUrl . '/getUpdates', [
                    'offset' => $offset,
                    'timeout' => 25,
                    'allowed_updates' => json_encode(['message', 'callback_query']),
                ]);

                if ($res->successful()) {
                    foreach ($res->json('result', []) as $update) {
                        $offset = $update['update_id'] + 1;

                        if (!empty($update['callback_query'])) {
                            $this->handleCallbackQuery($baseUrl, $update['callback_query'], $allowedChatId);
                            continue;
                        }

                        $msg = $update['message'] ?? null;
                        if (!$msg || empty($msg['text'])) {
                            continue;
                        }

                        $chatId = (string) ($msg['chat']['id'] ?? '');
                        $text = trim($msg['text']);

                        if ($allowedChatId && $chatId !== $allowedChatId) {
                            continue;
                        }
                        if (!$allowedChatId && $chatId) {
                            $allowedChatId = $chatId;
                        }

                        $this->routeMessage($baseUrl, $chatId, $text, $scout);
                    }
                }
            } catch (\Throwable $e) {
                $this->error("Errore polling: " . $e->getMessage());
                sleep(3);
            }
        }
    }

    private function registerBotMenu(string $baseUrl): void
    {
        Http::post($baseUrl . '/setMyCommands', [
            'commands' => [
                ['command' => 'menu', 'description' => 'Apri il menu principale stile App'],
                ['command' => 'cerca', 'description' => 'Ricerca singola + OSINT su un business'],
                ['command' => 'massiva', 'description' => 'Scoperta massiva aziende (es. Ristoranti a Rovigo)'],
                ['command' => 'scheda', 'description' => 'Consulta scheda azienda e allegati'],
                ['command' => 'rubrica', 'description' => 'Cerca un contatto in rubrica'],
                ['command' => 'approva', 'description' => 'Lista target proposti da approvare'],
                ['command' => 'jobs', 'description' => 'Monitora coda Redis, job attivi e completati'],
                ['command' => 'stato', 'description' => 'Stato code Redis, Ollama e worker'],
                ['command' => 'annulla', 'description' => 'Annulla operazione in corso'],
            ],
        ]);
    }

    private function mainKeyboard(): array
    {
        return [
            'keyboard' => [
                [['text' => '🔍 Ricerca Singola'], ['text' => '🌐 Ricerca Massiva']],
                [['text' => '🏢 Schede Aziende'], ['text' => '📇 Rubrica']],
                [['text' => '⏳ Target da Approvare'], ['text' => '📊 Stato Sistema']],
                [['text' => '📝 Cattura Lead da Strada'], ['text' => '⚙️ Jobs']],
            ],
            'resize_keyboard' => true,
            'is_persistent' => true,
        ];
    }

    private function cancelKeyboard(): array
    {
        return [
            'keyboard' => [
                [['text' => '❌ Annulla e torna al Menu']],
            ],
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
        ];
    }

    private function routeMessage(string $baseUrl, string $chatId, string $text, TelegramScoutService $scout): void
    {
        if (preg_match('/^\/(start|menu|help|annulla)(?:@\w+)?$/i', $text) || str_contains($text, 'Annulla e torna al Menu')) {
            unset($this->pendingAction[$chatId]);
            $this->reply(
                $baseUrl,
                $chatId,
                "🦅 *KESTREL Control Center*\nSeleziona un'operazione dal menu qui sotto oppure invia direttamente una nota rapida da strada:",
                $this->mainKeyboard()
            );
            return;
        }

        if (str_contains($text, 'Ricerca Singola')) {
            $this->pendingAction[$chatId] = 'cerca';
            $this->reply($baseUrl, $chatId, "🔍 *Ricerca Singola + OSINT*\nScrivi il nome dell'azienda e il comune (es. _Plastica Veneta SRL a Rovigo_):", $this->cancelKeyboard());
            return;
        }

        if (str_contains($text, 'Ricerca Massiva')) {
            $this->pendingAction[$chatId] = 'massiva';
            $this->reply($baseUrl, $chatId, "🌐 *Ricerca Massiva Web*\nScrivi settore e zona (es. _Ristoranti a Rovigo_ o _Parrucchieri ad Adria_):", $this->cancelKeyboard());
            return;
        }

        if (str_contains($text, 'Schede Aziende')) {
            $this->pendingAction[$chatId] = 'scheda';
            $recent = Company::latest()->limit(5)->get();
            $inline = [];
            foreach ($recent as $comp) {
                $inline[] = [['text' => "🏢 {$comp->ragione_sociale}", 'callback_data' => "scheda_id:{$comp->id}"]];
            }
            $this->reply(
                $baseUrl,
                $chatId,
                "🏢 *Consulta Scheda Azienda*\nScrivi parte del nome da cercare oppure tocca una delle ultime aziende inserite:",
                $this->cancelKeyboard(),
                ['inline_keyboard' => $inline]
            );
            return;
        }

        if (str_contains($text, 'Rubrica') && !str_starts_with($text, '/')) {
            $this->pendingAction[$chatId] = 'rubrica';
            $this->reply($baseUrl, $chatId, "📇 *Ricerca in Rubrica*\nScrivi nome, cognome o telefono del contatto:", $this->cancelKeyboard());
            return;
        }

        if (str_contains($text, 'Cattura Lead')) {
            $this->pendingAction[$chatId] = 'cattura';
            $this->reply($baseUrl, $chatId, "📝 *Cattura Rapida da Campo*\nScrivi tutto quello che sai sul prospect (nome, telefono, azienda, indirizzo, dettagli visivi). Lo elaboro con AI e lo metto nelle bozze:", $this->cancelKeyboard());
            return;
        }

        if (str_contains($text, 'Target da Approvare') || $text === '/approva') {
            unset($this->pendingAction[$chatId]);
            $this->handleApprovaList($baseUrl, $chatId);
            return;
        }

        if (str_contains($text, 'Jobs') || $text === '/jobs') {
            unset($this->pendingAction[$chatId]);
            $this->handleJobsCommand($baseUrl, $chatId);
            return;
        }

        if (str_contains($text, 'Stato Sistema') || $text === '/stato') {
            unset($this->pendingAction[$chatId]);
            $this->handleStatoCommand($baseUrl, $chatId);
            return;
        }

        if (preg_match('/^\/cerca(?:@\w+)?\s+(.+)$/i', $text, $m)) {
            unset($this->pendingAction[$chatId]);
            $this->handleCercaCommand($baseUrl, $chatId, trim($m[1]), 'single');
            return;
        }
        if (preg_match('/^\/massiva(?:@\w+)?\s+(.+)$/i', $text, $m)) {
            unset($this->pendingAction[$chatId]);
            $this->handleCercaCommand($baseUrl, $chatId, trim($m[1]), 'massive');
            return;
        }
        if (preg_match('/^\/scheda(?:@\w+)?\s+(.+)$/i', $text, $m)) {
            unset($this->pendingAction[$chatId]);
            $this->handleSchedaCommand($baseUrl, $chatId, trim($m[1]));
            return;
        }
        if (preg_match('/^\/doc(?:@\w+)?\s+(\d+)$/i', $text, $m)) {
            unset($this->pendingAction[$chatId]);
            $this->handleDocCommand($baseUrl, $chatId, (int) $m[1]);
            return;
        }
        if (preg_match('/^\/rubrica(?:@\w+)?\s+(.+)$/i', $text, $m)) {
            unset($this->pendingAction[$chatId]);
            $this->handleRubricaCommand($baseUrl, $chatId, trim($m[1]));
            return;
        }

        if (!empty($this->pendingAction[$chatId])) {
            $action = $this->pendingAction[$chatId];
            unset($this->pendingAction[$chatId]);

            match ($action) {
                'cerca' => $this->handleCercaCommand($baseUrl, $chatId, $text, 'single'),
                'massiva' => $this->handleCercaCommand($baseUrl, $chatId, $text, 'massive'),
                'scheda' => $this->handleSchedaCommand($baseUrl, $chatId, $text),
                'rubrica' => $this->handleRubricaCommand($baseUrl, $chatId, $text),
                default => $this->handleCatturaLead($baseUrl, $chatId, $text, $scout),
            };
            return;
        }

        if (str_starts_with($text, '/')) { $this->reply($baseUrl, $chatId, "⚠️ Comando non riconosciuto. Usa /menu per aprire i comandi.", $this->mainKeyboard()); return; }
        $this->handleCatturaLead($baseUrl, $chatId, $text, $scout);
    }

    private function handleCallbackQuery(string $baseUrl, array $cb, string $allowedChatId): void
    {
        $cbId = $cb['id'];
        $chatId = (string) ($cb['message']['chat']['id'] ?? '');
        $data = $cb['data'] ?? '';

        if ($allowedChatId && $chatId !== $allowedChatId) {
            return;
        }

        Http::post($baseUrl . '/answerCallbackQuery', ['callback_query_id' => $cbId]);

        if ($data === 'refresh_jobs') {
            $this->handleJobsCommand($baseUrl, $chatId);
            return;
        }
        if ($data === 'retry_failed_jobs') {
            \Illuminate\Support\Facades\Artisan::call('queue:retry', ['id' => 'all']);
            $this->reply($baseUrl, $chatId, "🔁 Tutti i job falliti sono stati rimessi in coda Redis!", $this->mainKeyboard());
            return;
        }
        if (str_starts_with($data, 'scheda_id:')) {
            $id = (int) substr($data, 10);
            $comp = Company::with(['contacts', 'deals', 'documents'])->find($id);
            if ($comp) {
                unset($this->pendingAction[$chatId]);
                $this->sendCompanyCard($baseUrl, $chatId, $comp);
            }
            return;
        }

        if (str_starts_with($data, 'doc_id:')) {
            $docId = (int) substr($data, 7);
            $this->handleDocCommand($baseUrl, $chatId, $docId);
            return;
        }

        if (str_starts_with($data, 'approve_deal:')) {
            $dealId = (int) substr($data, 13);
            $deal = Deal::with('company')->find($dealId);
            if (!$deal) {
                $this->reply($baseUrl, $chatId, "⚠️ Deal #{$dealId} non trovato.", $this->mainKeyboard());
                return;
            }
            try {
                app(DashboardController::class)->approveDeal($deal, app(ProjectArtifactService::class));
                $compName = $deal->company->ragione_sociale ?? "Deal #{$dealId}";
                $this->reply($baseUrl, $chatId, "✅ *Target Approvato!*\nAzienda: *{$compName}*\nArtefatti (PDF Audit, Proposta e Bozza Email) generati nella cartella di progetto.", $this->mainKeyboard());
            } catch (\Throwable $e) {
                $this->reply($baseUrl, $chatId, "❌ Errore approvazione: " . $e->getMessage(), $this->mainKeyboard());
            }
        }
    }

    private function handleCatturaLead(string $baseUrl, string $chatId, string $text, TelegramScoutService $scout): void
    {
        $data = $scout->parseAndSave($text);
        $c = $data['contact'];
        $comp = $data['company'];
        $this->reply(
            $baseUrl,
            $chatId,
            "✅ *Bozza Lead Salvata!*\n• *Contatto:* {$c->nome} {$c->cognome}\n• *Tel:* " . ($c->cellulare_diretto ?: 'N/D') . "\n• *Azienda:* {$comp->ragione_sociale} ({$comp->indirizzo})\n• *Note:* {$data['note']}",
            $this->mainKeyboard(),
            ['inline_keyboard' => [[['text' => '🏢 Apri Scheda Appena Creata', 'callback_data' => "scheda_id:{$comp->id}"]]]]
        );
    }

    private function handleCercaCommand(string $baseUrl, string $chatId, string $prompt, string $mode): void
    {
        $label = $mode === 'massive' ? 'Ricerca Massiva Web' : 'Ricerca Singola + OSINT';
        $this->reply($baseUrl, $chatId, "🚀 Avvio *{$label}* per: \"*{$prompt}*\"...\nTi avviso qui appena l'elaborazione è terminata.", $this->mainKeyboard());
        try {
            $payload = ['prompt' => $prompt, 'search_mode' => $mode];
            if ($mode === 'massive') {
                $payload['limit'] = 5;
            }
            $req = Request::create('/command', 'POST', $payload);
            app(DashboardController::class)->executeCommand($req, app(OllamaService::class));
        } catch (\Throwable $e) {
            $this->reply($baseUrl, $chatId, "❌ Errore ricerca: " . $e->getMessage(), $this->mainKeyboard());
        }
    }

    private function handleSchedaCommand(string $baseUrl, string $chatId, string $query): void
    {
        $companies = Company::with(['contacts', 'deals', 'documents'])
            ->where('ragione_sociale', 'ilike', "%{$query}%")
            ->limit(3)
            ->get();

        if ($companies->isEmpty()) {
            $this->reply($baseUrl, $chatId, "Nessuna azienda trovata per '*{$query}*'.", $this->mainKeyboard());
            return;
        }

        foreach ($companies as $comp) {
            $this->sendCompanyCard($baseUrl, $chatId, $comp);
        }
    }

    private function sendCompanyCard(string $baseUrl, string $chatId, Company $comp): void
    {
        $lock = $comp->is_locked ? ' 🔒' : '';
        $lines = [
            "🏢 *SCHEDA #{$comp->id}: {$comp->ragione_sociale}*{$lock}",
            "• *P.IVA:* " . ($comp->p_iva ?: 'N/D') . " | *Settore:* " . ($comp->settore ?: 'N/D'),
            "• *Indirizzo:* " . ($comp->indirizzo ?: 'N/D'),
            "• *Tel:* " . ($comp->telefono_centralino ?: 'N/D') . " | *Email:* " . ($comp->email_generica ?: 'N/D'),
            "• *Sito:* " . ($comp->sito_web ?: 'Assente'),
        ];

        if ($comp->contacts->isNotEmpty()) {
            $lines[] = "• *Referenti:* " . $comp->contacts->map(fn($c) => trim("{$c->nome} {$c->cognome}") . ($c->cellulare_diretto ? " ({$c->cellulare_diretto})" : ''))->implode(', ');
        }
        if ($comp->deals->isNotEmpty()) {
            $lines[] = "• *Trattative:* " . $comp->deals->map(fn($d) => "{$d->title} [{$d->stage}]")->implode(' | ');
        }
        if ($comp->descrizione_ai) {
            $lines[] = "\n*Brief AI:*\n" . mb_substr($comp->descrizione_ai, 0, 500);
        }

        $inlineButtons = [];
        if ($comp->documents->isNotEmpty()) {
            $lines[] = "\n📎 *Documenti Allegati:*";
            foreach ($comp->documents as $doc) {
                $docTitle = $doc->title ?: basename($doc->file_path);
                $lines[] = "• {$docTitle} ({$doc->type})";
                $inlineButtons[] = [['text' => "📥 Scarica: {$docTitle}", 'callback_data' => "doc_id:{$doc->id}"]];
            }
        }

        $extra = !empty($inlineButtons) ? ['inline_keyboard' => $inlineButtons] : null;
        $this->reply($baseUrl, $chatId, implode("\n", $lines), $this->mainKeyboard(), $extra);
    }

    private function handleApprovaList(string $baseUrl, string $chatId): void
    {
        $deals = Deal::with('company')
            ->whereIn('stage', ['proposto', 'proposed', 'bozza', 'pending'])
            ->latest()
            ->limit(5)
            ->get();

        if ($deals->isEmpty()) {
            $this->reply($baseUrl, $chatId, "✅ Nessun target in attesa di approvazione al momento.", $this->mainKeyboard());
            return;
        }

        foreach ($deals as $deal) {
            $comp = $deal->company;
            $name = $comp ? $comp->ragione_sociale : $deal->title;
            $val = number_format((float) $deal->estimated_value, 2, ',', '.');
            $text = "⏳ *Target Proposto*\n• *Azienda:* {$name}\n• *Proposta:* € {$val} ({$deal->payment_mode})";
            $inline = [
                'inline_keyboard' => [[
                    ['text' => '✅ Approva 1-Click', 'callback_data' => "approve_deal:{$deal->id}"],
                    ['text' => '🏢 Vedi Scheda', 'callback_data' => "scheda_id:" . ($comp->id ?? 0)],
                ]],
            ];
            $this->reply($baseUrl, $chatId, $text, $this->mainKeyboard(), $inline);
        }
    }

    private function handleJobsCommand(string $baseUrl, string $chatId): void
    {
        $pending = 0;
        try {
            $pending = Queue::size('default');
        } catch (\Throwable $e) {
        }
        $completed = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0);
        $failed = DB::table('failed_jobs')->count();
        $workerUp = trim((string) @shell_exec('pgrep -f "artisan queue:work" 2>/dev/null')) !== '';

        $recentCompanies = Company::latest('updated_at')->limit(3)->get();
        $recentLines = $recentCompanies->map(function ($c) {
            $t = $c->updated_at ? $c->updated_at->setTimezone('Europe/Rome')->format('H:i') : '--:--';
            return "  • [{$t}] {$c->ragione_sociale}";
        })->implode("\n");

        $lines = [
            "⚙️ *Monitoraggio Jobs & Coda Redis*",
            "• *Worker Redis:* " . ($workerUp ? '🟢 Attivo' : '🔴 Spento'),
            "• *In Coda / Elaborazione:* {$pending}",
            "• *Completati:* {$completed}",
            "• *Falliti:* {$failed}",
            "\n🕒 *Ultime schede aggiornate:*",
            $recentLines ?: "  • Nessuna",
        ];

        $buttons = [
            [['text' => '🔄 Aggiorna Coda', 'callback_data' => 'refresh_jobs']],
        ];
        if ($failed > 0) {
            $buttons[0][] = ['text' => '🔁 Riprova Falliti', 'callback_data' => 'retry_failed_jobs'];
        }

        $this->reply($baseUrl, $chatId, implode("\n", $lines), $this->mainKeyboard(), ['inline_keyboard' => $buttons]);
    }

    private function handleStatoCommand(string $baseUrl, string $chatId): void
    {
        $queueSize = 0;
        try {
            $queueSize = Queue::size('default');
        } catch (\Throwable $e) {
        }
        $failed = DB::table('failed_jobs')->count();
        $companiesCount = Company::count();
        $contactsCount = Contact::count();

        $ollamaUrl = rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/');
        $ollamaOk = false;
        try {
            $ollamaOk = Http::timeout(2)->get("{$ollamaUrl}/api/tags")->successful();
        } catch (\Throwable $e) {
        }

        $statusText = implode("\n", [
            "📊 *Stato KESTREL Live*",
            "• *Ollama Mac M1:* " . ($ollamaOk ? '🟢 Online' : '🔴 Irraggiungibile'),
            "• *Job in Coda Redis:* {$queueSize}",
            "• *Job Falliti:* {$failed}",
            "• *Aziende in DB:* {$companiesCount}",
            "• *Contatti Rubrica:* {$contactsCount}",
        ]);

        $this->reply($baseUrl, $chatId, $statusText, $this->mainKeyboard());
    }

    private function handleDocCommand(string $baseUrl, string $chatId, int $docId): void
    {
        $doc = CompanyDocument::with('company')->find($docId);
        if (!$doc) {
            $this->reply($baseUrl, $chatId, "Documento #{$docId} non trovato.", $this->mainKeyboard());
            return;
        }
        $fullPath = Storage::disk('local')->exists($doc->file_path)
            ? Storage::disk('local')->path($doc->file_path)
            : (file_exists(storage_path('app/' . ltrim($doc->file_path, '/'))) ? storage_path('app/' . ltrim($doc->file_path, '/')) : $doc->file_path);

        if (!$fullPath || !file_exists($fullPath)) {
            $this->reply($baseUrl, $chatId, "File non trovato sul server per #{$docId}.", $this->mainKeyboard());
            return;
        }

        Http::timeout(30)
            ->attach('document', file_get_contents($fullPath), basename($fullPath))
            ->post($baseUrl . '/sendDocument', [
                'chat_id' => $chatId,
                'caption' => ($doc->title ?: basename($fullPath)) . ($doc->company ? " — {$doc->company->ragione_sociale}" : ''),
            ]);
    }

    private function handleRubricaCommand(string $baseUrl, string $chatId, string $query): void
    {
        $contacts = Contact::with('companies')
            ->where(fn($q) => $q->where('nome', 'ilike', "%{$query}%")->orWhere('cognome', 'ilike', "%{$query}%")->orWhere('cellulare_diretto', 'ilike', "%{$query}%"))
            ->limit(5)
            ->get();

        if ($contacts->isEmpty()) {
            $this->reply($baseUrl, $chatId, "Nessun contatto trovato per '*{$query}*'.", $this->mainKeyboard());
            return;
        }

        $blocks = $contacts->map(fn($c) => "📇 *{$c->nome} {$c->cognome}* (#{$c->id})\n• *Tel:* " . ($c->cellulare_diretto ?: 'N/D') . "\n• *Email:* " . ($c->email_personale ?: 'N/D') . "\n• *Aziende:* " . ($c->companies->pluck('ragione_sociale')->implode(', ') ?: 'Nessuna'))->toArray();
        $this->reply($baseUrl, $chatId, implode("\n\n", $blocks), $this->mainKeyboard());
    }

    private function reply(string $baseUrl, string $chatId, string $text, ?array $keyboard = null, ?array $inline = null): void
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'Markdown',
        ];

        if ($inline) {
            $payload['reply_markup'] = json_encode($inline);
        } elseif ($keyboard) {
            $payload['reply_markup'] = json_encode($keyboard);
        }

        $res = Http::post($baseUrl . '/sendMessage', $payload);

        if (!$res->successful()) {
            unset($payload['parse_mode']);
            Http::post($baseUrl . '/sendMessage', $payload);
        }
    }
}
