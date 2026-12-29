<?php

use App\Domain\Workspaces\Actions\CreateWorkspace;
use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('authenticated user with no workspaces sees the empty-state workspace setup page on dashboard', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('activeWorkspace', null)
            ->where('workspaces', [])
        );
});

test('authenticated user can view the workspace onboarding page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('workspaces.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspaces/create')
            ->has('options.currencies')
            ->has('options.countries')
            ->has('options.timezones')
            ->has('options.locales')
            ->where('defaults.default_currency', 'USD')
        );
});

test('user can create a workspace and automatically becomes owner with uuidv7 and audit log', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('workspaces.store'), [
        'name' => 'Northwind Goods',
        'slug' => 'northwind-goods',
        'business_type' => 'retail',
        'country_code' => 'US',
        'default_currency' => 'USD',
        'timezone' => 'America/New_York',
        'locale' => 'en-US',
    ]);

    $response->assertRedirect(route('workspace.dashboard', ['workspace' => 'northwind-goods']));

    $workspace = Workspace::query()->where('slug', 'northwind-goods')->firstOrFail();

    expect(strlen($workspace->id))->toBe(36)
        ->and($workspace->name)->toBe('Northwind Goods')
        ->and($workspace->default_currency)->toBe('USD')
        ->and($workspace->country_code)->toBe('US')
        ->and($workspace->timezone)->toBe('America/New_York')
        ->and($workspace->locale)->toBe('en-US');

    $membership = WorkspaceMembership::query()
        ->where('workspace_id', $workspace->id)
        ->where('user_id', $user->id)
        ->firstOrFail();

    expect(strlen($membership->id))->toBe(36)
        ->and($membership->role)->toBe(WorkspaceRole::Owner)
        ->and($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->joined_at)->not->toBeNull();

    $audit = AuditLog::query()
        ->where('workspace_id', $workspace->id)
        ->where('action', 'workspace.created')
        ->firstOrFail();

    expect($audit->actor_user_id)->toBe($user->id)
        ->and($audit->subject_type)->toBe('workspace')
        ->and($audit->subject_id)->toBe($workspace->id);
});

test('workspace onboarding ignores client-supplied role or user_id and handles auto-generated slug collisions', function () {
    $creator = User::factory()->create();
    $otherUser = User::factory()->create();

    Workspace::factory()->create(['slug' => 'acme-retail']);

    $response = $this->actingAs($creator)->post(route('workspaces.store'), [
        'name' => 'Acme Retail',
        'slug' => '',
        'country_code' => 'id',
        'default_currency' => 'idr',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id-ID',
        'role' => 'staff',
        'user_id' => $otherUser->id,
        'status' => 'suspended',
    ]);

    $response->assertRedirect(route('workspace.dashboard', ['workspace' => 'acme-retail-2']));

    $workspace = Workspace::query()->where('slug', 'acme-retail-2')->firstOrFail();
    expect($workspace->country_code)->toBe('ID')
        ->and($workspace->default_currency)->toBe('IDR')
        ->and($workspace->isActive())->toBeTrue();

    expect(WorkspaceMembership::query()->where('workspace_id', $workspace->id)->where('user_id', $otherUser->id)->exists())->toBeFalse();

    $creatorMembership = WorkspaceMembership::query()
        ->where('workspace_id', $workspace->id)
        ->where('user_id', $creator->id)
        ->firstOrFail();

    expect($creatorMembership->role)->toBe(WorkspaceRole::Owner);
});

test('a user can belong to multiple workspaces and see them in inertia shared props', function () {
    $user = User::factory()->create();

    $first = Workspace::factory()->create(['name' => 'Alpha Supply', 'slug' => 'alpha-supply', 'default_currency' => 'USD']);
    $second = Workspace::factory()->create(['name' => 'Beta Store', 'slug' => 'beta-store', 'default_currency' => 'EUR']);

    WorkspaceMembership::factory()->owner()->for($first)->for($user)->create();
    WorkspaceMembership::factory()->manager()->for($second)->for($user)->create();

    expect($user->activeWorkspaces()->count())->toBe(2);

    $response = $this->actingAs($user)->get(route('workspace.dashboard', ['workspace' => $first->slug]));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspaces/dashboard')
            ->where('activeWorkspace.slug', 'alpha-supply')
            ->where('activeWorkspace.role', 'owner')
            ->has('workspaces', 2)
            ->where('workspaces.0.slug', 'alpha-supply')
            ->where('workspaces.1.slug', 'beta-store')
        );
});

