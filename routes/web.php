<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContractBulkController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\ContractTemplateController;
use App\Http\Controllers\PublicFormController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('clients.index')
        : redirect()->route('login');
})->name('home');

Route::get('/f/{token}', [PublicFormController::class, 'show'])->name('public-forms.show');
Route::post('/f/{token}', [PublicFormController::class, 'store'])->name('public-forms.store');

Route::middleware(['auth', 'active'])->group(function () {
    Route::redirect('dashboard', '/clients')->name('dashboard');

    Route::get('templates', [ContractTemplateController::class, 'index'])->name('templates.index');
    Route::post('templates', [ContractTemplateController::class, 'store'])->name('templates.store');
    Route::get('templates/review/{draft}', [ContractTemplateController::class, 'review'])->name('templates.review');
    Route::post('templates/review/{draft}', [ContractTemplateController::class, 'confirm'])->name('templates.confirm');
    Route::get('templates/{template}', [ContractTemplateController::class, 'show'])->name('templates.show');
    Route::post('templates/{template}/edit', [ContractTemplateController::class, 'edit'])->name('templates.edit');
    Route::post('templates/{template}/fields', [ContractTemplateController::class, 'updateFields'])->name('templates.fields.update');
    Route::delete('templates/{template}', [ContractTemplateController::class, 'destroy'])->name('templates.destroy');

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
    Route::post('clients/{client}/contracts', [ContractController::class, 'store'])->name('clients.contracts.store');

    Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
    Route::get('contracts/bulk', [ContractBulkController::class, 'create'])->name('contracts.bulk');
    Route::post('contracts/bulk', [ContractBulkController::class, 'store'])->name('contracts.bulk.store');
    Route::get('contracts/bulk/zip', [ContractBulkController::class, 'zip'])->name('contracts.bulk.zip');
    Route::get('contracts/bulk/sample/{template}', [ContractBulkController::class, 'sample'])->name('contracts.bulk.sample');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::put('contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
    Route::post('contracts/{contract}/link', [ContractController::class, 'refreshLink'])->name('contracts.link');
    Route::get('contracts/{contract}/download', [ContractController::class, 'download'])->name('contracts.download');
    Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');

    Route::middleware('admin')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
    });
});

require __DIR__.'/settings.php';
