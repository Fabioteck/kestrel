<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\IntelligenceSource;
use App\Services\OllamaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class CompanyDocumentController extends Controller
{
    public function uploadDocument(Request $request, Company $company)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:md,txt,pdf,csv,json|max:10240',
            'title' => 'nullable|string|max:255',
            'type' => 'nullable|string|max:50',
        ]);

        $file = $request->file('file');
        $filePath = $file->store("company_documents/{$company->id}", 'local');

        CompanyDocument::create([
            'company_id' => $company->id,
            'title' => $validated['title'] ?? $file->getClientOriginalName(),
            'type' => $validated['type'] ?? $file->getClientOriginalExtension(),
            'file_path' => $filePath,
            'version' => 1,
            'generated_at' => Carbon::now(),
        ]);

        return back()->with('success', 'Documento caricato con successo.');
    }

    public function downloadDocument(Company $company, CompanyDocument $document)
    {
        if ($document->company_id !== $company->id) {
            abort(403);
        }

        if (!Storage::disk('local')->exists($document->file_path)) {
            return back()->with('error', 'File non trovato sullo storage.');
        }

        return Storage::disk('local')->download($document->file_path);
    }

    public function ingestDocument(Company $company, CompanyDocument $document)
    {
        if ($document->company_id !== $company->id) {
            abort(403);
        }

        if (!Storage::disk('local')->exists($document->file_path)) {
            return back()->with('error', 'File non trovato sullo storage.');
        }

        $content = Storage::disk('local')->get($document->file_path);

        IntelligenceSource::updateOrCreate(
            [
                'sourceable_type' => Company::class,
                'sourceable_id' => $company->id,
                'url' => "document://company_documents/{$document->id}",
            ],
            [
                'category' => 'documento_interno',
                'claim_summary' => $document->title ?? ('Documento #' . $document->id),
                'raw_snippet' => mb_substr($content, 0, 3000),
                'captured_at' => Carbon::now(),
                'is_verified' => true,
            ]
        );

        $ollama = new OllamaService();
        $extracted = $ollama->extractCompanyData($content);

        $updateData = [];
        foreach (['p_iva', 'pec', 'indirizzo', 'stima_addetti', 'note_campo'] as $field) {
            if (empty($company->{$field}) && !empty($extracted[$field])) {
                $updateData[$field] = $extracted[$field];
            }
        }

        if (!empty($updateData)) {
            $company->update($updateData);
        }

        return back()->with('success', 'Documento ingerito e dati aziendali aggiornati con successo tramite AI.');
    }

    public function destroyCompany(Company $company)
    {
        $name = $company->ragione_sociale;
        $company->sources()->delete();
        $company->snapshots()->delete();
        $company->scores()->delete();
        $company->deals()->delete();
        $company->documents()->delete();
        $company->contacts()->detach();
        $company->delete();

        return redirect()->route('companies.index')->with('success', "Azienda '{$name}' eliminata definitivamente.");
    }
}
