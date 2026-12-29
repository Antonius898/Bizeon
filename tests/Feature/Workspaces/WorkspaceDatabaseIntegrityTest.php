<?php

use App\Domain\Workspaces\Actions\UpdateWorkspaceMembershipRole;
use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('duplicate membership in the same workspace is rejected by postgresql unique constraint', function () {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();

    WorkspaceMembership::factory()->owner()->for($workspace)->for($user)->create();

    expect(fn () => DB::table('workspace_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => 'staff',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('postgresql check constraints reject invalid roles, statuses, slugs, and currency codes', function () {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();

    expect(fn () => DB::table('workspace_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => 'superadmin',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('workspace_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'role' => 'staff',
        'status' => 'deleted',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('workspaces')->insert([
        'id' => (string) Str::uuid7(),
        'name' => 'Bad Slug Workspace',
        'slug' => 'Invalid_Slug',
        'country_code' => 'US',
        'default_currency' => 'USD',
        'timezone' => 'UTC',
        'locale' => 'en-US',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('workspaces')->insert([
        'id' => (string) Str::uuid7(),
        'name' => 'Bad Currency Workspace',
        'slug' => 'bad-currency',
        'country_code' => 'US',
        'default_currency' => 'usd',
        'timezone' => 'UTC',
        'locale' => 'en-US',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('sole active owner cannot be demoted by self or non-owner via domain action or http', function () {
    $soleOwner = User::factory()->create();
    $secondOwner = User::factory()->create();
    $manager = User::factory()->create();
    $workspace = Workspace::factory()->create(['slug' => 'sole-owner-co']);

    $soleOwnerMembership = WorkspaceMembership::factory()
        ->owner()
        ->for($workspace)
        ->for($soleOwner)
        ->create();

    $secondOwnerMembership = WorkspaceMembership::factory()
        ->owner()
        ->for($workspace)
        ->for($secondOwner)
        ->create();

    WorkspaceMembership::factory()
        ->manager()
        ->for($workspace)
        ->for($manager)
        ->create();

    $action = app(UpdateWorkspaceMembershipRole::class);

    // Owner 1 demotes Owner 2, leaving Owner 1 as the last active owner
    $action->handle($soleOwner, $workspace, $secondOwnerMembership, WorkspaceRole::Manager);

    // Last active owner cannot demote themselves or be demoted by non-owners
    expect(fn () => $action->handle($soleOwner, $workspace, $soleOwnerMembership, WorkspaceRole::Manager))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($secondOwner, $workspace, $soleOwnerMembership, WorkspaceRole::Manager))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($manager, $workspace, $soleOwnerMembership, WorkspaceRole::Staff))
        ->toThrow(AuthorizationException::class);

    $this->actingAs($soleOwner)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $soleOwnerMembership->id,
        ]), ['role' => 'staff'])
        ->assertForbidden();

    expect($soleOwnerMembership->fresh()?->role)->toBe(WorkspaceRole::Owner)
        ->and($soleOwnerMembership->fresh()?->status)->toBe(MembershipStatus::Active);
});

test('audit logs are append-only and reject updates and deletions', function () {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();

    $log = AuditLog::create([
        'workspace_id' => $workspace->id,
        'actor_user_id' => $user->id,
        'action' => 'workspace.created',
        'subject_type' => 'workspace',
        'subject_id' => $workspace->id,
        'metadata' => ['slug' => $workspace->slug],
        'created_at' => now(),
    ]);

    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});
