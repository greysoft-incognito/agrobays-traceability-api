<?php

use App\Http\Controllers\Contracts\EventSchemaController;
use Illuminate\Support\Facades\Route;

Route::prefix('schemas/events')->name('schemas.events.')->group(function () {
    Route::get('/', [EventSchemaController::class, 'index'])->name('index');
    Route::get('examples/{type}', [EventSchemaController::class, 'example'])->name('example');
    Route::get('{file}', [EventSchemaController::class, 'show'])->where('file', '[a-z0-9_.]+\.json')->name('show');
});
