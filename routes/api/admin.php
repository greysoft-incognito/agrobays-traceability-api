<?php

use App\Http\Controllers\Admin\ConfigurationController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\SignupInviteController;
use App\Http\Controllers\Admin\UsageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkspaceController;
use App\Http\Controllers\Templates\ContentTemplateController;
use Illuminate\Support\Facades\Route;

$permissionMiddlewares = 'role:'.implode('|', config('permission-defs.platform_roles', []));

Route::middleware(['auth:sanctum', 'platform', $permissionMiddlewares])->prefix('admin')->group(function () {
    Route::apiResource('users', UserController::class);

    Route::controller(SignupInviteController::class)->prefix('invites')->name('admin.invites.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('emails', 'storeEmails')->name('emails');
        Route::post('codes', 'storeCodes')->name('codes');
        Route::post('revoke', 'revoke')->name('revoke');
        Route::post('{invite}/resend', 'resend')->whereNumber('invite')->name('resend');
    });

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

    Route::controller(ContentTemplateController::class)->prefix('templates')->name('admin.templates.')->where(['template' => '[a-z_]+', 'field' => '[a-z_]+'])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{template}', 'show')->name('show');
        Route::patch('{template}', 'update')->name('update');
        Route::delete('{template}', 'destroy')->name('destroy');
        Route::get('{template}/images/{field}', 'showImage')->name('images.show');
        Route::post('{template}/images/{field}', 'storeImage')->name('images.store');
        Route::delete('{template}/images/{field}', 'destroyImage')->name('images.destroy');
    });
});
