<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Contact;
use App\Services\EntityEnrichmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EnrichEntityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Company|Contact $entity)
    {
    }

    public function handle(EntityEnrichmentService $enrichmentService): void
    {
        $result = $enrichmentService->enrich($this->entity);

        $token = config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $chatId = config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));

        if (!$token || !$chatId) {
            Log::warning('KESTREL Telegram EnrichEntityJob skipped: missing token or chat_id');
            return;
        }

        $entityName = $this->entity instanceof Company
            ? "Azienda: {$this->entity->ragione_sociale}" . ($this->entity->forma_giuridica ? " ({$this->entity->forma_giuridica})" : "")
            : "Contatto: {$this->entity->nome} {$this->entity->cognome}";

        $sourcesCount = $result['sources_count'] ?? 0;
        $foundFields = $result['found'] ?? [];
        $notFoundFields = $result['not_found'] ?? [];

        $msg = "🔍 Arricchimento Online Completato\n"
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

        $msg .= "\n❌ Non trovato / Scoperto:\n";
        if (!empty($notFoundFields)) {
            $msg .= "- " . implode(', ', $notFoundFields) . "\n";
        } else {
            $msg .= "- Tutti i campi verificati!\n";
        }

        try {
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
    }
}
