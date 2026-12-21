<!DOCTYPE html>
<html lang="it" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KESTREL — Lead & Audit B2B Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans">
    <div class="max-w-7xl mx-auto px-4 py-8 space-y-8">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-slate-800 pb-6">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-emerald-400">KESTREL — B2B Lead & Audit Engine</h1>
                <p class="text-sm text-slate-400">Nodo Locale • AI Offload M1 • Pipeline Commerciale</p>
                <div class="mt-2">
                    <a href="{{ route('contacts.index') }}" class="inline-flex items-center gap-1.5 text-xs text-indigo-400 hover:underline">
                        <i class="fa-solid fa-address-book"></i> Apri Rubrica Contatti Globale
                    </a>
                </div>
            </div>
            <div class="flex gap-3 text-xs">
                <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
                    <span class="text-slate-400 block">Bozze Campo</span>
                    <span class="text-lg font-bold text-amber-400">{{ $draftCompanies->count() }}</span>
                </div>
                <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
                    <span class="text-slate-400 block">Proposti</span>
                    <span class="text-lg font-bold text-sky-400">{{ $counts['proposed'] }}</span>
                </div>
                <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
                    <span class="text-slate-400 block">Approvati</span>
                    <span class="text-lg font-bold text-emerald-400">{{ $counts['audited'] }}</span>
                </div>
                <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
                    <span class="text-slate-400 block">Vinti</span>
                    <span class="text-lg font-bold text-purple-400">{{ $counts['won'] }}</span>
                </div>
            </div>
        </div>

        <!-- Job Monitor Bar -->
        <div class="bg-slate-900 border border-slate-800 rounded-xl px-5 py-3 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
            <div class="flex items-center gap-6">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-layer-group text-sky-400"></i>
                    <span class="text-slate-400">Job in Coda (Redis):</span>
                    <span class="font-bold text-sky-300 text-sm">{{ $queueSize ?? 0 }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-check-circle text-emerald-400"></i>
                    <span class="text-slate-400">Job Completati:</span>
                    <span class="font-bold text-emerald-300 text-sm">{{ $completedJobs ?? 0 }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-rose-400"></i>
                    <span class="text-slate-400">Job Falliti:</span>
                    <span class="font-bold {{ ($failedJobsCount ?? 0) > 0 ? 'text-rose-400 animate-pulse' : 'text-slate-300' }} text-sm">{{ $failedJobsCount ?? 0 }}</span>
                </div>
            </div>
            @if(($failedJobsCount ?? 0) > 0)
            <form action="{{ route('queue.retry-failed') }}" method="POST">
                @csrf
                <button type="submit" class="bg-rose-600 hover:bg-rose-500 text-white font-semibold px-3.5 py-1.5 rounded-lg transition flex items-center gap-1.5 shadow-sm">
                    <i class="fa-solid fa-rotate-right"></i> Rilancia Job Falliti (Retry All)
                </button>
            </form>
            @else
            <span class="text-slate-500 italic">Nessun errore in coda</span>
            @endif
        </div>

        @if(session('success'))
            <div class="bg-emerald-950/70 border border-emerald-700 text-emerald-200 px-4 py-3 rounded-lg text-sm">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-rose-950/70 border border-rose-700 text-rose-200 px-4 py-3 rounded-lg text-sm">{{ session('error') }}</div>
        @endif
        @if(session('info'))
            <div class="bg-sky-950/70 border border-sky-700 text-sky-200 px-4 py-3 rounded-lg text-sm">{{ session('info') }}</div>
        @endif

        <div class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between text-xs text-slate-400 gap-2">
                <span class="font-bold text-slate-200"><i class="fa-solid fa-brain mr-1 text-emerald-400"></i> Barra Comandi & Motore Discovery AI (Zero Invenzioni)</span>
                <div class="flex items-center gap-4">
                    @php $lastMode = session('last_search_mode', 'single'); @endphp
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="search_mode" value="single" @checked($lastMode === 'single') form="command-form" class="peer accent-emerald-500 focus:ring-0 bg-slate-950 border-slate-700">
                        <span class="text-slate-400 peer-checked:text-emerald-400 peer-checked:font-semibold transition">Inserimento Singolo</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="radio" name="search_mode" value="massive" @checked($lastMode === 'massive') form="command-form" class="peer accent-emerald-500 focus:ring-0 bg-slate-950 border-slate-700">
                        <span class="text-slate-400 peer-checked:text-emerald-400 peer-checked:font-semibold transition">Ricerca Massiva Web (Discovery & Batch)</span>
                    </label>
                </div>
            </div>
            <form id="command-form" action="{{ route('command.execute') }}" method="POST" class="flex flex-col sm:flex-row gap-3">
                @csrf
                <input type="text" name="prompt" placeholder="Es. Singolo: 'Aggiungi Plastica Veneta SRL a Rovigo' | Massivo: 'Ristoranti a Rovigo' o 'Parrucchieri ad Adria'..."
                    class="flex-1 bg-slate-950 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-emerald-500">
                <button type="submit" class="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold px-5 py-2.5 rounded-lg text-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-bolt"></i> Esegui AI
                </button>
            </form>
        </div>

        <datalist id="settori-list">
            @foreach($settoriEsistenti as $s)
                <option value="{{ $s }}">
            @endforeach
            <option value="Materiali Plastici">
            <option value="Ristorazione & Alloggi">
            <option value="Metalmeccanica & Industria">
            <option value="Agroalimentare">
            <option value="Edilizia & Impianti">
            <option value="Commercio & Retail">
            <option value="Servizi alla Persona">
        </datalist>

        <datalist id="nicchie-list">
            @foreach($nicchieEsistenti as $n)
                <option value="{{ $n }}">
            @endforeach
        </datalist>

        @if($draftCompanies->isNotEmpty())
        <div class="bg-amber-950/20 border border-amber-700/50 rounded-xl p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-amber-300">Catture da Strada — Bozze da Verificare ({{ $draftCompanies->count() }})</h2>
                <span class="text-xs text-amber-400/80">Rifinisci P.IVA, forma giuridica, settore e nicchia prima dell'audit</span>
            </div>

            <div class="space-y-4">
                @foreach($draftCompanies as $draft)
                    @php $contact = $draft->contacts->first(); @endphp
                    <form action="{{ route('companies.confirm-draft', $draft) }}" method="POST" class="bg-slate-900/90 border border-slate-800 rounded-lg p-4 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs">
                            <div>
                                <label class="text-slate-400 block mb-1">Ragione Sociale *</label>
                                <input type="text" name="ragione_sociale" value="{{ $draft->ragione_sociale }}" required class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Forma Giuridica</label>
                                <select name="forma_giuridica" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                                    <option value="">-- Seleziona --</option>
                                    @foreach(['Ditta Individuale', 'SNC', 'SAS', 'SRL', 'SRLS', 'SPA', 'Altro'] as $fg)
                                        <option value="{{ $fg }}" @selected($draft->forma_giuridica === $fg)>{{ $fg }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Partita IVA</label>
                                <input type="text" name="p_iva" value="{{ $draft->p_iva }}" placeholder="Es. 01234560298" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Comune / Indirizzo</label>
                                <input type="text" name="comune" value="{{ $draft->indirizzo }}" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>

                            <div>
                                <label class="text-slate-400 block mb-1">Macro-Settore</label>
                                <input type="text" name="settore" list="settori-list" value="{{ $draft->settore }}" placeholder="Es. Materiali Plastici" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Nicchia / Cosa fa nello specifico</label>
                                <input type="text" name="nicchia_merceologica" list="nicchie-list" value="{{ $draft->nicchia_merceologica }}" placeholder="Es. Vasi da fiori" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Titolare / Referente</label>
                                <input type="text" name="referente" value="{{ $contact ? trim($contact->nome . ' ' . $contact->cognome) : $draft->intestatario }}" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Telefono / Cellulare</label>
                                <input type="text" name="telefono" value="{{ $contact->cellulare_diretto ?? $draft->telefono_centralino }}" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>

                            <div>
                                <label class="text-slate-400 block mb-1">Email</label>
                                <input type="email" name="email" value="{{ $contact->email_personale ?? $draft->email_generica }}" placeholder="info@azienda.it" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Sito Web (se presente)</label>
                                <input type="text" name="sito_web" placeholder="https://..." class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">Stima Addetti</label>
                                <input type="number" name="stima_addetti" value="{{ $draft->stima_addetti }}" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                            <div>
                                <label class="text-slate-400 block mb-1">ATECO (opzionale)</label>
                                <input type="text" name="ateco" placeholder="Es. 22.29.09" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-slate-100">
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row items-stretch sm:items-end justify-between gap-3 pt-1">
                            <div class="flex-1">
                                <label class="text-slate-400 text-xs block mb-1">Note di Campo & Dettagli Guerriglia</label>
                                <input type="text" name="note_campo" value="{{ $contact->note ?? str_replace('[BOZZA DA VERIFICARE] ', '', $draft->riassunto) }}" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-xs text-slate-200">
                            </div>
                            <button type="submit" class="bg-amber-600 hover:bg-amber-500 text-slate-950 font-bold px-4 py-2 rounded-lg text-xs transition whitespace-nowrap">
                                Conferma Dati & Avvia Audit
                            </button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>
        @endif

        @if($dealsProposed->isNotEmpty())
        <div class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
            <h2 class="text-lg font-bold text-sky-400">Target Proposti in Attesa di Approvazione (1-Click)</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2">Azienda</th>
                            <th class="py-2">Settore / Nicchia</th>
                            <th class="py-2">Referente</th>
                            <th class="py-2">Proposta</th>
                            <th class="py-2 text-right">Azione</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @foreach($dealsProposed as $deal)
                        <tr>
                            <td class="py-3 font-medium">
                                <a href="{{ route('companies.show', $deal->company) }}" class="text-emerald-400 hover:underline">
                                    {{ $deal->company->ragione_sociale }} {{ $deal->company->forma_giuridica }}
                                </a>
                                @if($deal->company->p_iva)
                                    <span class="block text-xs text-slate-500">P.IVA: {{ $deal->company->p_iva }}</span>
                                @endif
                            </td>
                            <td class="py-3 text-xs">
                                <span class="text-slate-200 block">{{ $deal->company->settore ?? 'N/D' }}</span>
                                <span class="text-slate-400">{{ $deal->company->nicchia_merceologica ?? '' }}</span>
                            </td>
                            <td class="py-3 text-xs text-slate-300">{{ $deal->company->intestatario ?? 'N/D' }}</td>
                            <td class="py-3 text-xs">
                                <span class="font-semibold text-amber-300">€ {{ number_format($deal->valore_stimato, 2, ',', '.') }}</span>
                                <span class="block text-slate-400">{{ $deal->fascia_proposta }} ({{ $deal->modalita_pagamento }})</span>
                            </td>
                            <td class="py-3 text-right">
                                <form action="{{ route('deals.approve', $deal) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold px-3 py-1.5 rounded-lg">
                                        Approva & Genera Artefatti
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        <div class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
            <h2 class="text-lg font-bold text-slate-200">Anagrafica Aziende Verificate</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2">Azienda</th>
                            <th class="py-2">Settore & Nicchia</th>
                            <th class="py-2">Comune</th>
                            <th class="py-2">Score / Stato</th>
                            <th class="py-2 text-right">Scheda</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @forelse($companies as $comp)
                        @php $score = $comp->scores->first(); @endphp
                        <tr>
                            <td class="py-3">
                                <div class="font-semibold text-slate-100">{{ $comp->ragione_sociale }} <span class="text-xs text-slate-400">{{ $comp->forma_giuridica }}</span></div>
                                <div class="text-xs text-slate-500">P.IVA: {{ $comp->p_iva ?? 'N/D' }} • Titolare: {{ $comp->intestatario ?? 'N/D' }}</div>
                            </td>
                            <td class="py-3 text-xs">
                                <span class="text-emerald-300 block">{{ $comp->settore ?? 'Generico' }}</span>
                                <span class="text-slate-400">{{ $comp->nicchia_merceologica ?? '-' }}</span>
                            </td>
                            <td class="py-3 text-xs text-slate-300">{{ $comp->indirizzo }}</td>
                            <td class="py-3 text-xs">
                                @if($score)
                                    <span class="px-2 py-0.5 rounded bg-slate-800 text-amber-300">Gap {{ $score->gap_score }}/100</span>
                                    <span class="block text-slate-400 mt-1">{{ $score->stato_reale }}</span>
                                @else
                                    <span class="text-slate-500">In attesa audit...</span>
                                @endif
                            </td>
                            <td class="py-3 text-right">
                                <a href="{{ route('companies.show', $comp) }}" class="text-xs bg-slate-800 hover:bg-slate-700 px-3 py-1.5 rounded-lg text-slate-200">
                                    Apri Scheda →
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-500 text-xs">Nessuna azienda verificata presente.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div>{{ $companies->links() }}</div>
        </div>
    </div>
</body>
</html>
