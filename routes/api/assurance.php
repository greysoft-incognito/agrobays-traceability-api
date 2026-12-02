<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Assurance\DocumentController;
use App\Http\Controllers\Assurance\ProfileController;
use App\Http\Controllers\Assurance\SubmissionController;
use App\Http\Controllers\Assurance\SubmissionCredentialController;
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

        Route::get('submissions', [SubmissionController::class, 'index'])->name('submissions.index');
        Route::get('submissions/{submission}', [SubmissionController::class, 'show'])->whereUuid('submission')->name('submissions.show');
        Route::post('documents/{document}/submissions', [SubmissionController::class, 'store'])->whereUuid('document')->name('submissions.store');
        Route::post('submissions/{submission}/retry', [SubmissionController::class, 'retry'])->whereUuid('submission')->name('submissions.retry');
        Route::post('submissions/{submission}/check', [SubmissionController::class, 'check'])->whereUuid('submission')->name('submissions.check');

        Route::middleware('role:'.AccessLevel::CLIENT_ADMIN->value)->group(function () {
            Route::get('submission-credentials', [SubmissionCredentialController::class, 'index'])->name('submission-credentials.index');
            Route::put('submission-credentials/{pathway}', [SubmissionCredentialController::class, 'update'])->where('pathway', '[a-z0-9-]+')->name('submission-credentials.update');
        });
    });
});
