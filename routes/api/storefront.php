<?php

use App\Http\Controllers\Storefront\PublicCrateController;
use App\Http\Controllers\Templates\PublicTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('public/crates/{code}', [PublicCrateController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('public.crates.show');

Route::get('public/templates/{template}', [PublicTemplateController::class, 'show'])
    ->where('template', '[a-z_]+')
    ->middleware('throttle:120,1')
    ->name('public.templates.show');
