<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractTemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PublicFormController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::get('/f/{token}', [PublicFormController::class, 'show'])->name('public-forms.show');
Route::post('/f/{token}', [PublicFormController::class, 'store'])->name('public-forms.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('templates', [ContractTemplateController::class, 'index'])->name('templates.index');
    Route::post('templates', [ContractTemplateController::class, 'store'])->name('templates.store');
    Route::get('templates/review/{draft}', [ContractTemplateController::class, 'review'])->name('templates.review');
    Route::post('templates/review/{draft}', [ContractTemplateController::class, 'confirm'])->name('templates.confirm');

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::post('clients/{client}/contracts', [ContractController::class, 'store'])->name('clients.contracts.store');

    Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::post('contracts/{contract}/link', [ContractController::class, 'refreshLink'])->name('contracts.link');
    Route::get('contracts/{contract}/download', [ContractController::class, 'download'])->name('contracts.download');
});

require __DIR__.'/settings.php';
