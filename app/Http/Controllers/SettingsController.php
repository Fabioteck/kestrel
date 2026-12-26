<?php

namespace App\Http\Controllers;

use App\Services\ItalianReferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class SettingsController extends Controller
{
    public function index(ItalianReferenceService $ref)
    {
        $lists = $ref->getDomainLists();
        $settori = $ref->getSettori();
        $comuniCount = count($ref->getComuni());

        $cfg = DB::table('settings')->pluck('value', 'key')->toArray();

        $general = [
            'github_repo' => $cfg['github_repo'] ?? '',
            'github_branch' => $cfg['github_branch'] ?? 'main',
            'github_token' => $cfg['github_token'] ?? '',
            'mail_primary' => $cfg['mail_primary'] ?? env('MAIL_FROM_ADDRESS', ''),
            'mail_provider' => $cfg['mail_provider'] ?? 'brevo_free',
            'mail_api_key' => $cfg['mail_api_key'] ?? '',
            'ollama_url' => $cfg['ollama_url'] ?? rtrim(env('OLLAMA_URL', 'http://192.168.178.186:11434'), '/'),
            'ollama_model' => $cfg['ollama_model'] ?? env('OLLAMA_MODEL', 'qwen2.5-coder:3b'),
            'telegram_token' => $cfg['telegram_token'] ?? env('TELEGRAM_BOT_TOKEN', env('TELEGRAM_TOKEN', '')),
            'telegram_chat_id' => $cfg['telegram_chat_id'] ?? env('TELEGRAM_CHAT_ID', ''),
            'discovery_radius' => $cfg['discovery_radius'] ?? '4500',
        ];

        $telegramUp = trim((string) @shell_exec('pgrep -f "telegram:poll" 2>/dev/null')) !== '';
        $workerUp = trim((string) @shell_exec('pgrep -f "artisan queue:work" 2>/dev/null')) !== '';

        $ollamaOnline = false;
        try {
            $resp = Http::timeout(2)->get(rtrim($general['ollama_url'], '/') . '/api/tags');
            $ollamaOnline = $resp->successful();
        } catch (\Throwable $e) {
            $ollamaOnline = false;
        }

        $gitStatus = trim((string) @shell_exec('cd ' . escapeshellarg(base_path()) . ' && git status -sb 2>&1')) ?: 'Repository Git non inizializzato';

        $queuePending = 0;
        try {
            $queuePending = Queue::size('default');
        } catch (\Throwable $e) {
        }
        $queueFailed = DB::table('failed_jobs')->count();

        return view('settings', compact(
            'lists',
            'settori',
            'comuniCount',
            'general',
            'telegramUp',
            'workerUp',
            'ollamaOnline',
            'gitStatus',
            'queuePending',
            'queueFailed'
        ));
    }

    public function updateGeneral(Request $request)
    {
        $fields = [
            'github_repo', 'github_branch', 'github_token',
            'mail_primary', 'mail_provider', 'mail_api_key',
            'ollama_url', 'ollama_model',
            'telegram_token', 'telegram_chat_id', 'discovery_radius',
        ];

        foreach ($fields as $key) {
            if ($request->has($key)) {
                DB::table('settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => trim((string) $request->input($key)), 'updated_at' => now()]
                );
            }
        }

        return back()->with('success', '✅ Configurazione GitHub, Email, AI e Telegram salvata!');
    }

    public function updateDomains(Request $request, ItalianReferenceService $ref)
    {
        $wl = preg_split('/[\r\n,]+/', (string) $request->input('whitelist', '')) ?: [];
        $bl = preg_split('/[\r\n,]+/', (string) $request->input('blacklist', '')) ?: [];
        $ref->saveDomainLists($wl, $bl);

        return back()->with('success', '✅ Whitelist e Blacklist OSINT aggiornate e attive!');
    }

    public function storeSettore(Request $request)
    {
        $request->validate([
            'macro' => 'required|string|max:120',
            'settore' => 'required|string|max:120',
            'micro' => 'required|string|max:200',
            'triggers' => 'required|string',
            'osm_tags' => 'nullable|string',
            'include_keywords' => 'required|string',
            'exclude_keywords' => 'nullable|string',
        ]);

        $path = storage_path('app/settori_italia.json');
        $all = file_exists($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];

        $all[] = [
            'id' => 'custom_' . uniqid(),
            'macro' => trim($request->input('macro')),
            'settore' => trim($request->input('settore')),
            'micro' => trim($request->input('micro')),
            'triggers' => array_values(array_filter(array_map('trim', explode(',', $request->input('triggers'))))),
            'osm_tags' => array_values(array_filter(array_map('trim', explode("\n", (string) $request->input('osm_tags'))))),
            'include_keywords' => array_values(array_filter(array_map('trim', explode(',', $request->input('include_keywords'))))),
            'exclude_keywords' => array_values(array_filter(array_map('trim', explode(',', (string) $request->input('exclude_keywords'))))),
        ];

        file_put_contents($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return back()->with('success', '✅ Nuova categoria atomica aggiunta a settori_italia.json!');
    }

    public function serviceAction(Request $request)
    {
        $action = $request->input('action');
        $base = base_path();

        if ($action === 'restart_telegram') {
            @shell_exec('pkill -f "telegram:poll" 2>/dev/null');
            @shell_exec("nohup php {$base}/artisan telegram:poll > {$base}/storage/logs/telegram.log 2>&1 &");
            sleep(1);
            return back()->with('success', '🤖 Demone Telegram Bot riavviato!');
        }

        if ($action === 'restart_worker') {
            @shell_exec('pkill -f "^php ' . $base . '/artisan queue:work" 2>/dev/null');
            $running = trim((string) @shell_exec('pgrep -f "artisan queue:work" 2>/dev/null'));
            if ($running === '') {
                @shell_exec("nohup bash -c 'while true; do php {$base}/artisan queue:work redis --tries=2 --timeout=300 >> {$base}/storage/logs/queue.log 2>&1; sleep 2; done' > /dev/null 2>&1 &");
            }
            sleep(1);
            return back()->with('success', '⚙️ Worker Redis ricaricato!');
        }

        if ($action === 'flush_failed') {
            Artisan::call('queue:flush');
            return back()->with('success', '🧹 Coda job falliti svuotata!');
        }

        if ($action === 'clear_cache') {
            Cache::flush();
            return back()->with('success', '⚡ Cache applicativa azzerata!');
        }

        if ($action === 'git_pull') {
            $out = trim((string) @shell_exec('cd ' . escapeshellarg($base) . ' && git pull 2>&1'));
            return back()->with('info', '🐙 Git Pull: ' . ($out ?: 'Nessun output'));
        }

        return back()->with('error', 'Azione non riconosciuta.');
    }
}
