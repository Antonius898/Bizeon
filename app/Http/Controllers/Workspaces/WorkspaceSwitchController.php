<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Support\WorkspaceContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkspaceSwitchController extends Controller
{
    public function __invoke(Request $request, Workspace $workspace, WorkspaceContext $context): RedirectResponse
    {
        Gate::authorize('switchTo', $workspace);

        $activeWorkspace = $context->workspace();
        $request->session()->put('active_workspace_slug', $activeWorkspace->slug);

        return to_route('workspace.dashboard', [
            'workspace' => $activeWorkspace->slug,
        ])->with('status', "Switched to {$activeWorkspace->name}.");
    }
}
