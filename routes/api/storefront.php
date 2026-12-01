<?php

use App\Http\Controllers\Storefront\PublicCrateController;
use Illuminate\Support\Facades\Route;

Route::get('public/crates/{code}', [PublicCrateController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.crates.show');
