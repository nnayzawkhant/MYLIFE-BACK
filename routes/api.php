<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Calendar\CalendarController;
use App\Http\Controllers\Api\V1\Calendar\EventController;
use App\Http\Controllers\Api\V1\Categories\CategoryController;
use App\Http\Controllers\Api\V1\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Finance\TransactionController;
use App\Http\Controllers\Api\V1\Finance\WalletController;
use App\Http\Controllers\Api\V1\Memories\MemoryController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PreferenceController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Sync\SyncController;
use App\Http\Controllers\Api\V1\Tags\TagController;
use App\Http\Controllers\Api\V1\Tasks\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/forgot-password', [PasswordResetController::class, 'forgot'])
        ->middleware('throttle:5,1');
    Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('sync/changes', [SyncController::class, 'changes']);
        Route::get('memories', [MemoryController::class, 'index']);
        Route::post('memories', [MemoryController::class, 'store']);
        Route::get('memories/{uuid}', [MemoryController::class, 'show']);
        Route::put('memories/{uuid}', [MemoryController::class, 'update']);
        Route::delete('memories/{uuid}', [MemoryController::class, 'destroy']);
        Route::post('memories/{uuid}/attachments', [MemoryController::class, 'storeAttachment']);
        Route::delete('memories/{uuid}/attachments/{attachmentUuid}', [MemoryController::class, 'destroyAttachment']);
        Route::get('memory-attachments/{uuid}/download', [MemoryController::class, 'downloadAttachment'])
            ->name('memory-attachments.download');

        Route::get('wallets', [WalletController::class, 'index']);
        Route::post('wallets', [WalletController::class, 'store']);
        Route::put('wallets/{uuid}', [WalletController::class, 'update']);
        Route::delete('wallets/{uuid}', [WalletController::class, 'destroy']);

        Route::get('transactions/summary', [TransactionController::class, 'summary']);
        Route::get('transactions', [TransactionController::class, 'index']);
        Route::post('transactions', [TransactionController::class, 'store']);
        Route::get('transactions/{uuid}', [TransactionController::class, 'show']);
        Route::put('transactions/{uuid}', [TransactionController::class, 'update']);
        Route::delete('transactions/{uuid}', [TransactionController::class, 'destroy']);
        Route::post('transactions/{uuid}/attachments', [TransactionController::class, 'storeReceipt']);
        Route::delete(
            'transactions/{uuid}/attachments/{attachmentUuid}',
            [TransactionController::class, 'destroyReceipt'],
        );

        Route::get('calendar', [CalendarController::class, 'overview']);
        Route::get('calendar/day', [CalendarController::class, 'day']);
        Route::get('calendar/week', [CalendarController::class, 'week']);
        Route::get('calendar/month', [CalendarController::class, 'month']);
        Route::get('calendar/agenda', [CalendarController::class, 'agenda']);
        Route::get('calendar/summary', [CalendarController::class, 'summary']);

        Route::get('events/upcoming', [EventController::class, 'upcoming']);
        Route::get('events/search', [EventController::class, 'index']);
        Route::get('events', [EventController::class, 'index']);
        Route::post('events', [EventController::class, 'store']);
        Route::get('events/{uuid}/conflicts', [EventController::class, 'conflicts']);
        Route::get('events/{uuid}', [EventController::class, 'show']);
        Route::put('events/{uuid}', [EventController::class, 'update']);
        Route::delete('events/{uuid}', [EventController::class, 'destroy']);

        Route::get('tasks', [TaskController::class, 'index']);
        Route::get('tasks/summary', [TaskController::class, 'summary']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::post('tasks/reorder', [TaskController::class, 'reorder']);
        Route::get('tasks/{uuid}', [TaskController::class, 'show']);
        Route::put('tasks/{uuid}', [TaskController::class, 'update']);
        Route::delete('tasks/{uuid}', [TaskController::class, 'destroy']);
        Route::patch('tasks/{uuid}/status', [TaskController::class, 'status']);
        Route::post('tasks/{uuid}/complete', [TaskController::class, 'complete']);
        Route::post('tasks/{uuid}/reopen', [TaskController::class, 'reopen']);
        Route::patch('tasks/{uuid}/pin', [TaskController::class, 'pin']);
        Route::get('tasks/{uuid}/subtasks', [TaskController::class, 'subtasks']);
        Route::post('tasks/{uuid}/subtasks', [TaskController::class, 'storeSubtask']);
        Route::put('tasks/{uuid}/subtasks/{subtaskUuid}', [TaskController::class, 'updateSubtask']);
        Route::delete('tasks/{uuid}/subtasks/{subtaskUuid}', [TaskController::class, 'destroySubtask']);

        Route::get('categories', [CategoryController::class, 'index']);
        Route::post('categories', [CategoryController::class, 'store']);
        Route::post('categories/reorder', [CategoryController::class, 'reorder']);
        Route::get('categories/{uuid}', [CategoryController::class, 'show']);
        Route::put('categories/{uuid}', [CategoryController::class, 'update']);
        Route::delete('categories/{uuid}', [CategoryController::class, 'destroy']);
        Route::patch('categories/{uuid}/status', [CategoryController::class, 'status']);

        Route::get('tags', [TagController::class, 'index']);
        Route::post('tags', [TagController::class, 'store']);
        Route::get('tags/{uuid}', [TagController::class, 'show']);
        Route::put('tags/{uuid}', [TagController::class, 'update']);
        Route::delete('tags/{uuid}', [TagController::class, 'destroy']);
        Route::get('tag-assignments/{recordType}/{recordUuid}', [TagController::class, 'assignments']);
        Route::put('tag-assignments/{recordType}/{recordUuid}', [TagController::class, 'assign']);
        Route::delete('tag-assignments/{recordType}/{recordUuid}/{tagUuid}', [TagController::class, 'removeAssignment']);

        Route::get('dashboard', [DashboardController::class, 'show']);
        Route::get('dashboard/summary', [DashboardController::class, 'summary']);
        Route::get('dashboard/today', [DashboardController::class, 'today']);
        Route::get('dashboard/upcoming', [DashboardController::class, 'upcoming']);
        Route::get('dashboard/finance', [DashboardController::class, 'finance']);
        Route::get('dashboard/goals', [DashboardController::class, 'goals']);
        Route::get('dashboard/habits', [DashboardController::class, 'habits']);
        Route::get('dashboard/activities', [DashboardController::class, 'activities']);
        Route::get('dashboard/analytics', [DashboardController::class, 'analytics']);

        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('auth/change-password', [ProfileController::class, 'changePassword']);

        Route::get('preferences', [PreferenceController::class, 'show']);
        Route::put('preferences', [PreferenceController::class, 'update']);

        Route::get('profile', [ProfileController::class, 'show']);
        Route::put('profile', [ProfileController::class, 'update']);
        Route::get('profile/account', [ProfileController::class, 'account']);
        Route::get('profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
        Route::post('profile/photo', [ProfileController::class, 'uploadPhoto']);
        Route::delete('profile/photo', [ProfileController::class, 'removePhoto']);
        Route::put('profile/password', [ProfileController::class, 'changePassword']);
    });
});