test('invalid workspace slugs and unsupported currencies or timezones are rejected', function (array $overrides, string $expectedErrorField) {
    $user = User::factory()->create();

    $payload = [
        'name' => 'Valid Store',
        'slug' => 'valid-store',
        'country_code' => 'US',
        'default_currency' => 'USD',
        'timezone' => 'UTC',
        'locale' => 'en-US',
        ...$overrides,
    ];

    $response = $this->actingAs($user)
        ->from(route('workspaces.create'))
        ->post(route('workspaces.store'), $payload);

    $response->assertRedirect(route('workspaces.create'))
        ->assertSessionHasErrors($expectedErrorField);

    expect(Workspace::query()->count())->toBe(0);
})->with([
    'uppercase slug' => [['slug' => 'InvalidSlug'], 'slug'],
    'spaces in slug' => [['slug' => 'invalid slug'], 'slug'],
    'double hyphen slug' => [['slug' => 'invalid--slug'], 'slug'],
    'leading hyphen slug' => [['slug' => '-invalid'], 'slug'],
    'trailing hyphen slug' => [['slug' => 'invalid-'], 'slug'],
    'single char slug' => [['slug' => 'a'], 'slug'],
    'reserved slug admin' => [['slug' => 'admin'], 'slug'],
    'reserved slug workspaces' => [['slug' => 'workspaces'], 'slug'],
    'synthetic currency XTS' => [['default_currency' => 'XTS'], 'default_currency'],
    'synthetic currency XXX' => [['default_currency' => 'XXX'], 'default_currency'],
    'invalid currency ZZZ' => [['default_currency' => 'ZZZ'], 'default_currency'],
    'invalid country ZZ' => [['country_code' => 'ZZ'], 'country_code'],
    'invalid timezone' => [['timezone' => 'Mars/Olympus'], 'timezone'],
    'invalid locale syntax' => [['locale' => 'not_a_valid_locale!'], 'locale'],
    'unsupported locale language subtag' => [['locale' => 'xx-US'], 'locale'],
]);

test('duplicate explicit workspace slug is rejected with validation error', function () {
    $user = User::factory()->create();
    Workspace::factory()->create(['slug' => 'existing-shop']);

    $response = $this->actingAs($user)
        ->from(route('workspaces.create'))
        ->post(route('workspaces.store'), [
            'name' => 'Existing Shop Copy',
            'slug' => 'existing-shop',
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
        ]);

    $response->assertRedirect(route('workspaces.create'))
        ->assertSessionHasErrors('slug');
});

test('workspace creation rolls back workspace and membership together when failure occurs inside transaction', function () {
    $user = User::factory()->create();

    DB::statement("CREATE OR REPLACE FUNCTION fail_audit_insert_for_test() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'simulated audit failure'; END; $$ LANGUAGE plpgsql;");
    DB::statement('CREATE TRIGGER audit_logs_fail_test BEFORE INSERT ON audit_logs FOR EACH ROW EXECUTE FUNCTION fail_audit_insert_for_test();');

    try {
        expect(fn () => app(CreateWorkspace::class)->handle($user, [
            'name' => 'Rollback Store',
            'slug' => 'rollback-store',
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
        ]))->toThrow(Throwable::class);
    } finally {
        DB::statement('DROP TRIGGER IF EXISTS audit_logs_fail_test ON audit_logs;');
        DB::statement('DROP FUNCTION IF EXISTS fail_audit_insert_for_test();');
    }

    expect(Workspace::query()->where('slug', 'rollback-store')->exists())->toBeFalse()
        ->and(WorkspaceMembership::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe(0);
});

test('non-slug unique constraint violations are not misclassified as slug collisions even when input contains constraint name', function () {
    $user = User::factory()->create();

    DB::statement('CREATE UNIQUE INDEX workspaces_temp_name_unique ON workspaces (name)');

    try {
        Workspace::factory()->create([
            'name' => 'workspaces_slug_unique',
            'slug' => 'existing-non-colliding-slug',
        ]);

        // Explicit slug path: must rethrow UniqueConstraintViolationException, not ValidationException on slug
        expect(fn () => app(CreateWorkspace::class)->handle($user, [
            'name' => 'workspaces_slug_unique',
            'slug' => 'fresh-explicit-slug',
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
        ]))->toThrow(UniqueConstraintViolationException::class);

        // Auto-slug path: must fail on the first attempt without retrying
        $insertAttempts = 0;
        DB::beforeExecuting(function (string $query) use (&$insertAttempts): void {
            if (str_contains($query, 'insert into "workspaces"')) {
                $insertAttempts++;
            }
        });

        expect(fn () => app(CreateWorkspace::class)->handle($user, [
            'name' => 'workspaces_slug_unique',
            'slug' => null,
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
        ]))->toThrow(UniqueConstraintViolationException::class);

        expect($insertAttempts)->toBe(1);
    } finally {
        DB::statement('DROP INDEX IF EXISTS workspaces_temp_name_unique');
    }
});
