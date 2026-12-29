<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Support\WorkspaceContext;
use App\Domain\Workspaces\Support\WorkspaceOptions;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceDashboardController extends Controller
{
    public function __invoke(Request $request, Workspace $workspace, WorkspaceContext $context): Response
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();

        $activeWorkspace = $context->workspace();
        $request->session()->put('active_workspace_slug', $activeWorkspace->slug);

        return Inertia::render('workspaces/dashboard', [
            'memberCount' => $activeWorkspace->activeMemberships()->count(),
            'settingsOptions' => $user->can('update', $activeWorkspace)
                ? fn (): array => [
                    'businessTypes' => WorkspaceOptions::businessTypes(),
                    'countries' => WorkspaceOptions::countryOptions(),
                    'timezones' => WorkspaceOptions::timezoneOptions(),
                    'locales' => WorkspaceOptions::localeOptions(),
                ]
                : null,
        ]);
    }
}
