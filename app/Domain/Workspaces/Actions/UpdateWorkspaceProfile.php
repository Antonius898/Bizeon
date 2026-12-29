<?php

namespace App\Domain\Workspaces\Actions;

use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class UpdateWorkspaceProfile
{
    /**
     * Update non-financial workspace profile fields and record an audit log entry.
     *
     * @param  array{
     *     name: string,
     *     business_type?: string|null,
     *     country_code: string,
     *     timezone: string,
     *     locale: string,
     * }  $input
     */
    public function handle(User $actor, Workspace $workspace, array $input, ?string $ipAddress = null): Workspace
    {
        return DB::transaction(function () use ($actor, $workspace, $input, $ipAddress): Workspace {
            // Lock the parent workspace row first to match the lock order used in
            // UpdateWorkspaceMembershipRole and prevent authorization races.
            $lockedWorkspace = Workspace::query()
                ->where('id', $workspace->id)
                ->lockForUpdate()
                ->first();

            if ($lockedWorkspace === null || ! $lockedWorkspace->isActive()) {
                throw new AuthorizationException('This workspace is not active.');
            }

            $actorMembership = WorkspaceMembership::query()
                ->where('workspace_id', $lockedWorkspace->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if ($actorMembership === null
                || ! $actorMembership->isActive()
                || ! $actorMembership->isOwner()) {
                throw new AuthorizationException('Only active workspace owners can update workspace details.');
            }

            $lockedWorkspace->fill([
                'name' => trim($input['name']),
                'business_type' => isset($input['business_type']) && trim($input['business_type']) !== ''
                    ? trim($input['business_type'])
                    : null,
                'country_code' => strtoupper(trim($input['country_code'])),
                'timezone' => trim($input['timezone']),
                'locale' => trim($input['locale']),
            ]);

            $changedFields = array_keys($lockedWorkspace->getDirty());
            $lockedWorkspace->save();

            if ($changedFields !== []) {
                AuditLog::create([
                    'workspace_id' => $lockedWorkspace->id,
                    'actor_user_id' => $actor->id,
                    'action' => 'workspace.profile_updated',
                    'subject_type' => 'workspace',
                    'subject_id' => $lockedWorkspace->id,
                    'metadata' => [
                        'changed_fields' => $changedFields,
                    ],
                    'ip_address' => $ipAddress,
                    'created_at' => now(),
                ]);
            }

            return $lockedWorkspace->refresh();
        });
    }
}
