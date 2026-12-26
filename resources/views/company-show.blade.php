<!DOCTYPE html>
<html lang="it" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kestrel - Scheda Azienda: {{ $company->ragione_sociale }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        dark: {
                            bg: '#0f172a',
                            card: '#1e293b',
                            border: '#334155'
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-dark-bg text-slate-100 min-h-screen font-sans antialiased">
    <div class="max-w-7xl mx-auto px-4 py-8">
        @include('partials.top-header')
        
        <!-- Breadcrumb / Back & Global Rubrica Link -->
        <div class="mb-6 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-sm text-cyan-400 hover:underline">
                    <i class="fa-solid fa-arrow-left"></i> Torna alla Dashboard
                </a>
                <a href="{{ route('contacts.index') }}" class="inline-flex items-center gap-2 text-sm text-indigo-400 hover:underline">
                    <i class="fa-solid fa-address-book"></i> Rubrica Globale Contatti
                </a>
            </div>
            <div class="flex items-center gap-3">
                <form action="{{ route('companies.toggle-lock', $company) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="{{ $company->is_locked ? 'bg-amber-500 hover:bg-amber-400 text-slate-950' : 'bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700' }} font-semibold text-xs px-3.5 py-2 rounded-lg transition shadow-md flex items-center gap-1.5" title="Blocca o sblocca la sovrascrittura automatica dei dati">
                        <i class="fa-solid {{ $company->is_locked ? 'fa-lock' : 'fa-lock-open' }}"></i> {{ $company->is_locked ? 'Dati Bloccati (Sblocca)' : 'Blocca Dati' }}
                    </button>
                </form>
                @if(!$company->is_locked)
                <form action="{{ route('companies.enrich', $company) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit" class="bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-xs px-3.5 py-2 rounded-lg transition shadow-md flex items-center gap-1.5" title="Avvia arricchimento dati online via Ollama & Redis">
                        <i class="fa-solid fa-magnifying-glass-arrow-right"></i> Arricchisci Dati Online
                    </button>
                </form>
                @endif
                <button onclick="openEditCompanyModal()" class="bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-xs px-3.5 py-2 rounded-lg transition shadow-md flex items-center gap-1.5">
                    <i class="fa-solid fa-pen-to-square"></i> Modifica Azienda
                </button>
                <span class="text-xs text-slate-400">ID Azienda: {{ $company->id }}</span>
            </div>
        </div>

        @if(session('success'))
            <div class="mb-6 bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <i class="fa-solid fa-check-circle"></i> {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mb-6 bg-rose-500/10 border border-rose-500/20 text-rose-400 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i> {{ session('error') }}
            </div>
        @endif

        <!-- Company Header -->
        <div class="bg-dark-card border border-dark-border rounded-xl p-6 mb-8 shadow-xl flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
            <div>
                <h1 class="text-3xl font-extrabold text-white flex items-center gap-3">
                    {{ $company->ragione_sociale }}
                    @if($company->is_nonprofit)
                        <span class="text-xs px-2.5 py-1 bg-purple-500/10 text-purple-400 border border-purple-500/20 rounded-md">No Profit</span>
                    @endif
                </h1>
                <p class="text-slate-400 text-sm mt-1 flex flex-wrap items-center gap-2">
                    <span><i class="fa-solid fa-file-invoice mr-1 text-slate-500"></i> P.IVA: {{ $company->p_iva ?? 'N/D' }}</span> | 
                    <span><i class="fa-solid fa-envelope-open-text mr-1 text-slate-500"></i> PEC: {{ $company->pec ?? 'N/D' }}</span> |
                    <span><i class="fa-solid fa-barcode mr-1 text-slate-500"></i> SDI: {{ $company->codice_sdi ?? 'N/D' }}</span> |
                    <span><i class="fa-solid fa-industry mr-1 text-slate-500"></i> Settore: {{ $company->settore ?? ($company->ateco ?? 'N/D') }}</span> |
                    <span><i class="fa-solid fa-location-dot mr-1 text-slate-500"></i> {{ $company->indirizzo ?? 'Indirizzo non specificato' }}</span> <span><i class="fa-solid fa-phone mr-1 text-emerald-400"></i> {{ $company->telefono_centralino ?? 'Tel: N/D' }}</span> <span><i class="fa-solid fa-envelope mr-1 text-sky-400"></i> {{ $company->email_generica ?? 'Email: N/D' }}</span>
                    @if($company->sito_web)
                        | <a href="{{ $company->sito_web }}" target="_blank" class="text-cyan-400 hover:underline"><i class="fa-solid fa-globe mr-1"></i> {{ $company->sito_web }}</a>
                    @endif
                </p>

                <!-- Messaging & Social Badges -->
                <div class="flex flex-wrap gap-2 mt-3">
                    @if(!empty($company->messaging_channels['whatsapp']))
                        <span class="px-2 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-xs rounded-md flex items-center gap-1">
                            <i class="fa-brands fa-whatsapp"></i> WhatsApp: {{ $company->messaging_channels['whatsapp'] }}
                        </span>
                    @endif
                    @if(!empty($company->messaging_channels['telegram']))
                        @php $tg = $company->messaging_channels['telegram']; @endphp
                        <a href="https://t.me/{{ ltrim($tg, '@') }}" target="_blank" class="px-2 py-1 bg-sky-500/10 text-sky-400 border border-sky-500/20 text-xs rounded-md flex items-center gap-1 hover:underline">
                            <i class="fa-brands fa-telegram"></i> Telegram: {{ $tg }}
                        </a>
                    @endif
                    @if(!empty($company->social_profiles['facebook']))
                        <a href="{{ $company->social_profiles['facebook'] }}" target="_blank" class="px-2 py-1 bg-blue-500/10 text-blue-400 border border-blue-500/20 text-xs rounded-md hover:underline"><i class="fa-brands fa-facebook mr-1"></i> Facebook</a>
                    @endif
                    @php
                        $youtubeUrl = $company->social_profiles['youtube'] ?? ($company->snapshots->first()?->social_channels['youtube']['url'] ?? null);
                    @endphp
                    @if(!empty($youtubeUrl))
                        <a href="{{ $youtubeUrl }}" target="_blank" class="px-2 py-1 bg-rose-500/10 text-rose-400 border border-rose-500/20 text-xs rounded-md hover:underline"><i class="fa-brands fa-youtube mr-1"></i> YouTube</a>
                    @endif
                    @if(!empty($company->social_profiles['instagram']))
                        <a href="{{ $company->social_profiles['instagram'] }}" target="_blank" class="px-2 py-1 bg-pink-500/10 text-pink-400 border border-pink-500/20 text-xs rounded-md hover:underline"><i class="fa-brands fa-instagram mr-1"></i> Instagram</a>
                    @endif
                    @if(!empty($company->social_profiles['linkedin']))
                        <a href="{{ $company->social_profiles['linkedin'] }}" target="_blank" class="px-2 py-1 bg-cyan-500/10 text-cyan-400 border border-cyan-500/20 text-xs rounded-md hover:underline"><i class="fa-brands fa-linkedin mr-1"></i> LinkedIn</a>
                    @endif
                    @if(!empty($company->social_profiles['google_business']))
                        <a href="{{ $company->social_profiles['google_business'] }}" target="_blank" class="px-2 py-1 bg-amber-500/10 text-amber-400 border border-amber-500/20 text-xs rounded-md hover:underline"><i class="fa-brands fa-google mr-1"></i> Google Business</a>
                    @endif
                    @if(!empty($company->social_profiles['tripadvisor']))
                        <a href="{{ $company->social_profiles['tripadvisor'] }}" target="_blank" class="px-2 py-1 bg-emerald-600/10 text-emerald-300 border border-emerald-600/20 text-xs rounded-md hover:underline"><i class="fa-solid fa-utensils mr-1"></i> TripAdvisor</a>
                    @endif
                    @if(!empty($company->social_profiles['booking']))
                        <a href="{{ $company->social_profiles['booking'] }}" target="_blank" class="px-2 py-1 bg-blue-600/10 text-blue-300 border border-blue-600/20 text-xs rounded-md hover:underline"><i class="fa-solid fa-hotel mr-1"></i> Booking</a>
                    @endif
                </div>

                @php
                    $emailAudit = (new \App\Services\EmailSecurityAuditService)->audit($company->email_generica ?? $company->pec);
                    $rawDesc = $company->descrizione_ai ?? $company->riassunto ?? 'Nessun profilo o storia aziendale registrata.';
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-4">
                    @if($company->note_campo)
                        <div class="bg-amber-500/10 border border-amber-500/20 p-3 rounded-lg">
                            <span class="text-[11px] uppercase font-bold text-amber-400 block mb-1"><i class="fa-solid fa-person-walking-arrow-right mr-1"></i> Note Campo (Telegram)</span>
                            <p class="text-slate-200 text-xs">{{ $company->note_campo }}</p>
                        </div>
                    @endif

                    <!-- Executive Brief Commerciale -->
                    <div class="bg-slate-900/90 border border-cyan-500/30 p-4 rounded-xl shadow-lg">
                        <span class="text-[11px] uppercase font-extrabold text-cyan-400 block mb-2 flex items-center gap-1.5">
                            <i class="fa-solid fa-file-invoice-dollar"></i> Executive Brief Commerciale
                        </span>
                        <div class="space-y-2 text-xs text-slate-300">
                            <div>
                                <strong class="text-white block mb-0.5">• Situazione Attuale:</strong>
                                <p class="text-slate-300">{{ $rawDesc }}</p>
                            </div>
                            <div>
                                <strong class="text-white block mb-0.5">• Punti Deboli Rilevati:</strong>
                                <ul class="list-disc list-inside text-rose-300 space-y-0.5">
                                    @foreach($emailAudit['vulnerabilities'] as $vuln)
                                        <li>{{ $vuln }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <div>
                                <strong class="text-white block mb-0.5">• Gancio Commerciale Consigliato:</strong>
                                <p class="text-emerald-300 font-medium">{{ $emailAudit['commercial_hook'] }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Email Security & DNS Audit Card -->
                    <div class="bg-slate-900/90 border border-emerald-500/30 p-4 rounded-xl shadow-lg flex flex-col justify-between">
                        <div>
                            <span class="text-[11px] uppercase font-extrabold text-emerald-400 block mb-2 flex items-center gap-1.5">
                                <i class="fa-solid fa-shield-halved"></i> Audit Sicurezza Email & DNS
                            </span>
                            <div class="space-y-1.5 text-xs text-slate-300">
                                <div><strong>Dominio Analizzato:</strong> <span class="text-white font-mono">{{ $emailAudit['domain'] ?? 'N/D' }}</span></div>
                                <div><strong>Tipo Casella:</strong> 
                                    @if($emailAudit['is_free_webmail'])
                                        <span class="px-1.5 py-0.5 bg-rose-500/20 text-rose-300 border border-rose-500/30 rounded text-[10px] font-bold">Webmail Gratuita ⚠️</span>
                                    @else
                                        <span class="px-1.5 py-0.5 bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 rounded text-[10px] font-bold">Dominio Proprietario ✅</span>
                                    @endif
                                </div>
                                <div class="flex gap-4 mt-2 pt-2 border-t border-dark-border">
                                    <span>MX: <strong class="{{ $emailAudit['mx_present'] ? 'text-emerald-400' : 'text-rose-400' }}">{{ $emailAudit['mx_present'] ? 'OK' : 'No' }}</strong></span>
                                    <span>SPF: <strong class="{{ $emailAudit['spf_present'] ? 'text-emerald-400' : 'text-rose-400' }}">{{ $emailAudit['spf_present'] ? 'OK' : 'Assente' }}</strong></span>
                                    <span>DMARC: <strong class="{{ $emailAudit['dmarc_present'] ? 'text-emerald-400' : 'text-rose-400' }}">{{ $emailAudit['dmarc_present'] ? 'OK' : 'Assente' }}</strong></span>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 pt-2 border-t border-dark-border text-[10px] text-slate-400 flex items-center justify-between">
                            <span>Verifica DNS nativa (php:dns_get_record)</span>
                            <span class="text-cyan-400 font-semibold">Kestrel Engine v2.0</span>
                        </div>
                    </div>
                </div>
            </div>
            </div>

        <!-- Grid Layout: Contacts & Deals & Documents -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-8">
            <!-- Contacts & Recipient Selector -->
            <div class="bg-dark-card border border-dark-border rounded-xl p-6 shadow-xl flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-bold flex items-center gap-2">
                            <i class="fa-solid fa-address-book text-indigo-400"></i> Contatti
                        </h2>
                        <div class="flex gap-2">
                            <button onclick="openAddContactModal()" class="bg-indigo-600/20 hover:bg-indigo-600/30 text-indigo-300 border border-indigo-500/30 text-xs px-2.5 py-1 rounded transition" title="Aggiungi nuovo contatto">
                                <i class="fa-solid fa-plus"></i> Nuovo
                            </button>
                            <button onclick="openAttachContactModal()" class="bg-cyan-600/20 hover:bg-cyan-600/30 text-cyan-300 border border-cyan-500/30 text-xs px-2.5 py-1 rounded transition" title="Collega contatto esistente da rubrica">
                                <i class="fa-solid fa-link"></i> Esistente
                            </button>
                        </div>
                    </div>

                    <!-- Primary Recipient Selector Form -->
                    @if($company->contacts->isNotEmpty())
                        <form method="POST" action="{{ route('companies.set-primary-contact', $company) }}" class="mb-4 bg-slate-900 p-3 rounded-lg border border-dark-border">
                            @csrf
                            <label class="block text-[11px] uppercase text-amber-400 font-bold mb-1.5 flex items-center gap-1">
                                <i class="fa-solid fa-bullseye"></i> Destinatario Email / Proposta (Referente Principale)
                            </label>
                            <div class="flex gap-2">
                                <select name="contact_id" class="w-full bg-slate-950 border border-dark-border rounded px-2.5 py-1.5 text-xs text-white">
                                    <option value="">-- Seleziona Referente Destinatario --</option>
                                    @foreach($company->contacts as $c)
                                        <option value="{{ $c->id }}" @selected($c->pivot->is_primary)>
                                            {{ $c->nome }} {{ $c->cognome }} ({{ \App\Models\Contact::ROLES[$c->pivot->role] ?? 'Collaboratore' }})
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="bg-amber-600 hover:bg-amber-500 text-slate-950 font-semibold px-3 py-1.5 rounded text-xs transition">Imposta</button>
                            </div>
                        </form>
                    @endif

                    @if($company->contacts->isEmpty())
                        <p class="text-slate-400 text-sm italic">Nessun contatto collegato.</p>
                    @else
                        <div class="space-y-4">
                            @foreach($company->contacts as $contact)
                                <div class="p-3 bg-slate-900 border border-dark-border rounded-lg relative">
                                    @if($contact->pivot->is_primary)
                                        <span class="absolute top-2 right-2 px-1.5 py-0.5 bg-amber-500/20 text-amber-300 border border-amber-500/30 text-[9px] font-bold rounded">Destinatario Attivo</span>
                                    @endif
                                    <div class="flex justify-between items-start pr-16">
                                        <div class="font-semibold text-white">{{ $contact->nome }} {{ $contact->cognome }}</div>
                                    </div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="px-2 py-0.5 bg-indigo-500/10 text-indigo-300 border border-indigo-500/20 text-[10px] rounded uppercase font-bold">
                                            {{ \App\Models\Contact::ROLES[$contact->pivot->role] ?? ($contact->pivot->role ?: 'Collaboratore') }}
                                        </span>
                                        @if($contact->pivot->is_decision_maker)
                                            <span class="px-2 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-[10px] rounded">Decision Maker</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-300 mt-2">Email: {{ $contact->email_personale ?? 'N/D' }}</div>
                                    <div class="text-xs text-slate-300">Cellulare: {{ $contact->cellulare_diretto ?? 'N/D' }}</div>
                                    
                                    <!-- Messaging Channels -->
                                    <div class="flex flex-wrap gap-2 mt-2">
                                        @if(!empty($contact->messaging_channels['whatsapp']))
                                            <span class="text-[10px] text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20"><i class="fa-brands fa-whatsapp"></i> {{ $contact->messaging_channels['whatsapp'] }}</span>
                                        @endif
                                        @if(!empty($contact->messaging_channels['telegram']))
                                            @php $tgCt = $contact->messaging_channels['telegram']; @endphp
                                            <a href="https://t.me/{{ ltrim($tgCt, '@') }}" target="_blank" class="text-[10px] text-sky-400 bg-sky-500/10 px-1.5 py-0.5 rounded border border-sky-500/20 inline-flex items-center gap-1 hover:underline"><i class="fa-brands fa-telegram"></i> {{ $tgCt }}</a>
                                        @endif
                                    </div>

                                    @if($contact->linkedin_url)
                                        <a href="{{ $contact->linkedin_url }}" target="_blank" class="text-xs text-cyan-400 hover:underline block mt-1.5"><i class="fa-brands fa-linkedin"></i> LinkedIn</a>
                                    @endif
                                    @if($contact->carriera_note)
                                        <div class="text-[11px] text-slate-300 mt-1.5 bg-slate-950 p-1.5 rounded"><strong>Carriera:</strong> {{ $contact->carriera_note }}</div>
                                    @endif

                                    <!-- Contact Sources -->
                                    @if($contact->sources->isNotEmpty())
                                        <div class="mt-2 pt-2 border-t border-dark-border text-[11px] text-slate-400">
                                            <div class="font-semibold text-slate-300 mb-1">Fonti Verificate (Contatto):</div>
                                            @foreach($contact->sources as $csource)
                                                <div class="flex items-center justify-between gap-2 bg-slate-950 p-1 rounded mb-1">
                                                    <a href="{{ $csource->url }}" target="_blank" class="text-cyan-400 hover:underline truncate" title="{{ $csource->url }}">{{ $csource->category }}: {{ $csource->claim_summary ?? $csource->url }}</a>
                                                    @if($csource->captured_at)
                                                        <span class="text-[9px] text-slate-500 whitespace-nowrap">{{ $csource->captured_at->format('d/m/Y H:i') }}</span>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Deals -->
            <div class="bg-dark-card border border-dark-border rounded-xl p-6 shadow-xl">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-bold flex items-center gap-2">
                        <i class="fa-solid fa-handshake text-emerald-400"></i> Trattative
                    </h2>
                    <button type="button" onclick="document.getElementById('new-deal-form').classList.toggle('hidden')" class="bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/30 text-xs px-2.5 py-1 rounded transition" title="Crea nuova trattativa">
                        <i class="fa-solid fa-plus"></i> Nuova
                    </button>
                </div>

                <form id="new-deal-form" action="{{ route('companies.deals.store', $company) }}" method="POST" class="hidden mb-4 p-3 bg-slate-900 border border-emerald-500/30 rounded-lg space-y-2 text-xs">
                    @csrf
                    <input type="text" name="fascia_proposta" required placeholder="Pacchetto / Fascia proposta *" value="Sito Web Professionale & SEO Locale" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-white">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" step="0.01" name="valore_stimato" required value="1500" placeholder="Valore € *" class="bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-white">
                        <select name="stage" class="bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-white">
                            <option value="proposed">Proposto</option>
                            <option value="audited">Approvato</option>
                            <option value="contacted">Contattato</option>
                            <option value="won">Vinto</option>
                        </select>
                    </div>
                    <input type="text" name="modalita_pagamento" value="50% anticipo, 50% saldo a consegna" placeholder="Modalità pagamento" class="w-full bg-slate-950 border border-slate-700 rounded px-2.5 py-1.5 text-white">
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="document.getElementById('new-deal-form').classList.add('hidden')" class="px-2.5 py-1 rounded bg-slate-800 text-slate-300">Annulla</button>
                        <button type="submit" class="px-3 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white font-semibold">Salva Deal</button>
                    </div>
                </form>
                @if($company->deals->isEmpty())
                    <p class="text-slate-400 text-sm italic">Nessun deal registrato.</p>
                @else
                    <div class="space-y-4">
                        @foreach($company->deals as $deal)
                            <div class="p-3 bg-slate-900 border border-dark-border rounded-lg">
                                <div class="flex justify-between items-center">
                                    <span class="font-bold text-amber-400">
                                        @if(str_contains($deal->fascia_proposta, '>= 1000'))
                                            Fascia Custom / Pluriennale
                                        @elseif(str_contains($deal->fascia_proposta, '< 1000'))
                                            Fascia Vetrina / Una tantum
                                        @else
                                            {{ $deal->fascia_proposta }}
                                        @endif
                                    </span>
                                    <span class="text-xs px-2 py-0.5 rounded bg-cyan-500/10 text-cyan-400 uppercase">{{ $deal->stage }}</span>
                                </div>
                                <div class="text-sm font-mono font-bold text-emerald-400 mt-2">€ {{ number_format($deal->valore_stimato, 2, ',', '.') }}</div>
                                <div class="text-xs text-slate-400 mt-1">Pagamento: {{ $deal->modalita_pagamento }}</div>
                                @if($deal->stage === 'proposed')
                                    <form action="{{ route('deals.approve', $deal) }}" method="POST" class="mt-3">
                                        @csrf
                                        <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold py-2 rounded transition flex items-center justify-center gap-1.5">
                                            <i class="fa-solid fa-check"></i> Approva deal (1-Click)
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Column 3: Artefatti & Documenti -->
            <div class="flex flex-col gap-6">
                <!-- Artefatti & Documenti -->
                <div class="bg-dark-card border border-dark-border rounded-xl p-6 shadow-xl">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-bold flex items-center gap-2">
                            <i class="fa-solid fa-file-lines text-cyan-400"></i> Artefatti & Documenti
                        </h2>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="openUploadDocumentModal()" class="bg-cyan-600/20 hover:bg-cyan-600/30 text-cyan-300 border border-cyan-500/30 text-xs px-2.5 py-1 rounded transition" title="Carica file">
                                <i class="fa-solid fa-upload"></i> + Carica File
                            </button>
                            <form action="{{ route('companies.artifacts.generate', $company) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="bg-cyan-600/20 hover:bg-cyan-600/30 text-cyan-300 border border-cyan-500/30 text-xs px-2.5 py-1 rounded transition" title="Genera proposta e artefatti HTML/PDF">
                                    <i class="fa-solid fa-wand-magic-sparkles"></i> Genera
                                </button>
                            </form>
                        </div>
                    </div>
                    @if($company->documents->isEmpty())
                        <p class="text-slate-400 text-sm italic">Nessun artefatto o documento registrato.</p>
                    @else
                        <div class="space-y-3">
                            @foreach($company->documents as $doc)
                                @php
                                    $ext = strtolower(pathinfo($doc->file_path, PATHINFO_EXTENSION));
                                    $docTitle = $doc->title ?? basename($doc->file_path);
                                @endphp
                                <div class="p-3 bg-slate-900 border border-dark-border rounded-lg flex flex-col gap-2">
                                    <div class="flex justify-between items-center">
                                        <span class="font-semibold text-xs text-slate-200 truncate max-w-[220px]" title="{{ $docTitle }}">{{ $docTitle }}</span>
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 bg-cyan-500/10 text-cyan-300 border border-cyan-500/20 text-[10px] font-bold uppercase rounded">{{ $ext ?: ($doc->type ?? 'file') }}</span>
                                            <span class="text-[10px] text-slate-500">v{{ $doc->version }}</span>
                                        </div>
                                    </div>
                                    <div class="text-[11px] font-mono text-slate-400 truncate" title="{{ $doc->file_path }}">{{ $doc->file_path }}</div>
                                    <div class="flex items-center justify-between pt-1 border-t border-slate-800 text-xs">
                                        <span class="text-[10px] text-slate-500">{{ $doc->generated_at?->format('d/m/Y H:i') }}</span>
                                        <div class="flex items-center gap-3">
                                            <a href="{{ route('companies.documents.download', [$company, $doc]) }}" class="text-cyan-400 hover:underline text-xs flex items-center gap-1">
                                                <i class="fa-solid fa-download"></i> Scarica
                                            </a>
                                            @if(in_array($ext, ['md', 'txt', 'csv']))
                                                <form action="{{ route('companies.documents.ingest', [$company, $doc]) }}" method="POST" class="inline">
                                                    @csrf
                                                    <button type="submit" class="bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/30 text-[10px] px-2 py-0.5 rounded transition flex items-center gap-1" title="Assorbi Dati AI">
                                                        <i class="fa-solid fa-brain"></i> Assorbi Dati AI
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Social & Media Intelligence Section -->
        @php
            $latestSnap = $company->snapshots()->latest('checked_at')->first();
            $socialChannelsData = $latestSnap?->social_channels ?? [];
        @endphp

        @if(!empty($socialChannelsData))
            <div class="bg-dark-card border border-dark-border rounded-xl p-6 mb-8 shadow-xl">
                <h2 class="text-lg font-bold mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-photo-film text-pink-400"></i> Social & Media Intelligence (Analisi Canali)
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($socialChannelsData as $platform => $info)
                        <div class="bg-slate-900 border border-dark-border p-4 rounded-lg flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <span class="font-bold text-white uppercase text-sm flex items-center gap-1.5">
                                        @if($platform === 'instagram') <i class="fa-brands fa-instagram text-pink-400"></i>
                                        @elseif($platform === 'facebook') <i class="fa-brands fa-facebook text-blue-400"></i>
                                        @elseif($platform === 'linkedin') <i class="fa-brands fa-linkedin text-cyan-400"></i>
                                        @elseif($platform === 'youtube') <i class="fa-brands fa-youtube text-rose-500"></i>
                                        @elseif($platform === 'soundcloud') <i class="fa-brands fa-soundcloud text-orange-400"></i>
                                        @else <i class="fa-solid fa-share-nodes text-indigo-400"></i>
                                        @endif
                                        {{ ucfirst($platform) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded text-[10px] uppercase font-bold 
                                        @if(($info['stato_attivita'] ?? '') === 'attivo') bg-emerald-500/10 text-emerald-400 border border-emerald-500/20
                                        @elseif(($info['stato_attivita'] ?? '') === 'abbandonato') bg-rose-500/10 text-rose-400 border border-rose-500/20
                                        @else bg-slate-800 text-slate-300
                                        @endif">
                                        {{ $info['stato_attivita'] ?? 'Non verificato' }}
                                    </span>
                                </div>
                                @if(!empty($info['url']))
                                    <a href="{{ $info['url'] }}" target="_blank" class="text-xs text-cyan-400 hover:underline block truncate mb-2" title="{{ $info['url'] }}">
                                        <i class="fa-solid fa-link mr-1"></i>{{ $info['url'] }}
                                    </a>
                                @endif
                                @if(!empty($info['og_title']))
                                    <div class="text-xs text-slate-200 font-medium mb-1"><strong>Titolo:</strong> {{ $info['og_title'] }}</div>
                                @endif
                                @if(!empty($info['frequenza_stimata']))
                                    <div class="text-xs text-slate-300 mb-1"><strong>Frequenza:</strong> {{ $info['frequenza_stimata'] }}</div>
                                @endif
                                @if(!empty($info['temi_contenuti']))
                                    <div class="text-xs text-slate-300 mb-2"><strong>Temi:</strong> {{ $info['temi_contenuti'] }}</div>
                                @endif
                                @if(!empty($info['metriche']) && is_array($info['metriche']))
                                    <div class="flex flex-wrap gap-2 mt-2 pt-2 border-t border-dark-border text-[11px] text-slate-300">
                                        @foreach($info['metriche'] as $mKey => $mVal)
                                            @if($mVal !== null)
                                                <span class="bg-slate-950 px-2 py-0.5 rounded border border-dark-border"><strong>{{ ucfirst(str_replace('_', ' ', $mKey)) }}:</strong> {{ $mVal }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            @if(!empty($info['analysed_at']))
                                <div class="text-[10px] text-slate-500 mt-3 pt-2 border-t border-dark-border">Analizzato: {{ \Carbon\Carbon::parse($info['analysed_at'])->format('d/m/Y H:i') }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Grid Layout: Map & Charts -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
            <!-- Leaflet Map Card -->
            <div class="bg-dark-card border border-dark-border rounded-xl p-6 shadow-xl flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-lg font-bold flex items-center gap-2">
                            <i class="fa-solid fa-map-location-dot text-cyan-400"></i> Localizzazione Geografica
                        </h2>
                        @if($company->lat && $company->lng)
                            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($company->ragione_sociale . ' ' . ($company->indirizzo ?? '')) }}" target="_blank" class="text-xs text-cyan-400 hover:underline flex items-center gap-1 bg-cyan-500/10 px-2.5 py-1 rounded border border-cyan-500/20">
                                <i class="fa-solid fa-map"></i> Apri su Google Maps
                            </a>
                        @endif
                    </div>
                    <div id="map" class="w-full h-64 rounded-lg border border-dark-border z-0"></div>
                </div>
            </div>

            <!-- Chart.js History Card (3 Axes) -->
            <div class="bg-dark-card border border-dark-border rounded-xl p-6 shadow-xl flex flex-col">
                <h2 class="text-lg font-bold mb-4 flex items-center gap-2">
                    <i class="fa-solid fa-chart-line text-emerald-400"></i> Storico Performance (3 Assi)
                </h2>
                <div class="flex-1 relative flex items-center justify-center">
                    <canvas id="auditChart" class="w-full max-h-64"></canvas>
                </div>
            </div>
        </div>

        <!-- Social Followers Chart Card -->
        <div class="bg-dark-card border border-dark-border rounded-xl p-6 mb-8 shadow-xl flex flex-col">
            <h2 class="text-lg font-bold mb-4 flex items-center gap-2">
                <i class="fa-solid fa-users text-pink-400"></i> Confronto Follower / Iscritti Canali Social
            </h2>
            <div class="flex-1 relative flex items-center justify-center">
                <canvas id="followersChart" class="w-full max-h-64"></canvas>
            </div>
        </div>

    </div>

    <!-- Edit Company Modal -->
    <div id="editCompanyModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-3xl w-full p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-sky-400"></i> Modifica Scheda Azienda & Canali
            </h3>
            <form method="POST" action="{{ route('companies.update', $company) }}">
                @csrf
                @method('PUT')
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Ragione Sociale</label>
                        <input type="text" name="ragione_sociale" value="{{ $company->ragione_sociale }}" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Forma Giuridica</label>
                            <input type="text" name="forma_giuridica" value="{{ $company->forma_giuridica }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Partita IVA</label>
                            <input type="text" name="p_iva" value="{{ $company->p_iva }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">PEC</label>
                            <input type="email" name="pec" value="{{ $company->pec }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Codice SDI</label>
                            <input type="text" name="codice_sdi" value="{{ $company->codice_sdi }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Settore</label>
                            <input type="text" name="settore" value="{{ $company->settore }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Nicchia Merceologica</label>
                            <input type="text" name="nicchia_merceologica" value="{{ $company->nicchia_merceologica }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Indirizzo / Comune</label>
                            <input type="text" name="indirizzo" value="{{ $company->indirizzo }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Sito Web</label>
                            <input type="url" name="sito_web" value="{{ $company->sito_web }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Telefono Centralino</label>
                            <input type="text" name="telefono_centralino" value="{{ $company->telefono_centralino }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Email Generica</label>
                            <input type="email" name="email_generica" value="{{ $company->email_generica }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Stima Addetti</label>
                            <input type="number" name="stima_addetti" value="{{ $company->stima_addetti }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">WhatsApp Aziendale</label>
                            <input type="text" name="messaging_channels[whatsapp]" value="{{ $company->messaging_channels['whatsapp'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Telegram Aziendale</label>
                            <input type="text" name="messaging_channels[telegram]" value="{{ $company->messaging_channels['telegram'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Facebook URL</label>
                            <input type="url" name="social_profiles[facebook]" value="{{ $company->social_profiles['facebook'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Instagram URL</label>
                            <input type="url" name="social_profiles[instagram]" value="{{ $company->social_profiles['instagram'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">LinkedIn URL</label>
                            <input type="url" name="social_profiles[linkedin]" value="{{ $company->social_profiles['linkedin'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Google Business URL</label>
                            <input type="url" name="social_profiles[google_business]" value="{{ $company->social_profiles['google_business'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">TripAdvisor URL</label>
                            <input type="url" name="social_profiles[tripadvisor]" value="{{ $company->social_profiles['tripadvisor'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Pagine Gialle URL</label>
                            <input type="url" name="social_profiles[pagine_gialle]" value="{{ $company->social_profiles['pagine_gialle'] ?? '' }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Latitudine</label>
                            <input type="text" name="lat" value="{{ $company->lat }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Longitudine</label>
                            <input type="text" name="lng" value="{{ $company->lng }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Note & Riassunto</label>
                        <textarea name="riassunto" rows="3" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">{{ $company->riassunto }}</textarea>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeEditCompanyModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold px-6 py-2 rounded-lg text-sm transition shadow">Aggiorna Azienda</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Contact Modal -->
    <div id="addContactModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-lg w-full p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-user-plus text-indigo-400"></i> Aggiungi Nuovo Contatto & Decision Maker
            </h3>
            <form method="POST" action="{{ route('contacts.store', $company) }}">
                @csrf
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Nome</label>
                            <input type="text" name="nome" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Cognome</label>
                            <input type="text" name="cognome" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Email Personale</label>
                            <input type="email" name="email_personale" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Cellulare Diretto</label>
                            <input type="text" name="cellulare_diretto" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">WhatsApp</label>
                            <input type="text" name="messaging_channels[whatsapp]" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Telegram</label>
                            <input type="text" name="messaging_channels[telegram]" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Ruolo Aziendale (Standard)</label>
                        <select name="role" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                            @foreach(\App\Models\Contact::ROLES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                            <input type="checkbox" name="is_decision_maker" value="1" class="rounded bg-slate-900 border-dark-border text-cyan-600 focus:ring-0">
                            Decision Maker
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                            <input type="checkbox" name="is_primary" value="1" class="rounded bg-slate-900 border-dark-border text-cyan-600 focus:ring-0">
                            Destinatario Principale
                        </label>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">URL LinkedIn</label>
                        <input type="url" name="linkedin_url" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Note di Carriera / Background</label>
                        <textarea name="carriera_note" rows="2" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Note & Osservazioni</label>
                        <textarea name="note" rows="2" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white"></textarea>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeAddContactModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white px-6 py-2 rounded-lg text-sm font-semibold transition">Salva Contatto</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Attach Existing Contact Modal -->
    <div id="attachContactModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-md w-full p-6 shadow-2xl relative">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-link text-cyan-400"></i> Collega Contatto da Rubrica Globale
            </h3>
            <form method="POST" action="{{ route('companies.attach-contact', $company) }}">
                @csrf
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Seleziona Contatto Esistente</label>
                        <select name="contact_id" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                            <option value="">-- Scegli dalla rubrica --</option>
                            @foreach($allContacts as $ac)
                                <option value="{{ $ac->id }}">{{ $ac->nome }} {{ $ac->cognome }} ({{ $ac->email_personale ?? 'N/D' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Ruolo Aziendale</label>
                        <select name="role" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                            @foreach(\App\Models\Contact::ROLES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-6">
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                            <input type="checkbox" name="is_decision_maker" value="1" class="rounded bg-slate-900 border-dark-border text-cyan-600 focus:ring-0">
                            Decision Maker
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                            <input type="checkbox" name="is_primary" value="1" class="rounded bg-slate-900 border-dark-border text-cyan-600 focus:ring-0">
                            Destinatario Principale
                        </label>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeAttachContactModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-cyan-600 hover:bg-cyan-500 text-white px-6 py-2 rounded-lg text-sm font-semibold transition">Collega Contatto</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Source Modal -->
    <div id="addSourceModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-lg w-full p-6 shadow-2xl relative">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-link text-cyan-400"></i> Registra Fonte Verificata
            </h3>
            <form method="POST" action="{{ route('sources.store') }}">
                @csrf
                <input type="hidden" name="sourceable_type" id="sourceable_type" value="company">
                <input type="hidden" name="sourceable_id" id="sourceable_id" value="{{ $company->id }}">
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Categoria Fonte</label>
                        <select name="category" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                            <option value="sito_web">Sito Web</option>
                            <option value="linkedin">LinkedIn</option>
                            <option value="social">Social Network</option>
                            <option value="registro_imprese">Registro Imprese / P.IVA</option>
                            <option value="stampa_web">Stampa Web / News</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">URL Fonte</label>
                        <input type="url" name="url" required placeholder="https://..." class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Sintesi del Fatto Rilevato (Claim)</label>
                        <textarea name="claim_summary" rows="2" placeholder="Es. Ruolo confermato, sede operativa a Rovigo..." class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Snippet Testuale Grezzo</label>
                        <textarea name="raw_snippet" rows="2" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white font-mono text-xs"></textarea>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Data / Ora Rilevazione</label>
                            <input type="datetime-local" name="captured_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div class="flex items-center pt-6">
                            <label class="flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
                                <input type="checkbox" name="is_verified" value="1" checked class="rounded bg-slate-900 border-dark-border text-cyan-600 focus:ring-0">
                                Fonte Verificata
                            </label>
                        </div>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeAddSourceModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-cyan-600 hover:bg-cyan-500 text-white px-6 py-2 rounded-lg text-sm font-semibold transition">Salva Fonte</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Upload Document Modal -->
    <div id="uploadDocumentModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-lg w-full p-6 shadow-2xl relative">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-xl font-bold text-white flex items-center gap-2">
                    <i class="fa-solid fa-upload text-cyan-400"></i> Carica Documento Aziendale
                </h3>
                <button onclick="closeUploadDocumentModal()" class="text-slate-400 hover:text-white">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <form action="{{ route('companies.documents.upload', $company) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Titolo Documento</label>
                    <input type="text" name="title" placeholder="Es. Report OSINT" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                </div>
                <div>
                    <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Tipo Documento</label>
                    <select name="type" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        <option value="osint_report">osint_report</option>
                        <option value="technical_audit">technical_audit</option>
                        <option value="proposal">proposal</option>
                        <option value="visura">visura</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs uppercase text-slate-400 font-bold mb-1">File (.md, .txt, .pdf, .csv, .json)</label>
                    <input type="file" name="file" accept=".md,.txt,.pdf,.csv,.json" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white file:mr-4 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:font-semibold file:bg-cyan-600/20 file:text-cyan-300 hover:file:bg-cyan-600/30">
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeUploadDocumentModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-cyan-600 hover:bg-cyan-500 text-white px-6 py-2 rounded-lg text-sm font-semibold transition">Carica File</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Map init
            const lat = {{ $company->lat ?? 45.0705 }};
            const lng = {{ $company->lng ?? 11.7901 }};
            const map = L.map('map').setView([lat, lng], 13);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© OpenStreetMap'
            }).addTo(map);

            L.marker([lat, lng]).addTo(map)
                .bindPopup("<b>{{ $company->ragione_sociale }}</b><br>{{ $company->indirizzo ?? '' }}")
                .openPopup();

            // Chart 1: Performance 3 Axes
            @php
                $scoresData = $company->scores->reverse();
                $labels = $scoresData->pluck('evaluated_at')->map(fn($d) => $d?->format('d/m H:i'))->toArray();
                if (empty($labels)) {
                    $labels = [now()->format('d/m H:i')];
                }
                
                $presenzaSitoScores = [];
                $socialDirectoryScores = [];
                $digitalizzazioneScores = [];
                
                if ($scoresData->isEmpty()) {
                    $presenzaSitoScores = [50];
                    $socialDirectoryScores = [50];
                    $digitalizzazioneScores = [50];
                } else {
                    foreach ($scoresData as $s) {
                        $signals = $s->scale_signals ?? [];
                        $presenzaSitoScores[] = $signals['presenza_sito_web'] ?? max(0, min(100, $s->gap_score));
                        $socialDirectoryScores[] = $signals['social_directory'] ?? 50;
                        $digitalizzazioneScores[] = $signals['digitalizzazione_conversione'] ?? 50;
                    }
                }
            @endphp

            const ctx = document.getElementById('auditChart').getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: {!! json_encode($labels) !!},
                    datasets: [
                        {
                            label: 'Presenza & Sito Web',
                            data: {!! json_encode($presenzaSitoScores) !!},
                            borderColor: '#38bdf8',
                            backgroundColor: 'rgba(56, 189, 248, 0.05)',
                            borderWidth: 2,
                            fill: false,
                            tension: 0.2
                        },
                        {
                            label: 'Social & Directory',
                            data: {!! json_encode($socialDirectoryScores) !!},
                            borderColor: '#a855f7',
                            backgroundColor: 'rgba(168, 85, 247, 0.05)',
                            borderWidth: 2,
                            fill: false,
                            tension: 0.2
                        },
                        {
                            label: 'Digitalizzazione & Conversione',
                            data: {!! json_encode($digitalizzazioneScores) !!},
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16, 185, 129, 0.05)',
                            borderWidth: 2,
                            fill: false,
                            tension: 0.2
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { labels: { color: '#94a3b8' } }
                    },
                    scales: {
                        x: { grid: { color: '#334155' }, ticks: { color: '#94a3b8' } },
                        y: { min: 0, max: 100, grid: { color: '#334155' }, ticks: { color: '#94a3b8' } }
                    }
                }
            });

            // Chart 2: Social Followers Bar Chart
            @php
                $latestSnapForChart = $company->snapshots()->latest('checked_at')->first();
                $socialChannelsForChart = $latestSnapForChart?->social_channels ?? [];
                $socialProfiles = $company->social_profiles ?? [];

                $platforms = array_unique(array_merge(array_keys($socialProfiles), array_keys($socialChannelsForChart)));
                $followerLabels = [];
                $followerValues = [];

                foreach ($platforms as $plat) {
                    $pData = $socialChannelsForChart[$plat] ?? [];
                    $metrics = $pData['metriche'] ?? [];
                    $followers = $metrics['followers'] ?? $metrics['iscritti'] ?? $metrics['subscribers'] ?? $metrics['fans'] ?? 0;

                    if (!is_numeric($followers) || $followers == 0) {
                        $desc = ($pData['og_description'] ?? '') . ' ' . ($pData['temi_contenuti'] ?? '');
                        if (preg_match('/([\d\.,]+)\s*(?:k|mila)?\s*(?:follower|followers|iscritti)/ui', $desc, $m)) {
                            $numStr = str_replace(['.', ','], ['', ''], $m[1]);
                            $followers = (int)$numStr;
                            if (str_contains(strtolower($m[0]), 'k') || str_contains(strtolower($m[0]), 'mila')) {
                                $followers *= 1000;
                            }
                        }
                    }

                    $followerLabels[] = ucfirst($plat);
                    $followerValues[] = is_numeric($followers) ? (int)$followers : 0;
                }

                if (empty($followerLabels)) {
                    $followerLabels = ['Nessun follower rilevato'];
                    $followerValues = [0];
                }
            @endphp

            const ctxFollowers = document.getElementById('followersChart').getContext('2d');
            new Chart(ctxFollowers, {
                type: 'bar',
                data: {
                    labels: {!! json_encode($followerLabels) !!},
                    datasets: [{
                        label: 'Follower / Iscritti',
                        data: {!! json_encode($followerValues) !!},
                        backgroundColor: ['#ec4899', '#3b82f6', '#06b6d4', '#e11d48', '#f97316'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        x: { grid: { color: '#334155' }, ticks: { color: '#94a3b8' } },
                        y: { beginAtZero: true, grid: { color: '#334155' }, ticks: { color: '#94a3b8' } }
                    }
                }
            });
        });

        function openEditCompanyModal() {
            document.getElementById('editCompanyModal').classList.remove('hidden');
            document.getElementById('editCompanyModal').classList.add('flex');
        }
        function closeEditCompanyModal() {
            document.getElementById('editCompanyModal').classList.add('hidden');
            document.getElementById('editCompanyModal').classList.remove('flex');
        }

        function openAddContactModal() {
            document.getElementById('addContactModal').classList.remove('hidden');
            document.getElementById('addContactModal').classList.add('flex');
        }
        function closeAddContactModal() {
            document.getElementById('addContactModal').classList.add('hidden');
            document.getElementById('addContactModal').classList.remove('flex');
        }

        function openAttachContactModal() {
            document.getElementById('attachContactModal').classList.remove('hidden');
            document.getElementById('attachContactModal').classList.add('flex');
        }
        function closeAttachContactModal() {
            document.getElementById('attachContactModal').classList.add('hidden');
            document.getElementById('attachContactModal').classList.remove('flex');
        }

        function openAddSourceModal(type, id) {
            document.getElementById('sourceable_type').value = type;
            document.getElementById('sourceable_id').value = id;
            document.getElementById('addSourceModal').classList.remove('hidden');
            document.getElementById('addSourceModal').classList.add('flex');
        }
        function closeAddSourceModal() {
            document.getElementById('addSourceModal').classList.add('hidden');
            document.getElementById('addSourceModal').classList.remove('flex');
        }

        function openUploadDocumentModal() {
            document.getElementById('uploadDocumentModal').classList.remove('hidden');
            document.getElementById('uploadDocumentModal').classList.add('flex');
        }
        function closeUploadDocumentModal() {
            document.getElementById('uploadDocumentModal').classList.add('hidden');
            document.getElementById('uploadDocumentModal').classList.remove('flex');
        }
    </script>

    <!-- Fonti Verificate Catalogate (Full-Width Card) -->
    <div class="bg-dark-card border border-dark-border rounded-xl p-6 mb-8 shadow-xl">
        <details class="group">
            <summary class="flex items-center justify-between cursor-pointer list-none">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-shield-halved text-emerald-400"></i>
                    <h2 class="text-lg font-bold inline">Fonti Verificate Catalogate</h2>
                    <span class="px-2 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-xs rounded-full font-bold">
                        {{ $company->sources->count() }}
                    </span>
                </div>
                <div class="flex items-center gap-3">
                    <button onclick="event.stopPropagation(); openAddSourceModal('company', {{ $company->id }})" class="bg-cyan-600/20 hover:bg-cyan-600/30 text-cyan-300 border border-cyan-500/30 text-xs px-2.5 py-1 rounded transition" title="Aggiungi fonte">
                        <i class="fa-solid fa-plus"></i> + Fonte
                    </button>
                    <i class="fa-solid fa-chevron-down text-slate-400 group-open:rotate-180 transition-transform"></i>
                </div>
            </summary>
            <div class="mt-4 pt-4 border-t border-dark-border">
                @if($company->sources->isEmpty())
                    <p class="text-slate-400 text-sm italic">Nessuna fonte verificata catalogata.</p>
                @else
                    <div class="space-y-2 max-h-96 overflow-y-auto">
                        @foreach($company->sources as $source)
                            <div class="p-3 bg-slate-900 border border-dark-border rounded-lg flex flex-col md:flex-row items-start md:items-center justify-between gap-3">
                                <div class="flex items-center gap-3 flex-wrap md:flex-nowrap min-w-0">
                                    <span class="px-2.5 py-1 bg-indigo-500/10 text-indigo-300 border border-indigo-500/20 text-[11px] font-bold uppercase rounded whitespace-nowrap flex items-center gap-1.5">
                                        @if($source->category === 'registro_imprese') <i class="fa-solid fa-building-columns"></i> Visura Camerale
                                        @elseif($source->category === 'sito_web') <i class="fa-solid fa-globe"></i> Sito Ufficiale
                                        @elseif($source->category === 'social') <i class="fa-solid fa-share-nodes"></i> Social
                                        @elseif($source->category === 'directory') <i class="fa-solid fa-book-bookmark"></i> Directory
                                        @else <i class="fa-solid fa-link"></i> {{ $source->category }}
                                        @endif
                                    </span>
                                    @if($source->claim_summary)
                                        <span class="text-slate-200 text-xs truncate max-w-md" title="{{ $source->claim_summary }}">
                                            {{ $source->claim_summary }}
                                        </span>
                                    @endif
                                </div>
                                <div class="flex items-center gap-4 text-xs shrink-0 w-full md:w-auto justify-between md:justify-end">
                                    @if($source->url)
                                        <a href="{{ $source->url }}" target="_blank" class="text-cyan-400 hover:underline truncate max-w-xs" title="{{ $source->url }}">
                                            <i class="fa-solid fa-link mr-1"></i>{{ $source->url }}
                                        </a>
                                    @endif
                                    @if($source->captured_at)
                                        <span class="text-[11px] text-slate-400 whitespace-nowrap"><i class="fa-solid fa-clock mr-1"></i>{{ $source->captured_at->format('d/m/Y H:i') }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    </div>
</body>
</html>
