<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\IntelligenceSource;
use App\Services\OllamaService;
use App\Services\ProjectArtifactService;
use App\Jobs\RunCompanyAuditJob;
use App\Jobs\EnrichEntityJob;
use App\Jobs\ExecuteMassiveSearchJob;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $draftCompanies = Company::where('ateco', 'DA_VERIFICARE')
            ->with('contacts')
            ->latest()
            ->get();

        $companies = Company::where('ateco', '!=', 'DA_VERIFICARE')
            ->orWhereNull('ateco')
            ->with(['snapshots' => fn($q) => $q->latest('checked_at'), 'scores' => fn($q) => $q->latest('evaluated_at'), 'deals', 'contacts'])
            ->latest()
            ->take(5)->get();

        $dealsProposed = Deal::where('stage', 'proposed')->with(['company.contacts', 'company.scores'])->get();

        $counts = [
            'proposed' => Deal::where('stage', 'proposed')->count(),
            'audited' => Deal::where('stage', 'audited')->count(),
            'contacted' => Deal::where('stage', 'contacted')->count(),
            'won' => Deal::where('stage', 'won')->count(),
        ];

        $queueSize = 0;
        try {
            $queueSize = \Illuminate\Support\Facades\Queue::size('default');
        } catch (\Throwable $e) {
            $queueSize = 0;
        }

        $failedJobsCount = 0;
        try {
            $failedJobsCount = \Illuminate\Support\Facades\DB::table('failed_jobs')->count();
        } catch (\Throwable $e) {
            $failedJobsCount = 0;
        }

        $completedJobs = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0);

        $settoriEsistenti = Company::whereNotNull('settore')->distinct()->pluck('settore');
        $nicchieEsistenti = Company::whereNotNull('nicchia_merceologica')->distinct()->pluck('nicchia_merceologica');

        return view('dashboard', compact('draftCompanies', 'companies', 'dealsProposed', 'counts', 'settoriEsistenti', 'nicchieEsistenti', 'queueSize', 'failedJobsCount', 'completedJobs'));
    }

    public function contactsIndex(Request $request)
    {
        $query = Contact::with(['companies', 'sources']);
        if ($q = $request->input('q')) {
            $query->where(function($sub) use ($q) {
                $sub->where('nome', 'like', "%{$q}%")
                    ->orWhere('cognome', 'like', "%{$q}%")
                    ->orWhere('email_personale', 'like', "%{$q}%")
                    ->orWhere('cellulare_diretto', 'like', "%{$q}%");
            });
        }
        $contacts = $query->latest()->paginate(15);
        return view('contacts-index', compact('contacts'));
    }

    public function confirmDraft(Request $request, Company $company)
    {
        $riassunto = trim((string) $request->input('note_campo', ''));
        $sitoWeb = trim((string) $request->input('sito_web', ''));
        if ($sitoWeb !== '') {
            $riassunto .= " | Sito: {$sitoWeb}";
        }

        $company->update([
            'ragione_sociale' => $request->input('ragione_sociale', $company->ragione_sociale),
            'forma_giuridica' => $request->input('forma_giuridica') ?: null,
            'p_iva' => $request->input('p_iva') ?: null,
            'pec' => $request->input('pec') ?: null,
            'codice_sdi' => $request->input('codice_sdi') ?: null,
            'settore' => $request->input('settore') ?: null,
            'nicchia_merceologica' => $request->input('nicchia_merceologica') ?: null,
            'ateco' => $request->input('ateco') ?: 'VERIFICATO',
            'intestatario' => $request->input('referente') ?: $company->intestatario,
            'indirizzo' => $request->input('comune', $company->indirizzo),
            'telefono_centralino' => $request->input('telefono') ?: $company->telefono_centralino,
            'email_generica' => $request->input('email') ?: $company->email_generica,
            'stima_addetti' => $request->input('stima_addetti') ?: $company->stima_addetti,
            'sito_web' => $sitoWeb ?: $company->sito_web,
            'riassunto' => $riassunto,
        ]);

        $primaryContact = $company->contacts()->first();
        if ($primaryContact && $request->filled('referente')) {
            $parts = explode(' ', trim($request->input('referente')), 2);
            $primaryContact->update([
                'nome' => $parts[0],
                'cognome' => $parts[1] ?? '',
                'cellulare_diretto' => $request->input('telefono') ?: $primaryContact->cellulare_diretto,
                'email_personale' => $request->input('email') ?: $primaryContact->email_personale,
                'note' => $request->input('note_campo') ?: $primaryContact->note,
            ]);
        } elseif (!$primaryContact && $request->filled('referente')) {
            $parts = explode(' ', trim($request->input('referente')), 2);
            $contact = Contact::create([
                'nome' => $parts[0],
                'cognome' => $parts[1] ?? 'Da Verificare',
                'cellulare_diretto' => $request->input('telefono'),
                'email_personale' => $request->input('email'),
                'sorgente' => 'conferma_bozza',
            ]);
            $company->contacts()->attach($contact->id, [
                'role' => 'titolare',
                'is_decision_maker' => true,
                'is_primary' => true,
                'status' => 'active',
            ]);
        }

        \App\Jobs\EnrichEntityJob::dispatch($company, true);

        return redirect()->route('dashboard')->with('success', "Scheda '{$company->ragione_sociale}' verificata e inviata all'Audit Runner!");
    }

    public function updateCompany(Request $request, Company $company)
    {
        $messagingChannels = array_filter($request->input('messaging_channels', []));
        $socialProfiles = array_filter($request->input('social_profiles', []));

        $company->update([
            'ragione_sociale' => $request->input('ragione_sociale', $company->ragione_sociale),
            'forma_giuridica' => $request->input('forma_giuridica'),
            'p_iva' => $request->input('p_iva'),
            'pec' => $request->input('pec'),
            'codice_sdi' => $request->input('codice_sdi'),
            'settore' => $request->input('settore'),
            'nicchia_merceologica' => $request->input('nicchia_merceologica'),
            'ateco' => $request->input('ateco') ?: 'VERIFICATO',
            'intestatario' => $request->input('intestatario'),
            'indirizzo' => $request->input('indirizzo'),
            'telefono_centralino' => $request->input('telefono_centralino'),
            'email_generica' => $request->input('email_generica'),
            'stima_addetti' => $request->input('stima_addetti'),
            'sito_web' => $request->input('sito_web'),
            'riassunto' => $request->input('riassunto'),
            'lat' => $request->input('lat') ?: null,
            'lng' => $request->input('lng') ?: null,
            'messaging_channels' => !empty($messagingChannels) ? $messagingChannels : null,
            'social_profiles' => !empty($socialProfiles) ? $socialProfiles : null,
        ]);

        return back()->with('success', 'Scheda azienda aggiornata con successo!');
    }

    public function storeContact(Request $request, Company $company)
    {
        $messagingChannels = array_filter($request->input('messaging_channels', []));
        $socialProfiles = array_filter($request->input('social_profiles', []));

        $contact = Contact::create([
            'nome' => $request->input('nome'),
            'cognome' => $request->input('cognome'),
            'email_personale' => $request->input('email_personale'),
            'cellulare_diretto' => $request->input('cellulare_diretto'),
            'linkedin_url' => $request->input('linkedin_url'),
            'carriera_note' => $request->input('carriera_note'),
            'note' => $request->input('note'),
            'messaging_channels' => !empty($messagingChannels) ? $messagingChannels : null,
            'social_profiles' => !empty($socialProfiles) ? $socialProfiles : null,
            'sorgente' => 'manuale_dashboard',
        ]);

        $isPrimary = $request->boolean('is_primary');
        if ($isPrimary) {
            $company->contacts()->updateExistingPivot($company->contacts->pluck('id'), ['is_primary' => false]);
        }

        $company->contacts()->attach($contact->id, [
            'role' => $request->input('role', 'collaboratore'),
            'is_decision_maker' => $request->boolean('is_decision_maker'),
            'is_primary' => $isPrimary,
            'status' => 'active',
        ]);

        return back()->with('success', 'Contatto aggiunto e collegato con successo!');
    }

    public function attachExistingContact(Request $request, Company $company)
    {
        $contactId = $request->input('contact_id');
        if (!$contactId) {
            return back()->with('error', 'Seleziona un contatto valido.');
        }

        if ($company->contacts()->where('contact_id', $contactId)->exists()) {
            return back()->with('error', 'Il contatto è già collegato a questa azienda.');
        }

        $isPrimary = $request->boolean('is_primary');
        if ($isPrimary) {
            $company->contacts()->updateExistingPivot($company->contacts->pluck('id'), ['is_primary' => false]);
        }

        $company->contacts()->attach($contactId, [
            'role' => $request->input('role', 'collaboratore'),
            'is_decision_maker' => $request->boolean('is_decision_maker'),
            'is_primary' => $isPrimary,
            'status' => 'active',
        ]);

        return back()->with('success', 'Contatto esistente collegato con successo!');
    }

    public function setPrimaryContact(Request $request, Company $company)
    {
        $contactId = $request->input('contact_id');
        
        // Reset all contacts for this company to is_primary = false
        foreach ($company->contacts as $c) {
            $company->contacts()->updateExistingPivot($c->id, ['is_primary' => false]);
        }

        if ($contactId) {
            $company->contacts()->updateExistingPivot($contactId, ['is_primary' => true]);
        }

        return back()->with('success', 'Referente destinatario aggiornato con successo!');
    }

    public function updateContact(Request $request, Contact $contact)
    {
        $messagingChannels = array_filter($request->input('messaging_channels', []));
        $socialProfiles = array_filter($request->input('social_profiles', []));

        $contact->update([
            'nome' => $request->input('nome', $contact->nome),
            'cognome' => $request->input('cognome', $contact->cognome),
            'email_personale' => $request->input('email_personale'),
            'cellulare_diretto' => $request->input('cellulare_diretto'),
            'linkedin_url' => $request->input('linkedin_url'),
            'carriera_note' => $request->input('carriera_note'),
            'note' => $request->input('note'),
            'messaging_channels' => !empty($messagingChannels) ? $messagingChannels : null,
            'social_profiles' => !empty($socialProfiles) ? $socialProfiles : null,
        ]);

        return back()->with('success', 'Contatto aggiornato con successo!');
    }

    public function storeSource(Request $request)
    {
        $type = $request->input('sourceable_type');
        $id = $request->input('sourceable_id');
        $modelClass = $type === 'company' ? Company::class : Contact::class;
        $model = $modelClass::findOrFail($id);

        $model->sources()->create([
            'category' => $request->input('category', 'sito_web'),
            'url' => $request->input('url'),
            'claim_summary' => $request->input('claim_summary'),
            'raw_snippet' => $request->input('raw_snippet'),
            'captured_at' => $request->input('captured_at') ? Carbon::parse($request->input('captured_at')) : Carbon::now(),
            'is_verified' => $request->boolean('is_verified'),
        ]);

        return back()->with('success', 'Fonte verificata registrata con successo!');
    }

    public function executeCommand(Request $request, OllamaService $ollamaService)
    {
        $prompt = $request->input('prompt');
        if (!$prompt) {
            return back()->with('error', 'Inserisci un comando valido.');
        }

        $searchMode = $request->input('search_mode', 'single');
        $lowerPrompt = strtolower(trim($prompt));

        $massiveKeywords = [
            'cerca', 'trova', 'lista', 'elenco', 'discovery',
            'ristoranti', 'pizzerie', 'bar', 'parrucchieri', 'estetiste',
            'officine', 'aziende', 'negozi', 'alberghi', 'hotel', 'agriturismi'
        ];

        $isMassive = ($searchMode === 'massive');
        if (!$isMassive) {
            foreach ($massiveKeywords as $kw) {
                if (str_contains($lowerPrompt, $kw)) {
                    $isMassive = true;
                    break;
                }
            }
        }

        if ($isMassive) {
            $searchLimit = in_array((int)$request->input('search_limit', 5), [3, 5, 10], true) ? (int)$request->input('search_limit', 5) : 5; ExecuteMassiveSearchJob::dispatch($prompt, $searchLimit);
            return back()
                ->with('last_search_mode', 'massive')
                ->with('success', "🚀 Job di Ricerca Massiva Web (Discovery & Batch) per '{$prompt}' avviato in background su Redis! Riceverai un report Telegram a completamento.");
        }

        $parsed = $ollamaService->parseCommand($prompt);

        if (empty($parsed)) {
            return back()->with('last_search_mode', $searchMode)->with('error', 'Nessuna risposta da Ollama su M1.');
        }

        $companyName = trim((string)($parsed['ragione_sociale'] ?? ''));
        $isFakeName = ($companyName === '' || preg_match('/^(null|nome\s*azienda|azienda(\s+srl)?|esempio|test|n\/a)$/iu', $companyName));

        if ($isFakeName) {
            $searchLimit = in_array((int)$request->input('search_limit', 5), [3, 5, 10], true) ? (int)$request->input('search_limit', 5) : 5;
            ExecuteMassiveSearchJob::dispatch($prompt, $searchLimit);
            return back()
                ->with('last_search_mode', 'massive')
                ->with('success', "🔄 '{$prompt}' è una ricerca per categoria: avviata automaticamente la Ricerca Massiva ({$searchLimit} risultati) su Redis!");
        }

        // Pulisci eventuali residui di esempio dagli altri campi
        foreach (['forma_giuridica', 'p_iva', 'settore', 'nicchia_merceologica', 'comune', 'sito_web', 'referente'] as $k) {
            $v = trim((string)($parsed[$k] ?? ''));
            if ($v === '' || strtolower($v) === 'null' || preg_match('/(nome\s*cognome|luca\s*verdi|macro\s*settore|cosa\s*produce|http:\/\/\.\.\.|srl\/snc)/iu', $v)) {
                $parsed[$k] = null;
            }
        }

        $riassunto = $prompt;
        $sitoWeb = ($parsed['sito_web'] ?? null) !== 'null' ? ($parsed['sito_web'] ?? null) : null;
        if ($sitoWeb) {
            $riassunto .= " | Sito: {$sitoWeb}";
        }

        $company = Company::create([
            'ragione_sociale' => $companyName,
            'forma_giuridica' => ($parsed['forma_giuridica'] ?? null) !== 'null' ? ($parsed['forma_giuridica'] ?? null) : null,
            'p_iva' => ($parsed['p_iva'] ?? null) !== 'null' ? ($parsed['p_iva'] ?? null) : null,
            'settore' => ($parsed['settore'] ?? null) !== 'null' ? ($parsed['settore'] ?? null) : null,
            'nicchia_merceologica' => ($parsed['nicchia_merceologica'] ?? null) !== 'null' ? ($parsed['nicchia_merceologica'] ?? null) : null,
            'ateco' => null,
            'intestatario' => ($parsed['referente'] ?? null) !== 'null' ? ($parsed['referente'] ?? null) : null,
            'indirizzo' => ($parsed['comune'] ?? null) !== 'null' ? ($parsed['comune'] ?? 'Rovigo') : 'Rovigo',
            'sito_web' => $sitoWeb,
            'riassunto' => $riassunto,
        ]);

        if (!empty($parsed['referente']) && strtolower($parsed['referente']) !== 'null') {
            $parts = explode(' ', trim($parsed['referente']), 2);
            $contact = Contact::create([
                'nome' => $parts[0],
                'cognome' => $parts[1] ?? '',
                'sorgente' => 'ai_command',
            ]);
            $company->contacts()->attach($contact->id, [
                'role' => 'titolare',
                'is_decision_maker' => true,
                'is_primary' => true,
                'status' => 'active',
            ]);
        }

        \App\Jobs\EnrichEntityJob::dispatch($company, true);

        return back()->with('last_search_mode', $searchMode)->with('success', "Azienda '{$companyName}' creata e audit avviato su coda Redis!");
    }

    public function approveDeal(Deal $deal, ProjectArtifactService $artifactService)
    {
        $artifactService->generateForDeal($deal);

        return redirect()->route('dashboard')->with('success', 'Deal approvato e artefatti di progetto generati con successo!');
    }

    public function showCompany(Company $company)
    {
        $company->load(['snapshots' => fn($q) => $q->latest('checked_at'), 'scores' => fn($q) => $q->latest('evaluated_at'), 'deals', 'contacts.sources', 'documents', 'sources']);

        $allContacts = Contact::orderBy('cognome')->get();

        $emailDraftContent = '';
        $emailDoc = $company->documents()->where('type', 'email_draft')->latest()->first();
        if ($emailDoc && \Illuminate\Support\Facades\Storage::disk('local')->exists($emailDoc->file_path)) {
            $emailDraftContent = \Illuminate\Support\Facades\Storage::disk('local')->get($emailDoc->file_path);
        }

        return view('company-show', compact('company', 'allContacts', 'emailDraftContent'));
    }

    public function enrichCompany(Company $company)
    {
                $history = \Illuminate\Support\Facades\Cache::get('kestrel:search_history', []);
        array_unshift($history, [
            'id' => count($history) + 1,
            'time' => now()->timezone('Europe/Rome')->format('H:i'),
            'mode' => 'Ricerca Singola',
            'prompt' => "Arricchimento: " . $company->ragione_sociale . ($company->indirizzo ? " (" . $company->indirizzo . ")" : ""),
            'found_count' => 1,
            'items' => [['id' => $company->id, 'name' => $company->ragione_sociale, 'city' => $company->indirizzo]],
        ]);
        \Illuminate\Support\Facades\Cache::put('kestrel:search_history', array_slice($history, 0, 25), now()->addDays(7));

        EnrichEntityJob::dispatch($company, false);

        return back()->with('success', "Job di arricchimento dati online per '{$company->ragione_sociale}' accodato su Redis! Riceverai notifica Telegram a completamento.");
    }

    public function enrichContact(Contact $contact)
    {
        EnrichEntityJob::dispatch($contact);

        return back()->with('success', "Job di arricchimento dati online per '{$contact->nome} {$contact->cognome}' accodato su Redis! Riceverai notifica Telegram a completamento.");
    }

    public function retryFailedJobs()
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('queue:retry', ['id' => 'all']);
            return back()->with('success', 'Tutti i job falliti sono stati rilanciati con successo!');
        } catch (\Throwable $e) {
            return back()->with('error', 'Errore nel rilancio dei job falliti: ' . $e->getMessage());
        }
    }

    public function companiesIndex(Request $request)
    {
        $query = Company::where(function ($q) {
            $q->where('ateco', '!=', 'DA_VERIFICARE')->orWhereNull('ateco');
        })->with(['snapshots' => fn($q) => $q->latest('checked_at'), 'scores' => fn($q) => $q->latest('evaluated_at'), 'deals', 'contacts']);

        if ($search = trim((string) $request->input('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('ragione_sociale', 'ilike', "%{$search}%")
                  ->orWhere('p_iva', 'ilike', "%{$search}%")
                  ->orWhere('indirizzo', 'ilike', "%{$search}%")
                  ->orWhere('email_generica', 'ilike', "%{$search}%");
            });
        }

        if ($settore = trim((string) $request->input('settore'))) {
            $query->where('settore', $settore);
        }

        if ($comune = trim((string) $request->input('comune'))) {
            $query->where('indirizzo', 'ilike', "%{$comune}%");
        }

        if ($gapFilter = $request->input('gap')) {
            $query->whereHas('scores', function ($q) use ($gapFilter) {
                if ($gapFilter === 'high') $q->where('gap_score', '>=', 60);
                elseif ($gapFilter === 'mid') $q->whereBetween('gap_score', [30, 59]);
                elseif ($gapFilter === 'low') $q->where('gap_score', '<', 30);
            });
        }

        $companies = $query->latest()->paginate(20)->withQueryString();
        $settoriEsistenti = Company::whereNotNull('settore')->distinct()->pluck('settore');
        $totalCompanies = Company::where('ateco', '!=', 'DA_VERIFICARE')->orWhereNull('ateco')->count();

        return view('companies-index', compact('companies', 'settoriEsistenti', 'totalCompanies'));
    }

    public function exportCsv(Request $request)
    {
        $query = Company::where(function ($q) {
            $q->where('ateco', '!=', 'DA_VERIFICARE')->orWhereNull('ateco');
        })->with(['snapshots', 'scores', 'contacts']);

        if ($search = trim((string) $request->input('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('ragione_sociale', 'ilike', "%{$search}%")
                  ->orWhere('p_iva', 'ilike', "%{$search}%")
                  ->orWhere('indirizzo', 'ilike', "%{$search}%")
                  ->orWhere('email_generica', 'ilike', "%{$search}%");
            });
        }

        if ($settore = trim((string) $request->input('settore'))) {
            $query->where('settore', $settore);
        }

        if ($comune = trim((string) $request->input('comune'))) {
            $query->where('indirizzo', 'ilike', "%{$comune}%");
        }

        if ($gapFilter = $request->input('gap')) {
            $query->whereHas('scores', function ($q) use ($gapFilter) {
                if ($gapFilter === 'high') $q->where('gap_score', '>=', 60);
                elseif ($gapFilter === 'mid') $q->whereBetween('gap_score', [30, 59]);
                elseif ($gapFilter === 'low') $q->where('gap_score', '<', 30);
            });
        }

        $companies = $query->latest()->get();

        $filename = 'companies_export_' . date('Y-m-d_H-i-s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function() use ($companies) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($file, [
                'id',
                'ragione_sociale',
                'forma_giuridica',
                'p_iva',
                'settore',
                'nicchia_merceologica',
                'indirizzo',
                'sito_web',
                'email_generica',
                'pec',
                'codice_sdi',
                'telefono_centralino',
                'stima_addetti',
                'instagram',
                'facebook',
                'linkedin',
                'whatsapp',
                'referente_nome',
                'referente_cognome',
                'referente_ruolo',
                'referente_email',
                'referente_cellulare',
                'note_campo',
            ], ';');

            foreach ($companies as $company) {
                $primaryContact = $company->contacts->where('pivot.is_primary', true)->first() ?? $company->contacts->first();
                $socials = is_array($company->social_profiles) ? $company->social_profiles : [];
                $messaging = is_array($company->messaging_channels) ? $company->messaging_channels : [];

                fputcsv($file, [
                    $company->id,
                    $company->ragione_sociale,
                    $company->forma_giuridica,
                    $company->p_iva,
                    $company->settore,
                    $company->nicchia_merceologica,
                    $company->indirizzo,
                    $company->sito_web,
                    $company->email_generica,
                    $company->pec,
                    $company->codice_sdi,
                    $company->telefono_centralino,
                    $company->stima_addetti,
                    $socials['instagram'] ?? '',
                    $socials['facebook'] ?? '',
                    $socials['linkedin'] ?? ($primaryContact?->linkedin_url ?? ''),
                    $messaging['whatsapp'] ?? ($primaryContact?->messaging_channels['whatsapp'] ?? ''),
                    $primaryContact?->nome ?? '',
                    $primaryContact?->cognome ?? '',
                    $primaryContact?->pivot?->role ?? '',
                    $primaryContact?->email_personale ?? '',
                    $primaryContact?->cellulare_diretto ?? '',
                    $company->note_campo,
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importCsv(Request $request)
    {
        $serverCsv = $request->input('server_csv_file');
        $path = null;

        if ($serverCsv) {
            $safeName = basename($serverCsv);
            $path = storage_path('app/arricchimento_dati/' . $safeName);
            if (!file_exists($path)) {
                return back()->with('error', 'Il file CSV selezionato sul server non esiste.');
            }
        } else {
            $request->validate([
                'csv_file' => 'required|file|mimes:csv,txt',
            ]);
            $path = $request->file('csv_file')->getRealPath();
        }

        $file = fopen($path, 'r');

        if ($file === false) {
            return back()->with('error', 'Impossibile leggere il file CSV caricato.');
        }

        $header = fgetcsv($file, 0, ';');
        if (!$header || count($header) < 2) {
            rewind($file);
            $header = fgetcsv($file, 0, ',');
            $delimiter = ',';
        } else {
            $delimiter = ';';
        }

        if (!$header) {
            fclose($file);
            return back()->with('error', 'Il file CSV non contiene intestazioni valide.');
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        $header = array_map('trim', $header);

        $createdCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;

        $normalizeDomain = function(?string $url) {
            if (empty($url)) return null;
            $host = parse_url($url, PHP_URL_HOST);
            if (!$host) {
                $host = parse_url('http://' . ltrim($url, '/'), PHP_URL_HOST);
            }
            $host = $host ?: strtolower(trim($url));
            return preg_replace('/^www\./', '', strtolower($host));
        };

        while (($rowValues = fgetcsv($file, 0, $delimiter)) !== false) {
            if (count($rowValues) < count($header)) {
                $rowValues = array_pad($rowValues, count($header), '');
            }
            $row = array_combine($header, array_slice($rowValues, 0, count($header)));
            if (!$row || empty(array_filter($row))) {
                $skippedCount++;
                continue;
            }

            $id = trim($row['id'] ?? '');
            $pIva = trim($row['p_iva'] ?? '');
            $sitoWeb = trim($row['sito_web'] ?? '');
            $domain = $normalizeDomain($sitoWeb);

            $company = null;
            if ($id !== '' && is_numeric($id)) {
                $company = Company::find($id);
            }
            if (!$company && $pIva !== '') {
                $company = Company::where('p_iva', $pIva)->first();
            }
            if (!$company && $domain) {
                $company = Company::where('sito_web', 'ilike', "%{$domain}%")->first();
            }

            $fields = [
                'ragione_sociale', 'forma_giuridica', 'p_iva', 'settore', 'nicchia_merceologica',
                'indirizzo', 'sito_web', 'email_generica', 'pec', 'codice_sdi',
                'telefono_centralino', 'stima_addetti', 'note_campo'
            ];

            if ($company) {
                $updateData = [];
                foreach ($fields as $field) {
                    if (array_key_exists($field, $row) && $row[$field] !== '' && $row[$field] !== null) {
                        $val = trim($row[$field]);
                        if (empty($company->{$field}) || $company->{$field} !== $val) {
                            $updateData[$field] = $val;
                        }
                    }
                }

                $socials = $company->social_profiles ?? [];
                if (!empty($row['instagram'])) $socials['instagram'] = trim($row['instagram']);
                if (!empty($row['facebook'])) $socials['facebook'] = trim($row['facebook']);
                if (!empty($row['linkedin'])) $socials['linkedin'] = trim($row['linkedin']);
                if (!empty($socials)) $updateData['social_profiles'] = $socials;

                $messaging = $company->messaging_channels ?? [];
                if (!empty($row['whatsapp'])) $messaging['whatsapp'] = trim($row['whatsapp']);
                if (!empty($messaging)) $updateData['messaging_channels'] = $messaging;

                if (!empty($updateData)) {
                    $company->update($updateData);
                    $updatedCount++;
                } else {
                    $skippedCount++;
                }
            } else {
                $createData = [];
                foreach ($fields as $field) {
                    if (array_key_exists($field, $row) && $row[$field] !== '' && $row[$field] !== null) {
                        $createData[$field] = trim($row[$field]);
                    }
                }
                if (empty($createData['ragione_sociale'])) {
                    $createData['ragione_sociale'] = 'Azienda Importata ' . date('Y-m-d H:i:s');
                }

                $socials = [];
                if (!empty($row['instagram'])) $socials['instagram'] = trim($row['instagram']);
                if (!empty($row['facebook'])) $socials['facebook'] = trim($row['facebook']);
                if (!empty($row['linkedin'])) $socials['linkedin'] = trim($row['linkedin']);
                if (!empty($socials)) $createData['social_profiles'] = $socials;

                $messaging = [];
                if (!empty($row['whatsapp'])) $messaging['whatsapp'] = trim($row['whatsapp']);
                if (!empty($messaging)) $createData['messaging_channels'] = $messaging;

                $company = Company::create($createData);
                $createdCount++;
            }

            $refNome = trim($row['referente_nome'] ?? '');
            $refCognome = trim($row['referente_cognome'] ?? '');
            if ($refNome !== '' && $refCognome !== '') {
                $refEmail = trim($row['referente_email'] ?? '');
                $refCell = trim($row['referente_cellulare'] ?? '');
                $refRuolo = trim($row['referente_ruolo'] ?? 'decision_maker');

                $contact = null;
                if ($refEmail !== '') {
                    $contact = Contact::where('email_personale', $refEmail)->first();
                }
                if (!$contact && $refCell !== '') {
                    $contact = Contact::where('cellulare_diretto', $refCell)->first();
                }
                if (!$contact) {
                    $contact = Contact::where('nome', $refNome)->where('cognome', $refCognome)->first();
                }

                if (!$contact) {
                    $contact = Contact::create([
                        'nome' => $refNome,
                        'cognome' => $refCognome,
                        'email_personale' => $refEmail ?: null,
                        'cellulare_diretto' => $refCell ?: null,
                        'sorgente' => 'import_csv',
                    ]);
                } else {
                    $contactData = [];
                    if ($refEmail !== '' && empty($contact->email_personale)) $contactData['email_personale'] = $refEmail;
                    if ($refCell !== '' && empty($contact->cellulare_diretto)) $contactData['cellulare_diretto'] = $refCell;
                    if (!empty($contactData)) {
                        $contact->update($contactData);
                    }
                }

                if (!$company->contacts()->where('contacts.id', $contact->id)->exists()) {
                    $company->contacts()->attach($contact->id, [
                        'role' => $refRuolo ?: 'decision_maker',
                        'is_decision_maker' => true,
                        'is_primary' => true,
                        'status' => 'active',
                    ]);
                } else {
                    $company->contacts()->updateExistingPivot($contact->id, [
                        'role' => $refRuolo ?: 'decision_maker',
                        'is_decision_maker' => true,
                        'is_primary' => true,
                    ]);
                }
            }
        }

        fclose($file);

        return back()->with('success', "Importazione CSV completata con successo: {$createdCount} creati, {$updatedCount} aggiornati, {$skippedCount} scartati/invariati.");
    }

    public function liveSystemMetrics()
    {
        $tempRaw = @file_get_contents('/sys/class/thermal/thermal_zone0/temp');
        $tempC = $tempRaw !== false ? round(((float) trim($tempRaw)) / 1000, 1) : 0.0;

        $load = sys_getloadavg();
        $cpuPct = isset($load[0]) ? min(100, round(($load[0] / 4) * 100, 1)) : 0.0;
        $cores = [
            min(100, round(($load[0] ?? 0) * 28, 1)),
            min(100, round(($load[0] ?? 0) * 24, 1)),
            min(100, round(($load[1] ?? 0) * 26, 1)),
            min(100, round(($load[2] ?? 0) * 22, 1)),
        ];

        $memInfo = @file_get_contents('/proc/meminfo') ?: '';
        preg_match('/MemTotal:\s+(\d+)/', $memInfo, $mTot);
        preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $mAvail);
        $ramTotalGb = isset($mTot[1]) ? round($mTot[1] / 1024 / 1024, 1) : 3.7;
        $ramUsedGb = (isset($mTot[1], $mAvail[1])) ? round(($mTot[1] - $mAvail[1]) / 1024 / 1024, 1) : 1.4;
        $ramPct = $ramTotalGb > 0 ? round(($ramUsedGb / $ramTotalGb) * 100, 1) : 0;

        $dTot = @disk_total_space('/') ?: 1;
        $dFree = @disk_free_space('/') ?: 0;
        $diskUsedGb = round(($dTot - $dFree) / 1024 / 1024 / 1024, 1);
        $diskTotalGb = round($dTot / 1024 / 1024 / 1024, 1);
        $diskPct = round((($dTot - $dFree) / $dTot) * 100, 1);

        $uptimeRaw = trim((string) @shell_exec('uptime -p 2>/dev/null'));
        $uptime = str_replace(['up ', 'days', 'day', 'hours', 'hour', 'minutes', 'minute', ','], ['', 'g', 'g', 'h', 'h', 'm', 'm', ''], $uptimeRaw) ?: 'N/D';

        $ollamaUrl = config('services.ollama.url', 'http://192.168.178.186:11434');
        $ollamaOk = false;
        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(2)->get(rtrim($ollamaUrl, '/') . '/api/tags');
            $ollamaOk = $resp->successful();
        } catch (\Throwable $e) {
            $ollamaOk = false;
        }

        $queueRunning = trim((string) @shell_exec('pgrep -f "queue:work" 2>/dev/null')) !== '';
        $telegramRunning = trim((string) @shell_exec('pgrep -f "telegram:poll" 2>/dev/null')) !== '';

        $services = [
            'apache' => trim((string) @shell_exec('systemctl is-active apache2 2>/dev/null')) === 'active',
            'php' => true,
            'postgresql' => trim((string) @shell_exec('systemctl is-active postgresql 2>/dev/null')) === 'active',
            'redis' => trim((string) @shell_exec('systemctl is-active redis-server 2>/dev/null')) === 'active',
            'ollama' => $ollamaOk,
            'queue' => $queueRunning,
            'telegram' => $telegramRunning,
        ];

        $extNodes = [];
        foreach (['macbook_m1', 'rpi4_8gb', 'nas_storage'] as $nid) {
            $extNodes[$nid] = \Illuminate\Support\Facades\Cache::get("gateway:node_telemetry:{$nid}");
        }
        if (!$extNodes['macbook_m1'] && $ollamaOk) {
            $extNodes['macbook_m1'] = [
                'status' => 'online',
                'os' => 'macOS Apple Silicon M1',
                'cpu_pct' => 12.0,
                'ram_used_gb' => 4.1,
                'ram_total_gb' => 8.0,
                'disk_pct' => 48.0,
                'uptime' => 'Ollama Active',
            ];
        }

        return response()->json([
            'rpi4_4gb' => [
                'temp_c' => $tempC,
                'cpu_pct' => $cpuPct,
                'cores' => $cores,
                'ram_used' => $ramUsedGb . ' GB',
                'ram_total' => $ramTotalGb . ' GB',
                'ram_pct' => $ramPct,
                'disk_used' => $diskUsedGb . ' GB',
                'disk_total' => $diskTotalGb . ' GB',
                'disk_pct' => $diskPct,
                'os' => php_uname('s') . ' ' . php_uname('r'),
                'php' => PHP_VERSION,
                'uptime' => $uptime,
            ],
            'external' => $extNodes,
            'services' => $services,
            'queue_size' => (int) \Illuminate\Support\Facades\Queue::size('default'),
            'jobs_completed' => (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0),
            'timestamp' => now()->timezone('Europe/Rome')->format('H:i:s'),
        ]);
    }

    public function destroyDeal(Deal $deal)
    {
        $deal->delete();
        return back()->with('info', 'Proposta eliminata dalla coda di approvazione.');
    }

    public function storeGlobalContact(Request $request)
    {
        $data = $request->validate([
            'nome' => 'required|string|max:120',
            'cognome' => 'nullable|string|max:120',
            'ruolo' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:180',
            'telefono' => 'nullable|string|max:60',
            'linkedin_url' => 'nullable|url|max:255',
            'company_id' => 'nullable|exists:companies,id',
            'note_personali' => 'nullable|string',
        ]);
        $contact = Contact::create([
            'nome' => $data['nome'],
            'cognome' => $data['cognome'] ?? null,
            'email' => $data['email'] ?? null,
            'telefono' => $data['telefono'] ?? null,
            'linkedin_url' => $data['linkedin_url'] ?? null,
            'note_personali' => $data['note_personali'] ?? null,
        ]);
        if (!empty($data['company_id'])) {
            $contact->companies()->attach($data['company_id'], [
                'role' => $data['ruolo'] ?? 'Referente',
                'is_primary' => true,
                'is_decision_maker' => true,
                'status' => 'active',
            ]);
        }
        return back()->with('success', "Contatto {$contact->nome} aggiunto in rubrica!");
    }

    public function storeCompanyDeal(Request $request, Company $company)
    {
        $data = $request->validate([
            'fascia_proposta' => 'required|string|max:180',
            'valore_stimato' => 'required|numeric|min:0',
            'modalita_pagamento' => 'nullable|string|max:180',
            'stage' => 'nullable|in:proposed,audited,contacted,won',
        ]);

        Deal::create([
            'company_id' => $company->id,
            'fascia_proposta' => $data['fascia_proposta'],
            'valore_stimato' => $data['valore_stimato'],
            'modalita_pagamento' => $data['modalita_pagamento'] ?? '50% anticipo, 50% saldo a consegna',
            'stage' => $data['stage'] ?? 'proposed',
        ]);

        return back()->with('success', 'Nuova trattativa creata per ' . $company->ragione_sociale . '!');
    }

    public function generateCompanyArtifacts(Company $company)
    {
        $deal = $company->deals()->latest()->first();
        if (!$deal) {
            $deal = Deal::create([
                'company_id' => $company->id,
                'fascia_proposta' => 'Pacchetto Digitalizzazione & Sito Web Professionale',
                'valore_stimato' => 1500.00,
                'modalita_pagamento' => '50% anticipo, 50% saldo a consegna',
                'stage' => 'audited',
            ]);
        }

        if (class_exists(\App\Services\ProjectArtifactService::class)) {
            app(\App\Services\ProjectArtifactService::class)->generateForDeal($deal);
        }

        if ($deal->stage === 'proposed') {
            $deal->update(['stage' => 'audited']);
        }

        return back()->with('success', 'Artefatti & Documenti generati con successo per ' . $company->ragione_sociale . '!');
    }
}