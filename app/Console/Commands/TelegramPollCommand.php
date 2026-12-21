<?php

namespace App\Console\Commands;

use App\Services\TelegramScoutService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TelegramPollCommand extends Command
{
    protected $signature = 'telegram:poll';
    protected $description = 'Ascolta in long-polling i messaggi dal bot Telegram per cattura lead da strada';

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
        $this->info("KESTREL Telegram Scout avviato (Chat ID autorizzato: " . ($allowedChatId ?: 'AUTO AL PRIMO MESSAGGIO') . ")...");

        while (true) {
            try {
                $res = Http::timeout(35)->get($baseUrl . '/getUpdates', [
                    'offset' => $offset,
                    'timeout' => 25,
                ]);

                if ($res->successful()) {
                    foreach ($res->json('result', []) as $update) {
                        $offset = $update['update_id'] + 1;
                        $msg = $update['message'] ?? null;
                        if (!$msg || empty($msg['text'])) {
                            continue;
                        }

                        $chatId = (string) ($msg['chat']['id'] ?? '');
                        $text = trim($msg['text']);

                        if ($allowedChatId && $chatId !== $allowedChatId) {
                            $this->warn("Messaggio ignorato da chat non autorizzata: {$chatId}");
                            continue;
                        }

                        if (!$allowedChatId && $chatId) {
                            $allowedChatId = $chatId;
                            $this->info("Chat ID rilevato automaticamente: {$chatId}");
                        }

                        if ($text === '/start') {
                            $this->reply($baseUrl, $chatId, "KESTREL Scout attivo! Il tuo Chat ID e' {$chatId}. Inviami nome, cognome, azienda, telefono e qualsiasi nota libera dal campo.");
                            continue;
                        }

                        $this->info("Ricevuto: {$text}");
                        $data = $scout->parseAndSave($text);

                        $c = $data['contact'];
                        $comp = $data['company'];
                        $reply = "Bozza salvata per triage!\n"
                               . "Contatto: {$c->nome} {$c->cognome}\n"
                               . "Tel: " . ($c->cellulare_diretto ?: 'N/D') . "\n"
                               . "Azienda: {$comp->ragione_sociale} ({$comp->indirizzo})\n"
                               . "Note: {$data['note']}\n"
                               . "Chat ID: {$chatId}";

                        $this->reply($baseUrl, $chatId, $reply);
                    }
                }
            } catch (\Throwable $e) {
                $this->error("Errore polling: " . $e->getMessage());
                sleep(3);
            }
        }
    }

    private function reply(string $baseUrl, string $chatId, string $text): void
    {
        Http::post($baseUrl . '/sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
        ]);
    }
}
