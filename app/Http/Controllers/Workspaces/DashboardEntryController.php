<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Models\Workspace;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardEntryController extends Controller
{
    public function __invoke(Request $request): RedirectResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        $preferredSlug = $request->session()->get('active_workspace_slug');
        $activeWorkspace = null;

        if (is_string($preferredSlug) && $preferredSlug !== '') {
            /** @var Workspace|null $activeWorkspace */
            $activeWorkspace = $user->activeWorkspaces()
                ->where('workspaces.slug', $preferredSlug)
                ->first();
        }

        if ($activeWorkspace === null) {
            /** @var Workspace|null $activeWorkspace */
            $activeWorkspace = $user->activeWorkspaces()
                ->orderBy('workspaces.name')
                ->first();
        }

        if ($activeWorkspace !== null) {
            $request->session()->put('active_workspace_slug', $activeWorkspace->slug);

            return to_route('workspace.dashboard', [
                'workspace' => $activeWorkspace->slug,
            ]);
        }

        $request->session()->forget('active_workspace_slug');

        return Inertia::render('dashboard');
    }
}
