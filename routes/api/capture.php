<?php

use App\Core\Tenancy\Enums\AccessLevel;
use App\Http\Controllers\Capture\AttachmentController;
use Illuminate\Support\Facades\Route;

$capturers = 'role:'.collect(AccessLevel::capturers())->pluck('value')->implode('|');

Route::middleware(['auth:sanctum', 'tenant'])->group(function () use ($capturers) {
    Route::post('attachments', [AttachmentController::class, 'store'])->middleware($capturers)->name('attachments.store');
    Route::get('attachments', [AttachmentController::class, 'index'])->name('attachments.index');
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->whereUuid('attachment')->name('attachments.show');
    Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->whereUuid('attachment')->name('attachments.download');
});
