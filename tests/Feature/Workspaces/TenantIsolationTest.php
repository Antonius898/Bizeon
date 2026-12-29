<?php

use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Domain\Workspaces\Support\WorkspaceContext;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('unauthenticated users cannot access onboarding or workspace routes', function () {
    $workspace = Workspace::factory()->create(['slug' => 'tenant-one']);
    $membership = WorkspaceMembership::factory()->for($workspace)->create();

    $this->get(route('workspaces.create'))->assertRedirect(route('login'));
    $this->post(route('workspaces.store'), [])->assertRedirect(route('login'));
    $this->get(route('workspace.dashboard', ['workspace' => $workspace->slug]))->assertRedirect(route('login'));
    $this->post(route('workspace.switch', ['workspace' => $workspace->slug]))->assertRedirect(route('login'));
    $this->patch(route('workspace.settings.update', ['workspace' => $workspace->slug]), [])->assertRedirect(route('login'));
    $this->patch(route('workspace.memberships.role.update', [
        'workspace' => $workspace->slug,
        'membership' => $membership->id,
    ]), [])->assertRedirect(route('login'));
});

test('unverified users are redirected to email verification before accessing workspaces', function () {
    $user = User::factory()->unverified()->create();
    $workspace = Workspace::factory()->create(['slug' => 'unverified-tenant']);
    WorkspaceMembership::factory()->owner()->for($workspace)->for($user)->create();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $workspace->slug]))
        ->assertRedirect(route('verification.notice'));
});

test('a member can access their own workspace but cannot access another workspace by changing the url slug', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $aliceWorkspace = Workspace::factory()->create(['slug' => 'alice-shop']);
    $bobWorkspace = Workspace::factory()->create(['slug' => 'bob-shop']);

    WorkspaceMembership::factory()->owner()->for($aliceWorkspace)->for($alice)->create();
    WorkspaceMembership::factory()->owner()->for($bobWorkspace)->for($bob)->create();

    $this->actingAs($alice)
        ->get(route('workspace.dashboard', ['workspace' => $aliceWorkspace->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activeWorkspace.slug', 'alice-shop'));

    $this->actingAs($alice)
        ->get(route('workspace.dashboard', ['workspace' => $bobWorkspace->slug]))
        ->assertNotFound();

    $this->actingAs($alice)
        ->get('/w/non-existent-workspace/dashboard')
        ->assertNotFound();
});

test('workspace switching verifies active membership before changing session context', function () {
    $user = User::factory()->create();
    $intruderTarget = Workspace::factory()->create(['slug' => 'stranger-workspace']);
    $first = Workspace::factory()->create(['name' => 'Alpha Goods', 'slug' => 'alpha-goods']);
    $second = Workspace::factory()->create(['name' => 'Zulu Goods', 'slug' => 'zulu-goods']);

    WorkspaceMembership::factory()->owner()->for($first)->for($user)->create();
    WorkspaceMembership::factory()->manager()->for($second)->for($user)->create();

    // Switch to second workspace
    $this->actingAs($user)
        ->post(route('workspace.switch', ['workspace' => $second->slug]))
        ->assertRedirect(route('workspace.dashboard', ['workspace' => $second->slug]));

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('workspace.dashboard', ['workspace' => $second->slug]));

    // Attempt to switch to a workspace where user has no membership -> 404, session preserved
    $this->actingAs($user)
        ->post(route('workspace.switch', ['workspace' => $intruderTarget->slug]))
        ->assertNotFound();

    expect(session('active_workspace_slug'))->toBe($second->slug);

    // Attempt to switch to a workspace with only invited membership -> 404
    $invitedWorkspace = Workspace::factory()->create(['slug' => 'invited-only']);
    WorkspaceMembership::factory()->staff()->invited()->for($invitedWorkspace)->for($user)->create();

    $this->actingAs($user)
        ->post(route('workspace.switch', ['workspace' => $invitedWorkspace->slug]))
        ->assertNotFound();
});

test('inactive memberships and non-active workspaces fail closed', function () {
    $user = User::factory()->create();

    $invitedWorkspace = Workspace::factory()->create(['slug' => 'invited-tenant']);
    WorkspaceMembership::factory()->staff()->invited()->for($invitedWorkspace)->for($user)->create();

    $suspendedMemberWorkspace = Workspace::factory()->create(['slug' => 'suspended-member-tenant']);
    WorkspaceMembership::factory()->manager()->suspended()->for($suspendedMemberWorkspace)->for($user)->create();

    $suspendedWorkspace = Workspace::factory()->suspended()->create(['slug' => 'suspended-tenant']);
    $suspendedOwnerMembership = WorkspaceMembership::factory()->owner()->for($suspendedWorkspace)->for($user)->create();

    $pendingDeletionWorkspace = Workspace::factory()->pendingDeletion()->create(['slug' => 'pending-deletion-tenant']);
    WorkspaceMembership::factory()->owner()->for($pendingDeletionWorkspace)->for($user)->create();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $invitedWorkspace->slug]))
        ->assertNotFound();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $suspendedMemberWorkspace->slug]))
        ->assertNotFound();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $suspendedWorkspace->slug]))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $pendingDeletionWorkspace->slug]))
        ->assertForbidden();

    $this->actingAs($user)
        ->post(route('workspace.switch', ['workspace' => $suspendedWorkspace->slug]))
        ->assertForbidden();

    $this->actingAs($user)
        ->patch(route('workspace.settings.update', ['workspace' => $suspendedWorkspace->slug]), [
            'name' => 'Cannot Update',
            'country_code' => 'US',
            'timezone' => 'UTC',
            'locale' => 'en-US',
        ])
        ->assertForbidden();

    $otherMemberInSuspended = WorkspaceMembership::factory()->staff()->for($suspendedWorkspace)->create();

    $this->actingAs($user)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $suspendedWorkspace->slug,
            'membership' => $otherMemberInSuspended->id,
        ]), ['role' => 'manager'])
        ->assertForbidden();

    // Non-member still gets 404 even when workspace is suspended
    $outsider = User::factory()->create();
    $this->actingAs($outsider)
        ->patch(route('workspace.memberships.role.update', [
            'workspace' => $suspendedWorkspace->slug,
            'membership' => $suspendedOwnerMembership->id,
        ]), ['role' => 'staff'])
        ->assertNotFound();

    // Forged session active_workspace_slug is ignored when entering /dashboard
    $this->actingAs($user)
        ->withSession(['active_workspace_slug' => $suspendedWorkspace->slug])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard'));
});

