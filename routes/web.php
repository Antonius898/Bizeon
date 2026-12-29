<?php

use App\Http\Controllers\Workspaces\DashboardEntryController;
use App\Http\Controllers\Workspaces\WorkspaceDashboardController;
use App\Http\Controllers\Workspaces\WorkspaceMembershipRoleController;
use App\Http\Controllers\Workspaces\WorkspaceOnboardingController;
use App\Http\Controllers\Workspaces\WorkspaceSettingsController;
use App\Http\Controllers\Workspaces\WorkspaceSwitchController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardEntryController::class)->name('dashboard');

    Route::get('workspaces/create', [WorkspaceOnboardingController::class, 'create'])
        ->name('workspaces.create');
    Route::post('workspaces', [WorkspaceOnboardingController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('workspaces.store');

    Route::prefix('w/{workspace:slug}')
        ->middleware('workspace.context')
        ->scopeBindings()
        ->group(function () {
            Route::get('dashboard', WorkspaceDashboardController::class)
                ->name('workspace.dashboard');
            Route::post('switch', WorkspaceSwitchController::class)
                ->middleware('throttle:30,1')
                ->name('workspace.switch');
            Route::patch('settings', [WorkspaceSettingsController::class, 'update'])
                ->middleware('throttle:30,1')
                ->name('workspace.settings.update');
            Route::patch('memberships/{membership}/role', [WorkspaceMembershipRoleController::class, 'update'])
                ->whereUuid('membership')
                ->middleware('throttle:30,1')
                ->name('workspace.memberships.role.update');
        });
});

require __DIR__.'/settings.php';
