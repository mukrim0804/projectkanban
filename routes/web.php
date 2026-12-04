<?php

use App\Http\Controllers\BoardController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\MoveIssueController;
use Illuminate\Support\Facades\Route;

// Inertia Page (Zero-Spinner Initial Hydration)
Route::get('/', [BoardController::class, 'index'])->name('kanban.home');
Route::get('/kanban', [BoardController::class, 'index'])->name('kanban.index');

// Cross-Subdomain Bilingual Switcher
Route::get('/lang/{locale}', [BoardController::class, 'switchLocale'])
    ->whereIn('locale', ['id', 'en'])
    ->name('lang.switch');

// Hybrid JSON Sync Endpoints (same-origin CSRF + Session Sandbox)
Route::prefix('kanban')->name('kanban.')->group(function (): void {
    Route::post('/issues', [IssueController::class, 'store'])
        ->middleware('throttle:kanban-write')
        ->name('issues.store');

    Route::patch('/issues/{issue}/move', MoveIssueController::class)
        ->middleware('throttle:kanban-move')
        ->name('issues.move');

    Route::patch('/issues/{issue}', [IssueController::class, 'update'])
        ->middleware('throttle:kanban-write')
        ->name('issues.update');

    Route::delete('/issues/{issue}', [IssueController::class, 'destroy'])
        ->middleware('throttle:kanban-write')
        ->name('issues.destroy');

    Route::post('/reset', [BoardController::class, 'reset'])
        ->middleware('throttle:kanban-reset')
        ->name('reset');
});
