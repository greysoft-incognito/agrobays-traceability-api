<?php

use App\Http\Controllers\Admin\ConfigurationController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\UsageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkspaceController;
use Illuminate\Support\Facades\Route;

$permissionMiddlewares = 'role:'.implode('|', config('permission-defs.platform_roles', []));

Route::middleware(['auth:sanctum', 'platform', $permissionMiddlewares])->prefix('admin')->group(function () {
    Route::apiResource('users', UserController::class);

    Route::get('commodity-templates', [WorkspaceController::class, 'commodityTemplates'])->name('admin.commodity-templates');
    Route::apiResource('workspaces', WorkspaceController::class)->only(['index', 'store', 'show', 'update'])
        ->names('admin.workspaces')
        ->whereUuid('workspace');
    Route::post('workspaces/{workspace}/profiles', [WorkspaceController::class, 'enableProfile'])->whereUuid('workspace')->name('admin.workspaces.profiles');
    Route::get('usage', [UsageController::class, 'index'])->name('admin.usage');

    Route::apiResource('configurations', ConfigurationController::class)->only(['index', 'show', 'store']);

    // Notifications Templates
    Route::apiResource('configurations/notifications/templates', NotificationTemplateController::class)
        ->except(['store']);
});
