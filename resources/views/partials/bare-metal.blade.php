<section class="bg-slate-900/70 border border-slate-800 rounded-xl p-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-3 gap-2">
        <h2 class="text-xs font-bold text-indigo-400 uppercase tracking-wider">Live Bare-Metal &amp; Services Status</h2>
        <div class="flex flex-wrap items-center gap-1 bg-lime-400/15 p-1 rounded-xl border border-lime-400/50 text-xs">
            <button type="button" onclick="switchBmNode('rpi4_4gb')" id="bm-tab-rpi4_4gb" class="px-2.5 py-1 rounded-lg font-extrabold transition flex items-center space-x-1.5 bg-lime-400 text-gray-950 shadow">
                <span id="bm-led-rpi4_4gb" class="w-2 h-2 rounded-full bg-emerald-700 inline-block"></span>
                <span>RPi4-4GB (Gateway)</span>
            </button>
            <button type="button" onclick="switchBmNode('macbook_m1')" id="bm-tab-macbook_m1" class="px-2.5 py-1 rounded-lg font-semibold transition flex items-center space-x-1.5 text-lime-100 hover:bg-lime-400/20">
                <span id="bm-led-macbook_m1" class="w-2 h-2 rounded-full bg-slate-400 inline-block"></span>
                <span>MacBook-M1 (AI)</span>
            </button>
            <button type="button" onclick="switchBmNode('nas_storage')" id="bm-tab-nas_storage" class="hidden px-2.5 py-1 rounded-lg font-semibold transition flex items-center space-x-1.5 text-lime-100 hover:bg-lime-400/20">
                <span id="bm-led-nas_storage" class="w-2 h-2 rounded-full bg-slate-400 inline-block"></span>
                <span>NAS-Storage (Linux)</span>
            </button>
            <button type="button" onclick="toggleBmBody()" id="bm-toggle-btn" class="ml-1 px-2.5 py-1 rounded-lg font-bold transition flex items-center gap-1 bg-slate-800 text-slate-300 hover:bg-slate-700" title="Mostra/Nascondi metriche hardware">
                <span id="bm-toggle-text">Dettagli</span>
                <span id="bm-toggle-arrow" class="text-[10px] transition-transform">▼</span>
            </button>
        </div>
    </div>

    <div id="bm-accordion-body" class="hidden pt-2 border-t border-slate-800/70">
    <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-3">
        <div class="bg-slate-950/80 rounded-lg p-3 border border-slate-800">
            <h3 class="text-[11px] font-medium text-slate-400 mb-1">CPU Temperature</h3>
            <div class="text-xl font-bold mb-1.5"><span id="bm-temp">--</span> °C</div>
            <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                <div id="bm-temp-bar" class="bg-blue-500 h-1.5 rounded-full transition-all duration-300" style="width: 0%"></div>
            </div>
        </div>

        <div class="bg-slate-950/80 rounded-lg p-3 border border-slate-800">
            <h3 class="text-[11px] font-medium text-slate-400 mb-1">Total CPU Load</h3>
            <div class="text-xl font-bold mb-1"><span id="bm-cpu">--</span>%</div>
            <div class="text-[10px] text-slate-400 grid grid-cols-2 gap-x-2">
                <div>Core 0: <span id="bm-c0">--</span>%</div>
                <div>Core 1: <span id="bm-c1">--</span>%</div>
                <div>Core 2: <span id="bm-c2">--</span>%</div>
                <div>Core 3: <span id="bm-c3">--</span>%</div>
            </div>
        </div>

        <div class="bg-slate-950/80 rounded-lg p-3 border border-slate-800">
            <h3 class="text-[11px] font-medium text-slate-400 mb-1">RAM Memory</h3>
            <div class="text-lg font-bold"><span id="bm-ram-used">--</span> / <span id="bm-ram-total">--</span></div>
            <div class="text-[10px] text-slate-400 mb-1.5"><span id="bm-ram-pct">--</span>% Utilizzo</div>
            <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                <div id="bm-ram-bar" class="bg-emerald-500 h-1.5 rounded-full transition-all duration-300" style="width: 0%"></div>
            </div>
        </div>

        <div class="bg-slate-950/80 rounded-lg p-3 border border-slate-800">
            <h3 class="text-[11px] font-medium text-slate-400 mb-1">Root Disk</h3>
            <div class="text-xl font-bold"><span id="bm-disk-pct">--</span>%</div>
            <div class="text-[10px] text-slate-400 mb-1.5"><span id="bm-disk-used">--</span> / <span id="bm-disk-total">--</span></div>
            <div class="w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                <div id="bm-disk-bar" class="bg-amber-500 h-1.5 rounded-full transition-all duration-300" style="width: 0%"></div>
            </div>
        </div>

        <div class="bg-slate-950/80 rounded-lg p-3 border border-slate-800 flex flex-col justify-between">
            <div>
                <h3 class="text-[11px] font-medium text-slate-400 mb-1">System</h3>
                <div id="bm-os" class="text-xs font-bold text-sky-300 truncate">--</div>
            </div>
            <div class="text-[10px] text-slate-300 space-y-0.5 border-t border-slate-800 pt-1 mt-1">
                <div class="flex justify-between"><span>PHP:</span> <span id="bm-php" class="font-mono">--</span></div>
                <div class="flex justify-between"><span>Uptime:</span> <span id="bm-uptime" class="font-mono">--</span></div>
            </div>
        </div>
    </div>

    <div class="bg-slate-950/80 rounded-lg px-3.5 py-2 border border-slate-800 flex flex-wrap items-center justify-between gap-2 text-[11px]">
        <div class="flex flex-wrap items-center gap-3.5">
            <span class="text-slate-400 font-semibold uppercase">Servizi:</span>
            <div class="flex items-center gap-1.5"><span id="srv-apache" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Apache</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-php" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>PHP</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-postgresql" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Postgres</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-redis" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Redis</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-ollama" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Ollama M1</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-queue" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Queue Worker</span></div>
            <div class="flex items-center gap-1.5"><span id="srv-telegram" class="w-2 h-2 rounded-full bg-slate-500 inline-block"></span><span>Telegram Poll</span></div>
        </div>
        <div class="text-slate-400">Agg.: <span id="bm-ts">--:--:--</span></div>
    </div>
    </div>
