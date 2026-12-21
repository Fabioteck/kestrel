<!DOCTYPE html>
<html lang="it" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kestrel - Rubrica Contatti Globale</title>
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
</head>
<body class="bg-dark-bg text-slate-100 min-h-screen font-sans antialiased">
    <div class="max-w-7xl mx-auto px-4 py-8">
        
        <!-- Header -->
        <div class="mb-8 flex items-center justify-between">
            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-sm text-cyan-400 hover:underline mb-2">
                    <i class="fa-solid fa-arrow-left"></i> Torna alla Dashboard
                </a>
                <h1 class="text-3xl font-extrabold text-white flex items-center gap-3">
                    <i class="fa-solid fa-address-book text-indigo-400"></i> Rubrica Contatti B2B (Asset Indipendente)
                </h1>
                <p class="text-slate-400 text-sm mt-1">Gestione centralizzata di persone fisiche, decision maker e storico aziendale.</p>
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

        <!-- Search / Filter -->
        <div class="bg-dark-card border border-dark-border rounded-xl p-6 mb-8 shadow-xl">
            <form method="GET" action="{{ route('contacts.index') }}" class="flex flex-col md:flex-row gap-4 items-center justify-between">
                <div class="w-full md:w-2/3 flex gap-2">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cerca per nome, cognome, email o telefono..." class="w-full bg-slate-900 border border-dark-border rounded-lg px-4 py-2.5 text-sm text-white focus:outline-none focus:border-cyan-500">
                    <button type="submit" class="bg-cyan-600 hover:bg-cyan-500 text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition">
                        <i class="fa-solid fa-search"></i> Cerca
                    </button>
                </div>
                @if(request('q'))
                    <a href="{{ route('contacts.index') }}" class="text-sm text-slate-400 hover:text-white underline">Resetta filtri</a>
                @endif
            </form>
        </div>

        <!-- Contacts Grid / Table -->
        <div class="bg-dark-card border border-dark-border rounded-xl shadow-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-900 border-b border-dark-border text-xs uppercase text-slate-400 font-semibold tracking-wider">
                            <th class="p-4">Persona</th>
                            <th class="p-4">Contatti & Canali</th>
                            <th class="p-4">Aziende Collegate & Ruolo</th>
                            <th class="p-4">Carriera / Note</th>
                            <th class="p-4 text-right">Azioni</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-dark-border text-sm">
                        @forelse($contacts as $contact)
                            <tr class="hover:bg-slate-800/50 transition">
                                <td class="p-4">
                                    <div class="font-bold text-white text-base">{{ $contact->nome }} {{ $contact->cognome }}</div>
                                    <div class="flex flex-wrap gap-2 mt-1">
                                        @if($contact->linkedin_url)
                                            <a href="{{ $contact->linkedin_url }}" target="_blank" class="text-xs text-cyan-400 hover:underline flex items-center gap-1">
                                                <i class="fa-brands fa-linkedin"></i> LinkedIn
                                            </a>
                                        @endif
                                        @if(!empty($contact->social_profiles['facebook']))
                                            <a href="{{ $contact->social_profiles['facebook'] }}" target="_blank" class="text-xs text-blue-400 hover:underline"><i class="fa-brands fa-facebook"></i> FB</a>
                                        @endif
                                        @if(!empty($contact->social_profiles['instagram']))
                                            <a href="{{ $contact->social_profiles['instagram'] }}" target="_blank" class="text-xs text-pink-400 hover:underline"><i class="fa-brands fa-instagram"></i> IG</a>
                                        @endif
                                    </div>
                                </td>
                                <td class="p-4 space-y-1">
                                    <div class="text-xs text-slate-300"><i class="fa-solid fa-envelope mr-1 text-slate-500"></i> {{ $contact->email_personale ?? 'N/D' }}</div>
                                    <div class="text-xs text-slate-300"><i class="fa-solid fa-phone mr-1 text-slate-500"></i> {{ $contact->cellulare_diretto ?? 'N/D' }}</div>
                                    @if(!empty($contact->messaging_channels['whatsapp']))
                                        <div class="text-xs text-emerald-400"><i class="fa-brands fa-whatsapp mr-1"></i> WA: {{ $contact->messaging_channels['whatsapp'] }}</div>
                                    @endif
                                    @if(!empty($contact->messaging_channels['telegram']))
                                        @php $tgIdx = $contact->messaging_channels['telegram']; @endphp
                                        <a href="https://t.me/{{ ltrim($tgIdx, '@') }}" target="_blank" class="text-xs text-sky-400 hover:underline inline-flex items-center gap-1"><i class="fa-brands fa-telegram"></i> TG: {{ $tgIdx }}</a>
                                    @endif
                                </td>
                                <td class="p-4 space-y-2">
                                    @forelse($contact->companies as $company)
                                        <div class="bg-slate-900 p-2 rounded border border-dark-border text-xs flex flex-col gap-1">
                                            <a href="{{ route('companies.show', $company) }}" class="font-semibold text-cyan-400 hover:underline flex items-center gap-1.5">
                                                <i class="fa-solid fa-building text-slate-400"></i> Azienda censita: {{ $company->ragione_sociale }}
                                                @if($company->pivot->is_primary)
                                                    <span class="text-[9px] bg-amber-500/20 text-amber-300 px-1.5 py-0.2 rounded">Principale</span>
                                                @endif
                                            </a>
                                            <div class="flex items-center gap-2">
                                                <span class="px-2 py-0.5 bg-indigo-500/10 text-indigo-300 border border-indigo-500/20 rounded text-[10px] uppercase font-bold">
                                                    {{ \App\Models\Contact::ROLES[$company->pivot->role] ?? ($company->pivot->role ?: 'Collaboratore') }}
                                                </span>
                                                @if($company->pivot->is_decision_maker)
                                                    <span class="px-1.5 py-0.5 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded text-[10px]">Decision Maker</span>
                                                @endif
                                            </div>
                                        </div>
                                    @empty
                                        <span class="text-xs text-slate-500 italic">Nessuna azienda associata</span>
                                    @endforelse
                                </td>
                                <td class="p-4 text-xs text-slate-400 max-w-xs">
                                    <div class="font-mono text-[10px] text-cyan-300 mb-1 uppercase">Sorgente: {{ $contact->sorgente }}</div>
                                    @if($contact->carriera_note)
                                        <div class="text-slate-300 mb-1"><strong>Carriera:</strong> {{ $contact->carriera_note }}</div>
                                    @endif
                                    <div class="truncate text-slate-400" title="{{ $contact->note }}">{{ $contact->note ?? 'Nessuna nota' }}</div>
                                </td>
                                <td class="p-4 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <form action="{{ route('contacts.enrich', $contact) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-xs px-3 py-2 rounded-lg transition shadow-md flex items-center gap-1" title="Arricchisci dati contatto online">
                                                <i class="fa-solid fa-magnifying-glass-arrow-right"></i> Arricchisci
                                            </button>
                                        </form>
                                        <button onclick="openEditContactModal({{ $contact->id }}, '{{ addslashes($contact->nome) }}', '{{ addslashes($contact->cognome) }}', '{{ addslashes($contact->email_personale) }}', '{{ addslashes($contact->cellulare_diretto) }}', '{{ addslashes($contact->linkedin_url) }}', '{{ addslashes($contact->carriera_note) }}', '{{ addslashes($contact->note) }}', '{{ addslashes($contact->messaging_channels['whatsapp'] ?? '') }}', '{{ addslashes($contact->messaging_channels['telegram'] ?? '') }}', '{{ addslashes($contact->social_profiles['facebook'] ?? '') }}', '{{ addslashes($contact->social_profiles['instagram'] ?? '') }}')" class="bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-xs px-3.5 py-2 rounded-lg transition shadow-md flex items-center gap-1.5">
                                            <i class="fa-solid fa-pen-to-square"></i> Modifica
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-8 text-center text-slate-400 italic">Nessun contatto trovato nella rubrica.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($contacts->hasPages())
                <div class="p-4 bg-slate-900 border-t border-dark-border">
                    {{ $contacts->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Edit Contact Modal -->
    <div id="editContactModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-dark-card border border-dark-border rounded-xl max-w-2xl w-full p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
            <h3 class="text-xl font-bold text-white mb-4 flex items-center gap-2">
                <i class="fa-solid fa-user-pen text-sky-400"></i> Modifica Contatto Rubrica
            </h3>
            <form id="editContactForm" method="POST" action="">
                @csrf
                @method('PUT')
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Nome</label>
                            <input type="text" name="nome" id="edit_nome" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Cognome</label>
                            <input type="text" name="cognome" id="edit_cognome" required class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Email Personale</label>
                            <input type="email" name="email_personale" id="edit_email" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Cellulare Diretto</label>
                            <input type="text" name="cellulare_diretto" id="edit_cellulare" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">WhatsApp (N° / Chat)</label>
                            <input type="text" name="messaging_channels[whatsapp]" id="edit_whatsapp" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Telegram (Username)</label>
                            <input type="text" name="messaging_channels[telegram]" id="edit_telegram" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">LinkedIn URL</label>
                            <input type="url" name="linkedin_url" id="edit_linkedin" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Facebook URL</label>
                            <input type="url" name="social_profiles[facebook]" id="edit_facebook" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                        <div>
                            <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Instagram URL</label>
                            <input type="url" name="social_profiles[instagram]" id="edit_instagram" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Note di Carriera & Background</label>
                        <textarea name="carriera_note" id="edit_carriera_note" rows="2" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs uppercase text-slate-400 font-bold mb-1">Note & Osservazioni Generali</label>
                        <textarea name="note" id="edit_note" rows="2" class="w-full bg-slate-900 border border-dark-border rounded-lg px-3 py-2 text-sm text-white"></textarea>
                    </div>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" onclick="closeEditContactModal()" class="bg-slate-800 hover:bg-slate-700 text-slate-300 px-4 py-2 rounded-lg text-sm transition">Annulla</button>
                    <button type="submit" class="bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold px-6 py-2 rounded-lg text-sm transition shadow">Salva Modifiche</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditContactModal(id, nome, cognome, email, cellulare, linkedin, carrieraNote, note, whatsapp, telegram, facebook, instagram) {
            const form = document.getElementById('editContactForm');
            form.action = `/contacts/${id}`;
            document.getElementById('edit_nome').value = nome;
            document.getElementById('edit_cognome').value = cognome;
            document.getElementById('edit_email').value = email !== 'null' ? email : '';
            document.getElementById('edit_cellulare').value = cellulare !== 'null' ? cellulare : '';
            document.getElementById('edit_linkedin').value = linkedin !== 'null' ? linkedin : '';
            document.getElementById('edit_carriera_note').value = carrieraNote !== 'null' ? carrieraNote : '';
            document.getElementById('edit_note').value = note !== 'null' ? note : '';
            document.getElementById('edit_whatsapp').value = whatsapp !== 'null' ? whatsapp : '';
            document.getElementById('edit_telegram').value = telegram !== 'null' ? telegram : '';
            document.getElementById('edit_facebook').value = facebook !== 'null' ? facebook : '';
            document.getElementById('edit_instagram').value = instagram !== 'null' ? instagram : '';
            document.getElementById('editContactModal').classList.remove('hidden');
            document.getElementById('editContactModal').classList.add('flex');
        }

        function closeEditContactModal() {
            document.getElementById('editContactModal').classList.add('hidden');
            document.getElementById('editContactModal').classList.remove('flex');
        }
    </script>
</body>
</html>
