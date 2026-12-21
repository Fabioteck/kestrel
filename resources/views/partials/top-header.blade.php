@php
    $kpiBozze = \App\Models\Company::where('ateco', 'DA_VERIFICARE')->count();
    $kpiProposti = \App\Models\Deal::where('stage', 'proposed')->count();
    $kpiApprovati = \App\Models\Deal::where('stage', 'audited')->count();
    $kpiVinti = \App\Models\Deal::where('stage', 'won')->count();
@endphp
<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-slate-800 pb-6 mb-6">
    <div>
        <a href="{{ route('dashboard') }}" class="text-2xl font-bold tracking-tight text-emerald-400 hover:text-emerald-300 transition">
            KESTREL ENGINE
        </a>
        <p class="text-sm text-slate-400">Nodo Locale • AI Offload M1 • Pipeline Commerciale</p>
        <div class="mt-3 flex flex-wrap items-center gap-2.5">
            @if(!request()->routeIs('dashboard'))
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow transition">
                    <i class="fa-solid fa-gauge"></i> Dashboard
                </a>
            @endif
            @if(!request()->routeIs('contacts.index'))
                <a href="{{ route('contacts.index') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold shadow transition">
                    <i class="fa-solid fa-address-book"></i> Rubrica
                </a>
            @endif
            @if(!request()->routeIs('companies.index'))
                <a href="{{ route('companies.index') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow transition">
                    <i class="fa-solid fa-building"></i> Aziende
                </a>
            @endif
            @if(!request()->routeIs('docs.architecture'))
                <a href="{{ route('docs.architecture') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold shadow transition">
                    <i class="fa-solid fa-book"></i> Docs
                </a>
            @endif
        </div>
    </div>

    <div class="flex gap-3 text-xs">
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Bozze Campo</span>
            <span class="text-lg font-bold text-amber-400">{{ $kpiBozze }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Proposti</span>
            <span class="text-lg font-bold text-sky-400">{{ $kpiProposti }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Approvati</span>
            <span class="text-lg font-bold text-emerald-400">{{ $kpiApprovati }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Vinti</span>
            <span class="text-lg font-bold text-purple-400">{{ $kpiVinti }}</span>
        </div>
    </div>
</div>
