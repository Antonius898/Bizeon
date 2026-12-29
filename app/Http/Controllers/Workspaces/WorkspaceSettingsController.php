<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Actions\UpdateWorkspaceProfile;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Support\WorkspaceContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\UpdateWorkspaceProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class WorkspaceSettingsController extends Controller
{
    public function update(
        UpdateWorkspaceProfileRequest $request,
        Workspace $workspace,
        WorkspaceContext $context,
        UpdateWorkspaceProfile $updateWorkspaceProfile,
    ): RedirectResponse {
        Gate::authorize('update', $workspace);

        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     name: string,
         *     business_type?: string|null,
         *     country_code: string,
         *     timezone: string,
         *     locale: string,
         * } $validated
         */
        $validated = $request->validated();

        $updated = $updateWorkspaceProfile->handle(
            actor: $user,
            workspace: $context->workspace(),
            input: $validated,
            ipAddress: $request->ip(),
        );

        return to_route('workspace.dashboard', [
            'workspace' => $updated->slug,
        ])->with('status', 'Workspace details updated.');
    }
}
