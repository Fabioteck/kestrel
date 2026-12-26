@php
    $kpiBozze = \App\Models\Company::where('ateco', 'DA_VERIFICARE')->count();
    $kpiProposti = \App\Models\Deal::where('stage', 'proposed')->count();
    $kpiApprovati = \App\Models\Deal::where('stage', 'audited')->count();
    $kpiVinti = \App\Models\Deal::where('stage', 'won')->count();
    try {
        $kpiCoda = $queueSize ?? \Illuminate\Support\Facades\Queue::size();
    } catch (\Throwable $e) {
        $kpiCoda = 0;
    }
    try {
        $kpiJobs = $completedJobs ?? \App\Models\JobRun::where('status', 'completed')->count();
    } catch (\Throwable $e) {
        $kpiJobs = 0;
    }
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
            @if(!request()->routeIs('settings.index'))
                <a href="{{ route('settings.index') }}" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold shadow transition">
                    <i class="fa-solid fa-gear"></i> Impostazioni
                </a>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap gap-3 text-xs">
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Bozze</span>
            <span class="text-lg font-bold text-amber-400">{{ $kpiBozze }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Proposte</span>
            <span class="text-lg font-bold text-sky-400">{{ $kpiProposti }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">OK</span>
            <span class="text-lg font-bold text-emerald-400">{{ $kpiApprovati }}</span>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Vinti</span>
            <span class="text-lg font-bold text-purple-400">{{ $kpiVinti }}</span>
        </div>
        <div id="kpi-box-coda" class="bg-slate-900 border {{ $kpiCoda > 0 ? 'border-sky-500/60' : 'border-slate-800' }} px-3 py-2 rounded-lg transition-colors">
            <span class="text-slate-400 block">Coda</span>
            <div class="flex items-center gap-1.5">
                <span id="kpi-val-coda" class="text-lg font-bold text-sky-300">{{ $kpiCoda }}</span>
                <i id="kpi-spin-coda" class="fa-solid fa-arrows-rotate fa-spin text-sky-400 text-xs {{ $kpiCoda > 0 ? '' : 'hidden' }}"></i>
            </div>
        </div>
        <div class="bg-slate-900 border border-slate-800 px-3 py-2 rounded-lg">
            <span class="text-slate-400 block">Jobs</span>
            <span id="kpi-val-jobs" class="text-lg font-bold text-emerald-300">{{ $kpiJobs }}</span>
        </div>
    </div>
</div>
<script>
(function() {
    let wasBusy = {{ $kpiCoda > 0 ? 'true' : 'false' }};
    setInterval(async () => {
        try {
            const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return;
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newCoda = doc.getElementById('kpi-val-coda');
            const newJobs = doc.getElementById('kpi-val-jobs');
            if (!newCoda || !newJobs) return;
            const codaNum = parseInt(newCoda.textContent.trim(), 10) || 0;
            document.getElementById('kpi-val-coda').textContent = codaNum;
            document.getElementById('kpi-val-jobs').textContent = newJobs.textContent.trim();
            const spin = document.getElementById('kpi-spin-coda');
            const box = document.getElementById('kpi-box-coda');
            if (codaNum > 0) {
                spin.classList.remove('hidden');
                box.classList.add('border-sky-500/60');
                box.classList.remove('border-slate-800');
                wasBusy = true;
            } else {
                spin.classList.add('hidden');
                box.classList.remove('border-sky-500/60');
                box.classList.add('border-slate-800');
                if (wasBusy) {
                    wasBusy = false;
                    window.location.reload();
                }
            }
        } catch (e) {}
    }, 3000);
})();
</script>
