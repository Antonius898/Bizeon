<?php

namespace App\Domain\Workspaces\Policies;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;

class WorkspaceMembershipPolicy
{
    public function updateRole(User $user, WorkspaceMembership $membership, Workspace $workspace): bool
    {
        if ($membership->workspace_id !== $workspace->id || ! $workspace->isActive()) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return false;
        }

        return WorkspaceMembership::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->where('role', WorkspaceRole::Owner->value)
            ->exists();
    }
}
