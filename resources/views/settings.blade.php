<!DOCTYPE html>
<html lang="it" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KESTREL — Lead & Audit B2B Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans">
    <div class="max-w-7xl mx-auto px-4 py-8 space-y-5">
        @include('partials.top-header')

        @if(session('success'))
            <div class="bg-emerald-950/70 border border-emerald-700 text-emerald-200 px-4 py-3 rounded-lg text-sm">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-rose-950/70 border border-rose-700 text-rose-200 px-4 py-3 rounded-lg text-sm">{{ session('error') }}</div>
        @endif
        @if(session('info'))
            <div class="bg-sky-950/70 border border-sky-700 text-sky-200 px-4 py-3 rounded-lg text-sm">{{ session('info') }}</div>
        @endif

        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <button type="button" onclick="toggleKestrelAcc('acc-servizi')" class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-slate-800/40 transition">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-server text-emerald-400"></i>
                    <div>
                        <span class="font-bold text-sm text-slate-100 block">Servizi & Demoni Bare-Metal</span>
                        <span class="text-xs text-slate-400">Controllo processi Raspberry Pi, coda Redis e nodo AI M1</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-[11px] px-2.5 py-0.5 rounded-full {{ $telegramUp && $workerUp ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/60' : 'bg-amber-950 text-amber-300 border border-amber-700/60' }}">
                        {{ $telegramUp && $workerUp ? 'Demoni Attivi' : 'Verifica Stato' }}
                    </span>
                    <span class="text-xs text-slate-400">Dettagli <i id="icon-acc-servizi" class="fa-solid fa-chevron-down ml-1 transition-transform"></i></span>
                </div>
            </button>
            <div id="acc-servizi" class="hidden px-6 pb-6 pt-3 border-t border-slate-800 space-y-4">
                <div class="text-xs px-2.5 py-1 rounded bg-slate-950 border border-slate-800 text-slate-400 font-mono inline-block">Git: {{ $gitStatus }}</div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <span class="text-xs text-slate-400 block">Demone Telegram</span>
                            <span class="text-sm font-bold {{ $telegramUp ? 'text-emerald-400' : 'text-rose-400' }}">{{ $telegramUp ? 'Attivo' : 'Spento' }}</span>
                        </div>
                        <form method="POST" action="{{ route('settings.service') }}">
                            @csrf
                            <input type="hidden" name="action" value="restart_telegram">
                            <button type="submit" class="px-3 py-1.5 rounded bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold">Riavvia</button>
                        </form>
                    </div>
                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <span class="text-xs text-slate-400 block">Worker Redis</span>
                            <span class="text-sm font-bold {{ $workerUp ? 'text-emerald-400' : 'text-rose-400' }}">{{ $workerUp ? 'Attivo' : 'Spento' }} ({{ $queuePending }})</span>
                        </div>
                        <form method="POST" action="{{ route('settings.service') }}">
                            @csrf
                            <input type="hidden" name="action" value="restart_worker">
                            <button type="submit" class="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold">Ricarica</button>
                        </form>
                    </div>
                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <span class="text-xs text-slate-400 block">Ollama M1</span>
                            <span class="text-sm font-bold {{ $ollamaOnline ? 'text-emerald-400' : 'text-amber-400' }}">{{ $ollamaOnline ? 'Online' : 'Offline' }}</span>
                        </div>
                        <span class="text-[11px] font-mono text-slate-400">{{ $general['ollama_model'] }}</span>
                    </div>
                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 flex items-center justify-between gap-2">
                        <form method="POST" action="{{ route('settings.service') }}">
                            @csrf
                            <input type="hidden" name="action" value="flush_failed">
                            <button type="submit" class="px-2.5 py-1.5 rounded bg-rose-700 hover:bg-rose-600 text-white text-xs font-bold">Falliti ({{ $queueFailed }})</button>
                        </form>
                        <form method="POST" action="{{ route('settings.service') }}">
                            @csrf
                            <input type="hidden" name="action" value="clear_cache">
                            <button type="submit" class="px-2.5 py-1.5 rounded bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold">Reset Cache</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <button type="button" onclick="toggleKestrelAcc('acc-connessioni')" class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-slate-800/40 transition">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-sliders text-sky-400"></i>
                    <div>
                        <span class="font-bold text-sm text-slate-100 block">Connessioni, GitHub & Canali Esterni</span>
                        <span class="text-xs text-slate-400">Repository GitHub, Email principale, API gratuita 300/giorno e parametri AI</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-slate-800 text-sky-300 border border-slate-700">GitHub • Mail • AI</span>
                    <span class="text-xs text-slate-400">Dettagli <i id="icon-acc-connessioni" class="fa-solid fa-chevron-down ml-1 transition-transform"></i></span>
                </div>
            </button>
            <form id="acc-connessioni" method="POST" action="{{ route('settings.general') }}" class="hidden px-6 pb-6 pt-4 border-t border-slate-800 space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 space-y-3">
                        <h3 class="text-sm font-bold text-purple-400">Repository GitHub</h3>
                        <div>
                            <label class="block text-xs text-slate-400 mb-1">URL Repository GitHub</label>
                            <input type="text" name="github_repo" value="{{ $general['github_repo'] }}" placeholder="https://github.com" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Branch</label>
                                <input type="text" name="github_branch" value="{{ $general['github_branch'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Personal Token</label>
                                <input type="password" name="github_token" value="{{ $general['github_token'] }}" placeholder="ghp_..." class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                        </div>
                    </div>

                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 space-y-3">
                        <h3 class="text-sm font-bold text-amber-400">Email Principale & Servizio Esterno</h3>
                        <div>
                            <label class="block text-xs text-slate-400 mb-1">Email Principale Comunicazione</label>
                            <input type="email" name="mail_primary" value="{{ $general['mail_primary'] }}" placeholder="fabio@dominio.it" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Provider Free Tier</label>
                                <select name="mail_provider" class="w-full bg-slate-900 border border-slate-700 rounded px-2.5 py-1.5 text-xs text-slate-100">
                                    <option value="disabled" @selected($general['mail_provider'] === 'disabled')>Disattivato (Solo DB)</option>
                                    <option value="brevo_free" @selected($general['mail_provider'] === 'brevo_free')>Brevo (300/giorno)</option>
                                    <option value="resend_free" @selected($general['mail_provider'] === 'resend_free')>Resend (100/giorno)</option>
                                    <option value="mailgun_free" @selected($general['mail_provider'] === 'mailgun_free')>Mailgun Free</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">API Key Esterna</label>
                                <input type="password" name="mail_api_key" value="{{ $general['mail_api_key'] }}" placeholder="xkeysib-..." class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                        </div>
                    </div>

                    <div class="bg-slate-950 border border-slate-800 rounded-lg p-4 space-y-3">
                        <h3 class="text-sm font-bold text-sky-400">Motore AI & Telegram</h3>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Ollama URL</label>
                                <input type="text" name="ollama_url" value="{{ $general['ollama_url'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Modello LLM</label>
                                <input type="text" name="ollama_model" value="{{ $general['ollama_model'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Telegram Chat ID</label>
                                <input type="text" name="telegram_chat_id" value="{{ $general['telegram_chat_id'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-400 mb-1">Raggio Discovery (m)</label>
                                <input type="number" name="discovery_radius" value="{{ $general['discovery_radius'] }}" class="w-full bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow">Salva Configurazione</button>
                </div>
            </form>
        </div>

        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <button type="button" onclick="toggleKestrelAcc('acc-governance')" class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-slate-800/40 transition">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-shield-halved text-emerald-400"></i>
                    <div>
                        <span class="font-bold text-sm text-slate-100 block">Governance Fonti OSINT: Whitelist & Blacklist</span>
                        <span class="text-xs text-slate-400">Domini affidabili per dati camerali/P.IVA e domini scartati prima del download</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-slate-800 text-emerald-300 border border-slate-700">{{ count($lists['whitelist']) }} WL • {{ count($lists['blacklist']) }} BL</span>
                    <span class="text-xs text-slate-400">Dettagli <i id="icon-acc-governance" class="fa-solid fa-chevron-down ml-1 transition-transform"></i></span>
                </div>
            </button>
            <form id="acc-governance" method="POST" action="{{ route('settings.domains') }}" class="hidden px-6 pb-6 pt-4 border-t border-slate-800 space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-emerald-400 mb-1.5">Whitelist Registri & Portali Dati ({{ count($lists['whitelist']) }})</label>
                        <textarea name="whitelist" rows="8" class="w-full bg-slate-950 border border-slate-700 rounded-lg p-3 text-xs font-mono text-emerald-200">{{ implode("\n", $lists['whitelist']) }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-rose-400 mb-1.5">Blacklist Domini & Aggregatori Sporchi ({{ count($lists['blacklist']) }})</label>
                        <textarea name="blacklist" rows="8" class="w-full bg-slate-950 border border-slate-700 rounded-lg p-3 text-xs font-mono text-rose-200">{{ implode("\n", $lists['blacklist']) }}</textarea>
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow">Aggiorna Liste</button>
                </div>
            </form>
        </div>

        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <button type="button" onclick="toggleKestrelAcc('acc-tassonomia')" class="w-full px-6 py-4 flex items-center justify-between text-left hover:bg-slate-800/40 transition">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-sitemap text-amber-400"></i>
                    <div>
                        <span class="font-bold text-sm text-slate-100 block">Dati Statici & Tassonomia Merceologica Atomica</span>
                        <span class="text-xs text-slate-400">Anagrafica ISTAT comuni italiani e regole atomiche Macro -> Settore -> Micro</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-[11px] px-2.5 py-0.5 rounded-full bg-slate-800 text-amber-300 border border-slate-700">{{ number_format($comuniCount, 0, ',', '.') }} Comuni • {{ count($settori) }} Settori</span>
                    <span class="text-xs text-slate-400">Dettagli <i id="icon-acc-tassonomia" class="fa-solid fa-chevron-down ml-1 transition-transform"></i></span>
                </div>
            </button>
            <div id="acc-tassonomia" class="hidden px-6 pb-6 pt-4 border-t border-slate-800 space-y-6">
                <form method="POST" action="{{ route('settings.settore.store') }}" class="bg-slate-950 border border-slate-800 rounded-lg p-4 space-y-3">
                    @csrf
                    <h3 class="text-xs font-bold uppercase tracking-wider text-amber-400">+ Aggiungi Nuova Categoria Atomica (Macro -> Settore -> Micro)</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <input type="text" name="macro" required placeholder="Macro-Settore (es. Studi Professionali)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        <input type="text" name="settore" required placeholder="Settore (es. Notai)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        <input type="text" name="micro" required placeholder="Micro / ATECO (es. Attivita studi notarili 69.10.20)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <input type="text" name="triggers" required placeholder="Trigger ricerca (es. notaio, notai)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        <input type="text" name="osm_tags" placeholder='Tag OSM (es. ["office"="notary"])' class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs font-mono text-slate-100">
                        <input type="text" name="include_keywords" required placeholder="Parole obbligatorie (es. notaio, notarile, atti)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                        <input type="text" name="exclude_keywords" placeholder="Parole escluse (es. ristorante, officina)" class="bg-slate-900 border border-slate-700 rounded px-3 py-1.5 text-xs text-slate-100">
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="px-4 py-1.5 rounded bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold">Salva Categoria Atomica</button>
                    </div>
                </form>

                <div class="overflow-x-auto max-h-80 overflow-y-auto border border-slate-800 rounded-lg">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-950 text-slate-400 sticky top-0">
                            <tr>
                                <th class="p-2.5">Macro-Settore</th>
                                <th class="p-2.5">Settore</th>
                                <th class="p-2.5">Micro / ATECO</th>
                                <th class="p-2.5">Trigger</th>
                                <th class="p-2.5">Include Keywords</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800">
                            @foreach($settori as $s)
                                <tr class="hover:bg-slate-800/40">
                                    <td class="p-2.5 text-slate-300 font-medium">{{ $s['macro'] ?? '' }}</td>
                                    <td class="p-2.5 text-emerald-400 font-bold">{{ $s['settore'] ?? '' }}</td>
                                    <td class="p-2.5 text-slate-400">{{ $s['micro'] ?? '' }}</td>
                                    <td class="p-2.5 text-sky-300">{{ implode(', ', $s['triggers'] ?? []) }}</td>
                                    <td class="p-2.5 text-slate-400">{{ implode(', ', $s['include_keywords'] ?? []) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    function toggleKestrelAcc(id) {
        const panel = document.getElementById(id);
        const icon = document.getElementById('icon-' + id);
        if (!panel) return;
        panel.classList.toggle('hidden');
        if (icon) {
            icon.classList.toggle('rotate-180');
        }
    }
    </script>
</body>
</html>
