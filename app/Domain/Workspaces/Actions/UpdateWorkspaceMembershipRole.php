<?php

namespace App\Domain\Workspaces\Actions;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateWorkspaceMembershipRole
{
    public function handle(
        User $actor,
        Workspace $workspace,
        WorkspaceMembership $targetMembership,
        WorkspaceRole $newRole,
        ?string $ipAddress = null,
    ): WorkspaceMembership {
        return DB::transaction(function () use ($actor, $workspace, $targetMembership, $newRole, $ipAddress): WorkspaceMembership {
            // Lock the parent workspace first so all membership role transitions
            // within a tenant serialize deterministically without deadlocks.
            $lockedWorkspace = Workspace::query()
                ->where('id', $workspace->id)
                ->lockForUpdate()
                ->first();

            if ($lockedWorkspace === null || ! $lockedWorkspace->isActive()) {
                throw new AuthorizationException('This workspace is not active.');
            }

            // Re-verify inside the transaction that the actor still holds an
            // active owner membership after concurrent updates settle.
            $actorMembership = WorkspaceMembership::query()
                ->where('workspace_id', $lockedWorkspace->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if ($actorMembership === null
                || ! $actorMembership->isActive()
                || ! $actorMembership->isOwner()) {
                throw new AuthorizationException('Only active workspace owners can update membership roles.');
            }

            $membership = WorkspaceMembership::query()
                ->where('id', $targetMembership->id)
                ->where('workspace_id', $lockedWorkspace->id)
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                throw new ModelNotFoundException('Workspace membership was not found in the active workspace.');
            }

            if ($membership->user_id === $actor->id) {
                throw new AuthorizationException('Users cannot modify their own workspace membership role.');
            }

            if (! $membership->isActive()) {
                throw ValidationException::withMessages([
                    'membership' => 'Only active workspace memberships can have their role updated.',
                ]);
            }

            $previousRole = $membership->role;

            if ($previousRole === WorkspaceRole::Owner && $newRole !== WorkspaceRole::Owner) {
                $activeOwnerIds = WorkspaceMembership::query()
                    ->where('workspace_id', $lockedWorkspace->id)
                    ->where('role', WorkspaceRole::Owner->value)
                    ->where('status', MembershipStatus::Active->value)
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all();

                if (count($activeOwnerIds) <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'A workspace must retain at least one active owner.',
                    ]);
                }
            }

            if ($previousRole !== $newRole) {
                $membership->role = $newRole;
                $membership->save();

                AuditLog::create([
                    'workspace_id' => $lockedWorkspace->id,
                    'actor_user_id' => $actor->id,
                    'action' => 'workspace_membership.role_updated',
                    'subject_type' => 'workspace_membership',
                    'subject_id' => $membership->id,
                    'metadata' => [
                        'target_user_id' => $membership->user_id,
                        'previous_role' => $previousRole->value,
                        'new_role' => $newRole->value,
                    ],
                    'ip_address' => $ipAddress,
                    'created_at' => now(),
                ]);
            }

            return $membership->refresh();
        });
    }
}