test('workspace context service fails closed outside a verified request and clears after handling', function () {
    $context = app(WorkspaceContext::class);

    expect($context->hasWorkspace())->toBeFalse()
        ->and(fn () => $context->workspace())->toThrow(LogicException::class)
        ->and(fn () => $context->workspaceId())->toThrow(LogicException::class)
        ->and(fn () => $context->membership())->toThrow(LogicException::class);

    $workspaceA = Workspace::factory()->create();
    $workspaceB = Workspace::factory()->create();
    $membershipB = WorkspaceMembership::factory()->for($workspaceB)->create();

    expect(fn () => $context->set($workspaceA, $membershipB))->toThrow(LogicException::class);

    $user = User::factory()->create();
    $membershipA = WorkspaceMembership::factory()->owner()->for($workspaceA)->for($user)->create();

    $this->actingAs($user)
        ->get(route('workspace.dashboard', ['workspace' => $workspaceA->slug]))
        ->assertOk();

    // Terminable middleware clears the context cleanly
    expect(app(WorkspaceContext::class)->hasWorkspace())->toBeFalse();

    $suspendedWorkspace = Workspace::factory()->suspended()->create();
    $activeMembership = WorkspaceMembership::factory()->owner()->for($suspendedWorkspace)->for($user)->create();
    expect(fn () => $context->set($suspendedWorkspace, $activeMembership))->toThrow(LogicException::class);

    $invitedMembership = WorkspaceMembership::factory()->owner()->invited()->for($workspaceA)->create();
    expect(fn () => $context->set($workspaceA, $invitedMembership))->toThrow(LogicException::class);
});
