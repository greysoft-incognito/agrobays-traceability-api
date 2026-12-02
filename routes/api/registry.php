<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Registry\ActorController;
use App\Http\Controllers\Registry\CommodityController;
use App\Http\Controllers\Registry\DictionaryController;
use App\Http\Controllers\Registry\FactController;
use App\Http\Controllers\Registry\OriginController;
use App\Http\Controllers\Registry\SiteController;
use Illuminate\Support\Facades\Route;

$managers = 'role:'.collect(AccessLevel::registryManagers())->pluck('value')->implode('|');
$capturers = 'role:'.collect(AccessLevel::capturers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () use ($managers, $capturers) {
    Route::get('actors/summary', [ActorController::class, 'summary'])->name('actors.summary');
    Route::apiResource('actors', ActorController::class)->only(['index', 'show']);
    Route::apiResource('sites', SiteController::class)->only(['index']);
    Route::apiResource('origins', OriginController::class)->only(['index', 'show']);
    Route::get('commodities', [CommodityController::class, 'index'])->name('commodities.index');
    Route::get('data-dictionary', [DictionaryController::class, 'index'])->name('data-dictionary.index');
    Route::get('facts', [FactController::class, 'index'])->name('facts.index');
    Route::post('facts', [FactController::class, 'store'])->middleware($capturers)->name('facts.store');

    Route::middleware($managers)->group(function () {
        Route::apiResource('actors', ActorController::class)->only(['store', 'update']);
        Route::apiResource('sites', SiteController::class)->only(['store']);
        Route::apiResource('origins', OriginController::class)->only(['store']);
        Route::post('data-dictionary', [DictionaryController::class, 'store'])->name('data-dictionary.store');
        Route::patch('data-dictionary/{dictionaryKey:key}', [DictionaryController::class, 'update'])->where('dictionaryKey', '[a-z][a-z0-9_.]{1,63}')->name('data-dictionary.update');
        Route::post('commodities', [CommodityController::class, 'store'])->name('commodities.store');
        Route::patch('commodities/{commodity:key}', [CommodityController::class, 'update'])->where('commodity', '[a-z][a-z0-9_-]{0,31}')->name('commodities.update');
    });
});
