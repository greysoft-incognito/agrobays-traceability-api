<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Registry\ActorController;
use App\Http\Controllers\Registry\CommodityController;
use App\Http\Controllers\Registry\OriginController;
use App\Http\Controllers\Registry\SiteController;
use Illuminate\Support\Facades\Route;

$managers = 'role:'.collect(AccessLevel::registryManagers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () use ($managers) {
    Route::get('actors/summary', [ActorController::class, 'summary'])->name('actors.summary');
    Route::apiResource('actors', ActorController::class)->only(['index', 'show']);
    Route::apiResource('sites', SiteController::class)->only(['index']);
    Route::apiResource('origins', OriginController::class)->only(['index', 'show']);
    Route::get('commodities', [CommodityController::class, 'index'])->name('commodities.index');

    Route::middleware($managers)->group(function () {
        Route::apiResource('actors', ActorController::class)->only(['store', 'update']);
        Route::apiResource('sites', SiteController::class)->only(['store']);
        Route::apiResource('origins', OriginController::class)->only(['store']);
    });
});
