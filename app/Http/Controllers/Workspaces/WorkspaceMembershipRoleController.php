<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Actions\UpdateWorkspaceMembershipRole;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Domain\Workspaces\Support\WorkspaceContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\UpdateWorkspaceMembershipRoleRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class WorkspaceMembershipRoleController extends Controller
{
    public function update(
        UpdateWorkspaceMembershipRoleRequest $request,
        Workspace $workspace,
        WorkspaceMembership $membership,
        WorkspaceContext $context,
        UpdateWorkspaceMembershipRole $updateRole,
    ): RedirectResponse {
        $activeWorkspace = $context->workspace();

        abort_if(
            $workspace->id !== $activeWorkspace->id || $membership->workspace_id !== $activeWorkspace->id,
            404,
        );

        Gate::authorize('updateRole', [$membership, $activeWorkspace]);

        /** @var User $actor */
        $actor = $request->user();

        $roleValue = $request->string('role')->toString();

        $updateRole->handle(
            actor: $actor,
            workspace: $activeWorkspace,
            targetMembership: $membership,
            newRole: WorkspaceRole::from($roleValue),
            ipAddress: $request->ip(),
        );

        return to_route('workspace.dashboard', [
            'workspace' => $activeWorkspace->slug,
        ])->with('status', 'Member role updated.');
    }
}
