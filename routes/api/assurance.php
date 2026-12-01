<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Assurance\DocumentController;
use App\Http\Controllers\Assurance\ProfileController;
use App\Http\Controllers\Assurance\ValidationRunController;
use Illuminate\Support\Facades\Route;

$managers = 'role:'.collect(AccessLevel::registryManagers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () use ($managers) {
    Route::get('profiles', [ProfileController::class, 'index'])->name('profiles.index');
    Route::get('profile-versions/{profileVersion}', [ProfileController::class, 'version'])->whereUuid('profileVersion')->name('profile-versions.show');

    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->whereUuid('document')->name('documents.show');
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->whereUuid('document')->name('documents.download');

    Route::middleware($managers)->group(function () {
        Route::post('validation-runs', [ValidationRunController::class, 'store'])->name('validation-runs.store');
        Route::get('validation-runs/latest', [ValidationRunController::class, 'latest'])->name('validation-runs.latest');
        Route::get('validation-runs/lots', [ValidationRunController::class, 'lots'])->name('validation-runs.lots');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
    });
});
