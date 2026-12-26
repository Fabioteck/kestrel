<?php

use App\Http\Controllers\CompanyDocumentController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/contacts', [DashboardController::class, 'contactsIndex'])->name('contacts.index');

Route::post('/command', [DashboardController::class, 'executeCommand'])->name('command.execute');
Route::post('/deals/{deal}/approve', [DashboardController::class, 'approveDeal'])->name('deals.approve');

Route::get('/companies/{company}', [DashboardController::class, 'showCompany'])->name('companies.show');
Route::put('/companies/{company}', [DashboardController::class, 'updateCompany'])->name('companies.update');
Route::delete('/companies/{company}', [CompanyDocumentController::class, 'destroyCompany'])->name('companies.destroy');
Route::post('/companies/{company}/confirm-draft', [DashboardController::class, 'confirmDraft'])->name('companies.confirm-draft');
Route::post('/companies/{company}/contacts', [DashboardController::class, 'storeContact'])->name('contacts.store');
Route::post('/companies/{company}/attach-contact', [DashboardController::class, 'attachExistingContact'])->name('companies.attach-contact');
Route::post('/companies/{company}/set-primary-contact', [DashboardController::class, 'setPrimaryContact'])->name('companies.set-primary-contact');

Route::put('/contacts/{contact}', [DashboardController::class, 'updateContact'])->name('contacts.update');
Route::post('/contacts/{contact}/enrich', [DashboardController::class, 'enrichContact'])->name('contacts.enrich');
Route::post('/sources', [DashboardController::class, 'storeSource'])->name('sources.store');
Route::post('/companies/{company}/enrich', [DashboardController::class, 'enrichCompany'])->name('companies.enrich');
Route::post('/queue/retry-failed', [DashboardController::class, 'retryFailedJobs'])->name('queue.retry-failed');

Route::get('/companies', [DashboardController::class, 'companiesIndex'])->name('companies.index');
Route::get('/companies/export-csv', [DashboardController::class, 'exportCsv'])->name('companies.export.csv');
Route::post('/companies/import-csv', [DashboardController::class, 'importCsv'])->name('companies.import.csv');
Route::get('/api/system/live', [DashboardController::class, 'liveSystemMetrics'])->name('api.system.live');

Route::delete('/deals/{deal}', [DashboardController::class, 'destroyDeal'])->name('deals.destroy');

Route::post('/contacts', [DashboardController::class, 'storeGlobalContact'])->name('contacts.global.store');

Route::post('/companies/{company}/deals', [DashboardController::class, 'storeCompanyDeal'])->name('companies.deals.store');
Route::post('/companies/{company}/generate-artifacts', [DashboardController::class, 'generateCompanyArtifacts'])->name('companies.artifacts.generate');
Route::post('/companies/{company}/documents/upload', [CompanyDocumentController::class, 'uploadDocument'])->name('companies.documents.upload');
Route::get('/companies/{company}/documents/{document}/download', [CompanyDocumentController::class, 'downloadDocument'])->name('companies.documents.download');
Route::post('/companies/{company}/documents/{document}/ingest', [CompanyDocumentController::class, 'ingestDocument'])->name('companies.documents.ingest');

Route::get('/docs/architecture', function () {
    $md = file_exists(base_path('PIPELINE_ARCHITECTURE.md'))
        ? file_get_contents(base_path('PIPELINE_ARCHITECTURE.md'))
        : '# Documentazione non trovata';
    $htmlContent = \Illuminate\Support\Str::markdown($md);
    return view('docs-architecture', compact('htmlContent'));
})->name('docs.architecture');

Route::post("/companies/{company}/toggle-lock", function (\App\Models\Company $company) {
    $company->update(["is_locked" => !$company->is_locked]);
    return back()->with("status", $company->is_locked ? "Dati azienda bloccati e protetti." : "Dati azienda sbloccati.");
})->name("companies.toggle-lock");


use App\Http\Controllers\SettingsController;
Route::get("/settings", [SettingsController::class, "index"])->name("settings.index");
Route::post("/settings/general", [SettingsController::class, "updateGeneral"])->name("settings.general");
Route::post("/settings/domains", [SettingsController::class, "updateDomains"])->name("settings.domains");
Route::post("/settings/settori", [SettingsController::class, "storeSettore"])->name("settings.settore.store");
Route::post("/settings/service", [SettingsController::class, "serviceAction"])->name("settings.service");
