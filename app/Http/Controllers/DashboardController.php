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
            ->paginate(15);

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

        RunCompanyAuditJob::dispatch($company);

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
            ExecuteMassiveSearchJob::dispatch($prompt);
            return back()
                ->with('last_search_mode', 'massive')
                ->with('success', "🚀 Job di Ricerca Massiva Web (Discovery & Batch) per '{$prompt}' avviato in background su Redis! Riceverai un report Telegram a completamento.");
        }

        $parsed = $ollamaService->parseCommand($prompt);

        if (empty($parsed)) {
            return back()->with('last_search_mode', $searchMode)->with('error', 'Nessuna risposta da Ollama su M1.');
        }

        $companyName = $parsed['ragione_sociale'] ?? null;

        if (!$companyName || strtolower($companyName) === 'null' || trim($companyName) === '') {
            return back()
                ->with('last_search_mode', $searchMode)
                ->with('info', '⚠️ Ollama non ha rilevato una ragione sociale valida per l\'inserimento singolo. Se intendevi cercare più aziende, seleziona "Ricerca Massiva Web" o usa termini come "ristoranti a Rovigo". (JSON: ' . json_encode($parsed) . ')');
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
            'ateco' => 'VERIFICATO',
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

        RunCompanyAuditJob::dispatch($company);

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
        EnrichEntityJob::dispatch($company);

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
}
