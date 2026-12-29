<?php

namespace App\Domain\Workspaces\Policies;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $this->activeMembershipFor($user, $workspace) !== null;
    }

    public function switchTo(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        $membership = $this->activeMembershipFor($user, $workspace);

        return $membership !== null && $membership->role === WorkspaceRole::Owner;
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $this->update($user, $workspace);
    }

    private function activeMembershipFor(User $user, Workspace $workspace): ?WorkspaceMembership
    {
        if (! $workspace->isActive()) {
            return null;
        }

        return $workspace->memberships()
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }
}
