<?php

use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;

test('user belonging to a workspace cannot delete their account and stays authenticated', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    WorkspaceMembership::factory()->owner()->for($workspace)->for($user)->create();

    $response = $this->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('account');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull()
        ->and(WorkspaceMembership::query()->where('user_id', $user->id)->exists())->toBeTrue();
});

test('user referenced only by audit logs cannot delete their account and stays authenticated', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();

    AuditLog::create([
        'workspace_id' => $workspace->id,
        'actor_user_id' => $user->id,
        'action' => 'workspace.created',
        'subject_type' => 'workspace',
        'subject_id' => $workspace->id,
        'metadata' => ['slug' => $workspace->slug],
        'created_at' => now(),
    ]);

    $response = $this->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('account');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull()
        ->and(AuditLog::query()->where('actor_user_id', $user->id)->exists())->toBeTrue();
});