</section>
<script>
function toggleBmBody(forceOpen = null) {
    const body = document.getElementById('bm-accordion-body');
    const arrow = document.getElementById('bm-toggle-arrow');
    if (!body) return;
    const isHidden = body.classList.contains('hidden');
    const shouldOpen = forceOpen !== null ? forceOpen : isHidden;
    if (shouldOpen) {
        body.classList.remove('hidden');
        if (arrow) arrow.style.transform = 'rotate(180deg)';
    } else {
        body.classList.add('hidden');
        if (arrow) arrow.style.transform = 'rotate(0deg)';
    }
}
let bmCache = null;
let currentBmNode = 'rpi4_4gb';

function switchBmNode(nodeId) {
    currentBmNode = nodeId;
    ['rpi4_4gb', 'macbook_m1', 'nas_storage'].forEach(id => {
        const btn = document.getElementById('bm-tab-' + id);
        if (!btn) return;
        btn.className = (id === nodeId)
            ? "px-2.5 py-1 rounded-lg font-extrabold transition flex items-center space-x-1.5 bg-lime-400 text-gray-950 shadow"
            : "px-2.5 py-1 rounded-lg font-semibold transition flex items-center space-x-1.5 text-lime-100 hover:bg-lime-400/20";
    });
    renderBmNode();
}

