<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Genealogy\BatchController;
use App\Http\Controllers\Genealogy\EventController;
use Illuminate\Support\Facades\Route;

$capturers = 'role:'.collect(AccessLevel::capturers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () use ($capturers) {
    Route::get('events', [EventController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::post('events', [EventController::class, 'store'])->middleware($capturers)->name('events.store');

    Route::get('batches', [BatchController::class, 'index'])->name('batches.index');
    Route::get('batches/{batch}', [BatchController::class, 'show'])->name('batches.show');
    Route::get('batches/{batch}/events', [BatchController::class, 'events'])->name('batches.events');
    Route::get('batches/{batch}/genealogy', [BatchController::class, 'genealogy'])->name('batches.genealogy');
    Route::get('batches/{batch}/trace', [BatchController::class, 'trace'])->name('batches.trace');
});
