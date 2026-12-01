<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Field\LabelCodeController;
use App\Http\Controllers\Field\SyncController;
use Illuminate\Support\Facades\Route;

$capturers = 'role:'.collect(AccessLevel::capturers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant', $capturers])->group(function () {
    Route::get('sync/bootstrap', [SyncController::class, 'bootstrap'])->name('sync.bootstrap');
    Route::post('events/sync', [SyncController::class, 'push'])->name('events.sync');
    Route::post('label-codes/reserve', [LabelCodeController::class, 'reserve'])->name('label-codes.reserve');
});
