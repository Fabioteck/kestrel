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
        @include('partials.top-header')
        

        <div class="mb-4 flex items-center justify-between">
            <div>
                <h2 class="text-xl font-bold text-cyan-400 flex items-center gap-2"><i class="fa-solid fa-building"></i> Anagrafica Aziende Verificate</h2>
                <p class="text-xs text-slate-400">Archivio completo prospect &amp; clienti • Totale: <strong class="text-slate-200">{{ $totalCompanies }}</strong> aziende</p>
            </div>
        </div>

        <form method="GET" action="{{ route('companies.index') }}" class="bg-slate-900 border border-slate-800 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cerca ragione sociale, P.IVA, via..." class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-slate-100 focus:border-cyan-500 focus:outline-none">
            <input type="text" name="comune" value="{{ request('comune') }}" placeholder="Comune (es. Rovigo, Adria)..." class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-slate-100 focus:border-cyan-500 focus:outline-none">
            <select name="settore" class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-slate-100 focus:border-cyan-500 focus:outline-none">
                <option value="">Tutti i settori</option>
                @foreach($settoriEsistenti as $set)
                    <option value="{{ $set }}" @selected(request('settore') === $set)>{{ $set }}</option>
                @endforeach
            </select>
            <select name="gap" class="bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-slate-100 focus:border-cyan-500 focus:outline-none">
                <option value="">Tutti i Gap Score</option>
                <option value="high" @selected(request('gap') === 'high')>Gap Alto (&ge; 60 — Target Oro)</option>
                <option value="mid" @selected(request('gap') === 'mid')>Gap Medio (30–59)</option>
                <option value="low" @selected(request('gap') === 'low')>Gap Basso (&lt; 30 — Ottimizzati)</option>
            </select>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 bg-cyan-600 hover:bg-cyan-500 text-white font-bold px-3 py-2 rounded-lg transition">
                    <i class="fa-solid fa-filter mr-1"></i> Filtra
                </button>
                @if(request()->hasAny(['q', 'comune', 'settore', 'gap']))
                    <a href="{{ route('companies.index') }}" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-3 py-2 rounded-lg transition flex items-center">Reset</a>
                @endif
            </div>
        </form>
        <div class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-950/60 text-slate-400 uppercase text-[11px]">
                        <th class="py-3 px-4">Azienda &amp; P.IVA</th>
                        <th class="py-3 px-4">Settore</th>
                        <th class="py-3 px-4">Indirizzo / Comune</th>
                        <th class="py-3 px-4">Contatti &amp; Canali</th>
                        <th class="py-3 px-4">Gap Score</th>
                        <th class="py-3 px-4 text-right">Scheda</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($companies as $company)
                        @php
                            $latestScore = $company->scores->first();
                            $gap = $latestScore?->gap_score;
                            $socials = is_array($company->social_profiles) ? array_filter($company->social_profiles) : [];
                        @endphp
                        <tr class="hover:bg-slate-800/40 transition">
                            <td class="py-3 px-4">
                                <a href="{{ route('companies.show', $company) }}" class="font-bold text-slate-100 hover:text-cyan-400 text-sm">{{ $company->ragione_sociale }}</a>
                                <div class="text-[11px] text-slate-400 mt-0.5">P.IVA: {{ $company->p_iva ?? 'N/D' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="text-emerald-400 font-medium">{{ $company->settore ?? 'N/D' }}</span>
                                @if($company->nicchia_merceologica)
                                    <span class="block text-[11px] text-slate-500">{{ $company->nicchia_merceologica }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-slate-300">{{ $company->indirizzo ?? 'N/D' }}</td>
                            <td class="py-3 px-4">
                                <div class="text-slate-300">{{ $company->telefono_centralino ?? 'Tel: N/D' }}</div>
                                <div class="flex flex-wrap gap-1 mt-1">
                                    @if($company->sito_web)
                                        <span class="px-1.5 py-0.5 rounded bg-sky-950 text-sky-300 border border-sky-800/60 text-[10px]">Sito</span>
                                    @endif
                                    @foreach(array_keys($socials) as $net)
                                        <span class="px-1.5 py-0.5 rounded bg-purple-950 text-purple-300 border border-purple-800/60 text-[10px] capitalize">{{ $net }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                @if($gap !== null)
                                    <span class="font-bold {{ $gap >= 60 ? 'text-rose-400' : ($gap >= 30 ? 'text-amber-400' : 'text-emerald-400') }}">
                                        Gap {{ $gap }}/100
                                    </span>
                                    <span class="block text-[11px] text-slate-500">{{ $gap >= 60 ? 'Target Oro' : ($gap >= 30 ? 'Migliorabile' : 'Ottimizzato') }}</span>
                                @else
                                    <span class="text-slate-500 italic">In attesa audit...</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('companies.show', $company) }}" class="inline-flex items-center gap-1 bg-cyan-600 hover:bg-cyan-500 text-white px-3 py-1.5 rounded-lg font-semibold transition shadow-sm">
                                    Apri Scheda <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500">Nessuna azienda trovata con i filtri selezionati.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $companies->links() }}
        </div>
    </div>
</body>
</html>
