<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Workspace\AccessLogController;
use App\Http\Controllers\Workspace\DashboardController;
use App\Http\Controllers\Workspace\MemberController;
use App\Http\Controllers\Workspace\UsageController;
use App\Http\Controllers\Workspace\WorkspaceController;
use Illuminate\Support\Facades\Route;

$managers = 'role:'.collect(AccessLevel::registryManagers())->pluck('value')->implode('|');

Route::get('dashboard', [DashboardController::class, 'show'])->middleware(['auth:sanctum', 'tenant'])->name('dashboard');

Route::middleware(['auth:sanctum', 'tenant', $managers])->group(function () {
    Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace.show');
    Route::get('members', [MemberController::class, 'index'])->name('members.index');
    Route::get('access-logs', [AccessLogController::class, 'index'])->name('access-logs.index');

    Route::middleware('role:'.AccessLevel::CLIENT_ADMIN->value)->group(function () {
        Route::patch('workspace', [WorkspaceController::class, 'update'])->name('workspace.update');
        Route::get('usage', [UsageController::class, 'index'])->name('usage.index');
        Route::post('members', [MemberController::class, 'store'])->name('members.store');
        Route::patch('members/{user}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{user}', [MemberController::class, 'destroy'])->name('members.destroy');
    });
});
