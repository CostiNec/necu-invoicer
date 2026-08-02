<?php

use App\Http\Controllers\AnnexTaskImportController;
use App\Http\Controllers\AnnexTemplateController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyIndexController;
use App\Http\Controllers\FactureazaSyncController;
use App\Http\Controllers\InvoiceAnnexController;
use App\Http\Controllers\InvoiceAnnexPdfController;
use App\Http\Controllers\InvoiceAnnexSignatureController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceEmissionController;
use App\Http\Controllers\InvoiceIndexController;
use App\Http\Controllers\InvoiceTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function (): void {
    Route::redirect('/account', '/companies')->name('account');
    Route::get('/companies', CompanyIndexController::class)->name('companies.index');
    Route::get('/invoices', InvoiceIndexController::class)->name('invoices.index');
    Route::post('/factureaza/sync', FactureazaSyncController::class)->name('factureaza.sync');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
    Route::get('/companies/{company}/template', [InvoiceTemplateController::class, 'edit'])->name('companies.template.edit');
    Route::put('/companies/{company}/template', [InvoiceTemplateController::class, 'update'])->name('companies.template.update');
    Route::get('/companies/{company}/annex-template', [AnnexTemplateController::class, 'edit'])->name('companies.annex-template.edit');
    Route::put('/companies/{company}/annex-template', [AnnexTemplateController::class, 'update'])->name('companies.annex-template.update');
    Route::get('/companies/{company}/invoices/create', [InvoiceController::class, 'create'])->name('companies.invoices.create');
    Route::post('/companies/{company}/annex-tasks/import', AnnexTaskImportController::class)->name('companies.annex-tasks.import');
    Route::post('/companies/{company}/invoices', [InvoiceController::class, 'store'])->name('companies.invoices.store');
    Route::get('/invoices/{invoice}', [InvoiceAnnexController::class, 'show'])->name('invoices.edit');
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::get('/invoices/{invoice}/annex', [InvoiceAnnexController::class, 'show'])->name('invoices.annex.review');
    Route::put('/invoices/{invoice}/annex', [InvoiceAnnexController::class, 'update'])->name('invoices.annex.update');
    Route::get('/invoices/{invoice}/annex/pdf', InvoiceAnnexPdfController::class)->name('invoices.annex.pdf');
    Route::post('/invoices/{invoice}/annex/signature/local', [InvoiceAnnexSignatureController::class, 'signLocal'])->name('invoices.annex.signature.local');
    Route::post('/invoices/{invoice}/annex/signature', [InvoiceAnnexSignatureController::class, 'store'])->name('invoices.annex.signature.store');
    Route::get('/invoices/{invoice}/annex/signature', [InvoiceAnnexSignatureController::class, 'download'])->name('invoices.annex.signature.download');
    Route::post('/invoices/{invoice}/emit', InvoiceEmissionController::class)->name('invoices.emit');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