function renderBmNode() {
    if (!bmCache) return;
    if (currentBmNode === 'rpi4_4gb') {
        const d = bmCache.rpi4_4gb;
        document.getElementById('bm-temp').textContent = d.temp_c;
        document.getElementById('bm-temp-bar').style.width = Math.min(100, d.temp_c) + '%';
        document.getElementById('bm-cpu').textContent = d.cpu_pct;
        document.getElementById('bm-c0').textContent = d.cores[0];
        document.getElementById('bm-c1').textContent = d.cores[1];
        document.getElementById('bm-c2').textContent = d.cores[2];
        document.getElementById('bm-c3').textContent = d.cores[3];
        document.getElementById('bm-ram-used').textContent = d.ram_used;
        document.getElementById('bm-ram-total').textContent = d.ram_total;
        document.getElementById('bm-ram-pct').textContent = d.ram_pct;
        document.getElementById('bm-ram-bar').style.width = Math.min(100, d.ram_pct) + '%';
        document.getElementById('bm-disk-pct').textContent = d.disk_pct;
        document.getElementById('bm-disk-used').textContent = d.disk_used;
        document.getElementById('bm-disk-total').textContent = d.disk_total;
        document.getElementById('bm-disk-bar').style.width = Math.min(100, d.disk_pct) + '%';
        document.getElementById('bm-os').textContent = d.os;
        document.getElementById('bm-php').textContent = d.php;
        document.getElementById('bm-uptime').textContent = d.uptime;
    } else {
        const ext = bmCache.external ? bmCache.external[currentBmNode] : null;
        document.getElementById('bm-temp').textContent = '--';
        document.getElementById('bm-temp-bar').style.width = '0%';
        document.getElementById('bm-cpu').textContent = ext ? ext.cpu_pct : 'Standby';
        ['bm-c0','bm-c1','bm-c2','bm-c3'].forEach(c => document.getElementById(c).textContent = '--');
        document.getElementById('bm-ram-used').textContent = ext ? ext.ram_used_gb + ' GB' : '--';
        document.getElementById('bm-ram-total').textContent = ext ? ext.ram_total_gb + ' GB' : '--';
        const rPct = (ext && ext.ram_total_gb > 0) ? Math.round((ext.ram_used_gb / ext.ram_total_gb) * 100) : 0;
        document.getElementById('bm-ram-pct').textContent = rPct;
        document.getElementById('bm-ram-bar').style.width = rPct + '%';
        document.getElementById('bm-disk-pct').textContent = ext ? ext.disk_pct : '--';
        document.getElementById('bm-disk-used').textContent = '--';
        document.getElementById('bm-disk-total').textContent = '--';
        document.getElementById('bm-disk-bar').style.width = (ext ? ext.disk_pct : 0) + '%';
        document.getElementById('bm-os').textContent = ext ? ext.os : 'Nodo Offline / Standby';
        document.getElementById('bm-php').textContent = 'N/A';
        document.getElementById('bm-uptime').textContent = ext ? ext.uptime : 'Offline';
    }
}

let initialQueueSize = null;
let initialJobsCompleted = null;
async function pollLiveBareMetal() {
    try {
        const res = await fetch('/api/system/live');
        if (!res.ok) return;
        bmCache = await res.json();
        if (initialQueueSize === null) {
            initialQueueSize = bmCache.queue_size ?? 0;
            initialJobsCompleted = bmCache.jobs_completed ?? 0;
        } else {
            const curQ = bmCache.queue_size ?? 0;
            const curDone = bmCache.jobs_completed ?? 0;
            if ((initialQueueSize > 0 && curQ === 0) || (curDone > initialJobsCompleted && curQ === 0)) {
                window.location.reload();
                return;
            }
            if (curQ > 0) initialQueueSize = curQ;
        }
        document.getElementById('bm-ts').textContent = bmCache.timestamp;
        Object.entries(bmCache.services || {}).forEach(([k, ok]) => {
            const el = document.getElementById('srv-' + k);
            if (el) el.className = "w-2 h-2 rounded-full inline-block " + (ok ? "bg-emerald-400 shadow-[0_0_6px_#34d399]" : "bg-rose-500");
        });
        ['macbook_m1', 'nas_storage'].forEach(nid => {
            const led = document.getElementById('bm-led-' + nid);
            const active = bmCache.external && bmCache.external[nid];
            if (led) led.className = "w-2 h-2 rounded-full inline-block " + (active ? "bg-emerald-400" : "bg-slate-400");
            if (nid === "nas_storage") {
                const tabBtn = document.getElementById("bm-tab-nas_storage");
                if (tabBtn) tabBtn.classList.toggle("hidden", !active);
                if (!active && currentBmNode === "nas_storage") switchBmNode("rpi4_4gb");
            }
        });
        renderBmNode();
    } catch (e) {}
}
pollLiveBareMetal();
setInterval(pollLiveBareMetal, 5000);
</script>
