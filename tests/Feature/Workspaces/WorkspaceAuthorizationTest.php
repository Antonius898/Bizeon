<?php

use App\Domain\Workspaces\Actions\UpdateWorkspaceMembershipRole;
use App\Domain\Workspaces\Actions\UpdateWorkspaceProfile;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

test('owners can update workspace profile while managers and staff are forbidden', function () {
    $owner = User::factory()->create();
    $manager = User::factory()->create();
    $staff = User::factory()->create();

    $workspace = Workspace::factory()->create([
        'name' => 'Original Co',
        'slug' => 'original-co',
        'country_code' => 'US',
        'timezone' => 'UTC',
        'locale' => 'en-US',
    ]);

    WorkspaceMembership::factory()->owner()->for($workspace)->for($owner)->create();
    WorkspaceMembership::factory()->manager()->for($workspace)->for($manager)->create();
    WorkspaceMembership::factory()->staff()->for($workspace)->for($staff)->create();

    $payload = [
        'name' => 'Updated Co',
        'business_type' => 'wholesale',
        'country_code' => 'SG',
        'timezone' => 'Asia/Singapore',
        'locale' => 'en-SG',
    ];

    $this->actingAs($staff)
        ->get(route('workspace.dashboard', ['workspace' => $workspace->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeWorkspace.can.updateSettings', false)
            ->where('settingsOptions', null)
        );

    $this->actingAs($staff)
        ->patch(route('workspace.settings.update', ['workspace' => $workspace->slug]), $payload)
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('workspace.settings.update', ['workspace' => $workspace->slug]), $payload)
        ->assertForbidden();

    $this->actingAs($owner)
        ->patch(route('workspace.settings.update', ['workspace' => $workspace->slug]), $payload)
        ->assertRedirect(route('workspace.dashboard', ['workspace' => $workspace->slug]));

    $workspace->refresh();
    expect($workspace->name)->toBe('Updated Co')
        ->and($workspace->business_type)->toBe('wholesale')
        ->and($workspace->country_code)->toBe('SG')
        ->and($workspace->timezone)->toBe('Asia/Singapore')
        ->and($workspace->locale)->toBe('en-SG');

    expect(AuditLog::query()
        ->where('workspace_id', $workspace->id)
        ->where('action', 'workspace.profile_updated')
        ->exists())->toBeTrue();
});

test('users cannot escalate or modify their own membership role', function () {
    $owner = User::factory()->create();
    $manager = User::factory()->create();
    $staff = User::factory()->create();

    $workspace = Workspace::factory()->create(['slug' => 'role-guard-co']);

    $ownerMembership = WorkspaceMembership::factory()->owner()->for($workspace)->for($owner)->create();
    $managerMembership = WorkspaceMembership::factory()->manager()->for($workspace)->for($manager)->create();
    $staffMembership = WorkspaceMembership::factory()->staff()->for($workspace)->for($staff)->create();

    $this->actingAs($staff)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $staffMembership->id,
        ]), ['role' => 'owner'])
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $managerMembership->id,
        ]), ['role' => 'owner'])
        ->assertForbidden();

    $this->actingAs($owner)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $ownerMembership->id,
        ]), ['role' => 'staff'])
        ->assertForbidden();

    expect($staffMembership->fresh()?->role)->toBe(WorkspaceRole::Staff)
        ->and($managerMembership->fresh()?->role)->toBe(WorkspaceRole::Manager)
        ->and($ownerMembership->fresh()?->role)->toBe(WorkspaceRole::Owner);
});

