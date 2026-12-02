<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\PhoneLoginController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailPhoneController;
use Illuminate\Support\Facades\Route;

Route::get('auth/register/status', [RegisteredUserController::class, 'status'])
    ->name('register.status');

Route::middleware('guest')->prefix('auth')->group(function () {
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware(['throttle:auth-attempts'])
        ->name('register');

    Route::get('invites/{code}', [RegisteredUserController::class, 'invite'])
        ->middleware(['throttle:auth-attempts'])
        ->name('register.invite');

    Route::get('register/preflight/{token}', [RegisteredUserController::class, 'preflight'])
        ->name('register.preflight');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->name('login');

    Route::post('otp/request', [PhoneLoginController::class, 'request'])
        ->middleware(['throttle:code-requests'])
        ->name('auth.otp.request');

    Route::post('otp/verify', [PhoneLoginController::class, 'verify'])
        ->middleware(['throttle:6,1'])
        ->name('auth.otp.verify');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware(['throttle:code-requests'])
        ->name('password.email');

    Route::post('reset-password/check-code', [NewPasswordController::class, 'check'])
        ->middleware(['throttle:auth-attempts'])
        ->name('password.code.check');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware(['throttle:auth-attempts'])
        ->name('password.update');
});

Route::middleware('auth:sanctum')->prefix('verify')->group(function () {
    Route::post('with-code/{type?}', [VerifyEmailPhoneController::class, 'store'])
        ->middleware(['throttle:code-requests'])
        ->name('verification.store');

    Route::put('with-code/{type?}', [VerifyEmailPhoneController::class, 'update'])
        ->middleware(['throttle:6,1'])
        ->name('verification.update');

    Route::get('with-code/{type?}', [VerifyEmailPhoneController::class, 'show'])
        ->name('verification.show');
});

Route::middleware(['auth:sanctum', 'tenant'])->get('auth/me', [AuthenticatedSessionController::class, 'me'])
    ->name('auth.me');

Route::middleware('auth:sanctum')->post('auth/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->name('auth.logout');

Route::middleware('auth:sanctum')->prefix('account')->group(function () {
    Route::get('devices', [AuthenticatedSessionController::class, 'getTokens'])
        ->name('authenticated.devices');

    Route::post('devices/logout', [AuthenticatedSessionController::class, 'destroyTokens'])
        ->name('devices.logout');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});

// Route::post('broadcasting/auth', [AuthenticatedSessionController::class, 'broadcastingAuth'])
//     ->middleware('auth:sanctum')
//     ->name('broadcasting.auth');
