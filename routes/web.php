<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/contacts', [DashboardController::class, 'contactsIndex'])->name('contacts.index');

Route::post('/command', [DashboardController::class, 'executeCommand'])->name('command.execute');
Route::post('/deals/{deal}/approve', [DashboardController::class, 'approveDeal'])->name('deals.approve');

Route::get('/companies/{company}', [DashboardController::class, 'showCompany'])->name('companies.show');
Route::put('/companies/{company}', [DashboardController::class, 'updateCompany'])->name('companies.update');
Route::post('/companies/{company}/confirm-draft', [DashboardController::class, 'confirmDraft'])->name('companies.confirm-draft');
Route::post('/companies/{company}/contacts', [DashboardController::class, 'storeContact'])->name('contacts.store');
Route::post('/companies/{company}/attach-contact', [DashboardController::class, 'attachExistingContact'])->name('companies.attach-contact');
Route::post('/companies/{company}/set-primary-contact', [DashboardController::class, 'setPrimaryContact'])->name('companies.set-primary-contact');

Route::put('/contacts/{contact}', [DashboardController::class, 'updateContact'])->name('contacts.update');
Route::post('/contacts/{contact}/enrich', [DashboardController::class, 'enrichContact'])->name('contacts.enrich');
Route::post('/sources', [DashboardController::class, 'storeSource'])->name('sources.store');
Route::post('/companies/{company}/enrich', [DashboardController::class, 'enrichCompany'])->name('companies.enrich');
Route::post('/queue/retry-failed', [DashboardController::class, 'retryFailedJobs'])->name('queue.retry-failed');