test('only workspace owner can update another members role within the same workspace', function () {
    $ownerA = User::factory()->create();
    $managerA = User::factory()->create();
    $staffA = User::factory()->create();
    $ownerB = User::factory()->create();

    $workspaceA = Workspace::factory()->create(['slug' => 'workspace-a']);
    $workspaceB = Workspace::factory()->create(['slug' => 'workspace-b']);

    WorkspaceMembership::factory()->owner()->for($workspaceA)->for($ownerA)->create();
    WorkspaceMembership::factory()->manager()->for($workspaceA)->for($managerA)->create();
    $staffMembershipA = WorkspaceMembership::factory()->staff()->for($workspaceA)->for($staffA)->create();

    WorkspaceMembership::factory()->owner()->for($workspaceB)->for($ownerB)->create();
    $staffMembershipB = WorkspaceMembership::factory()->staff()->create(['workspace_id' => $workspaceB->id]);

    // Manager in Workspace A cannot promote Staff A
    $this->actingAs($managerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $staffMembershipA->id,
        ]), ['role' => 'manager'])
        ->assertForbidden();

    // Owner of Workspace B cannot access Workspace A route (404)
    $this->actingAs($ownerB)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $staffMembershipA->id,
        ]), ['role' => 'manager'])
        ->assertNotFound();

    // Owner of Workspace A cannot target Membership belonging to Workspace B via URL manipulation (404)
    $this->actingAs($ownerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $staffMembershipB->id,
        ]), ['role' => 'owner'])
        ->assertNotFound();

    // Owner of Workspace A can update Staff A to Manager
    $this->actingAs($ownerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $staffMembershipA->id,
        ]), ['role' => 'manager'])
        ->assertRedirect(route('workspace.dashboard', ['workspace' => $workspaceA->slug]));

    expect($staffMembershipA->fresh()?->role)->toBe(WorkspaceRole::Manager);

    $audit = AuditLog::query()
        ->where('workspace_id', $workspaceA->id)
        ->where('action', 'workspace_membership.role_updated')
        ->firstOrFail();

    expect($audit->subject_id)->toBe($staffMembershipA->id)
        ->and($audit->metadata)->toMatchArray([
            'target_user_id' => $staffA->id,
            'previous_role' => 'staff',
            'new_role' => 'manager',
        ]);
});

test('cross-tenant membership uuid with invalid payload returns 404 before validation and unauthorized actors receive 403 before 422', function () {
    $ownerA = User::factory()->create();
    $managerA = User::factory()->create();
    $staffA = User::factory()->create();
    $ownerB = User::factory()->create();

    $workspaceA = Workspace::factory()->create(['slug' => 'alpha-auth']);
    $workspaceB = Workspace::factory()->create(['slug' => 'beta-auth']);

    $ownerMembershipA = WorkspaceMembership::factory()->owner()->for($workspaceA)->for($ownerA)->create();
    $managerMembershipA = WorkspaceMembership::factory()->manager()->for($workspaceA)->for($managerA)->create();
    $staffMembershipA = WorkspaceMembership::factory()->staff()->for($workspaceA)->for($staffA)->create();

    WorkspaceMembership::factory()->owner()->for($workspaceB)->for($ownerB)->create();
    $membershipB = WorkspaceMembership::factory()->staff()->for($workspaceB)->create();

    // Cross-tenant membership ID with invalid payload must return 404 (not 422 existence oracle)
    $this->actingAs($ownerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $membershipB->id,
        ]), ['role' => 'not-a-role'])
        ->assertNotFound();

    // Nonexistent UUID also returns 404 identically
    $this->actingAs($ownerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => '01900000-0000-7000-8000-000000000000',
        ]), ['role' => 'not-a-role'])
        ->assertNotFound();

    // Unauthorized staff/manager/self sending invalid payloads must be rejected with 403 before 422 validation
    $this->actingAs($staffA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $managerMembershipA->id,
        ]), ['role' => 'not-a-role'])
        ->assertForbidden();

    $this->actingAs($managerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $staffMembershipA->id,
        ]), ['role' => 'not-a-role'])
        ->assertForbidden();

    $this->actingAs($ownerA)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspaceA->slug,
            'membership' => $ownerMembershipA->id,
        ]), ['role' => 'not-a-role'])
        ->assertForbidden();
});

test('direct invocation of role update action enforces active owner authorization', function () {
    $owner1 = User::factory()->create();
    $owner2 = User::factory()->create();
    $manager = User::factory()->create();
    $staff = User::factory()->create();
    $outsider = User::factory()->create();

    $workspace = Workspace::factory()->create();
    WorkspaceMembership::factory()->owner()->for($workspace)->for($owner1)->create();
    $owner2Membership = WorkspaceMembership::factory()->owner()->for($workspace)->for($owner2)->create();
    WorkspaceMembership::factory()->manager()->for($workspace)->for($manager)->create();
    $staffMembership = WorkspaceMembership::factory()->staff()->for($workspace)->for($staff)->create();

    $action = app(UpdateWorkspaceMembershipRole::class);

    // Even when 2+ active owners exist, non-owners cannot invoke the domain action directly
    expect(fn () => $action->handle($manager, $workspace, $staffMembership, WorkspaceRole::Manager))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($staff, $workspace, $owner2Membership, WorkspaceRole::Staff))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($outsider, $workspace, $staffMembership, WorkspaceRole::Owner))
        ->toThrow(AuthorizationException::class);

    expect($staffMembership->fresh()?->role)->toBe(WorkspaceRole::Staff)
        ->and($owner2Membership->fresh()?->role)->toBe(WorkspaceRole::Owner);
});

test('invited and suspended membership role updates are rejected', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['slug' => 'eligible-status-co']);

    WorkspaceMembership::factory()->owner()->for($workspace)->for($owner)->create();
    $invitedMembership = WorkspaceMembership::factory()->staff()->invited()->for($workspace)->create();
    $suspendedMembership = WorkspaceMembership::factory()->manager()->suspended()->for($workspace)->create();

    $this->actingAs($owner)
        ->from(route('workspace.dashboard', ['workspace' => $workspace->slug]))
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $invitedMembership->id,
        ]), ['role' => 'manager'])
        ->assertSessionHasErrors('membership');

    $this->actingAs($owner)
        ->from(route('workspace.dashboard', ['workspace' => $workspace->slug]))
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $workspace->slug,
            'membership' => $suspendedMembership->id,
        ]), ['role' => 'staff'])
        ->assertSessionHasErrors('membership');

    expect(fn () => app(UpdateWorkspaceMembershipRole::class)->handle(
        $owner,
        $workspace,
        $invitedMembership,
        WorkspaceRole::Manager,
    ))->toThrow(ValidationException::class);

    expect($invitedMembership->fresh()?->role)->toBe(WorkspaceRole::Staff)
        ->and($suspendedMembership->fresh()?->role)->toBe(WorkspaceRole::Manager);
});

test('workspace settings update cannot alter immutable default_currency or slug', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'name' => 'Fixed Currency Store',
        'slug' => 'fixed-currency-store',
        'default_currency' => 'USD',
    ]);
    WorkspaceMembership::factory()->owner()->for($workspace)->for($owner)->create();

    $this->actingAs($owner)
        ->patch(route('workspace.settings.update', ['workspace' => $workspace->slug]), [
            'name' => 'Renamed Currency Store',
            'slug' => 'hijacked-slug',
            'default_currency' => 'EUR',
            'country_code' => 'GB',
            'timezone' => 'Europe/London',
            'locale' => 'en-GB',
        ])
        ->assertRedirect(route('workspace.dashboard', ['workspace' => 'fixed-currency-store']));

    $workspace->refresh();
    expect($workspace->name)->toBe('Renamed Currency Store')
        ->and($workspace->slug)->toBe('fixed-currency-store')
        ->and($workspace->default_currency)->toBe('USD');
});

test('direct invocation of workspace profile update action enforces active workspace and active owner authorization', function () {
    $owner = User::factory()->create();
    $manager = User::factory()->create();
    $staff = User::factory()->create();
    $outsider = User::factory()->create();

    $activeWorkspace = Workspace::factory()->create(['name' => 'Active Store']);
    WorkspaceMembership::factory()->owner()->for($activeWorkspace)->for($owner)->create();
    WorkspaceMembership::factory()->manager()->for($activeWorkspace)->for($manager)->create();
    WorkspaceMembership::factory()->staff()->for($activeWorkspace)->for($staff)->create();

    $suspendedWorkspace = Workspace::factory()->suspended()->create(['name' => 'Suspended Store']);
    WorkspaceMembership::factory()->owner()->for($suspendedWorkspace)->for($owner)->create();

    $action = app(UpdateWorkspaceProfile::class);
    $payload = [
        'name' => 'Blocked Rename',
        'business_type' => 'wholesale',
        'country_code' => 'US',
        'timezone' => 'UTC',
        'locale' => 'en-US',
    ];

    expect(fn () => $action->handle($manager, $activeWorkspace, $payload))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($staff, $activeWorkspace, $payload))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($outsider, $activeWorkspace, $payload))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $action->handle($owner, $suspendedWorkspace, $payload))
        ->toThrow(AuthorizationException::class);

    expect($activeWorkspace->fresh()?->name)->toBe('Active Store')
        ->and($suspendedWorkspace->fresh()?->name)->toBe('Suspended Store');
});
