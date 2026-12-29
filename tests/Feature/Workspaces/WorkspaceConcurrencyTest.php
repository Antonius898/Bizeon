<?php

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configure an un-wrapped PostgreSQL connection pointing strictly to bizeon_test
 * so parallel child PHP processes observe committed rows independently of Pest's
 * RefreshDatabase outer transaction.
 */
function configureConcurrentTestConnection(): string
{
    $connectionName = 'pgsql_concurrent_test';
    $baseConfig = config('database.connections.pgsql');

    if (! is_array($baseConfig)) {
        throw new RuntimeException('PostgreSQL connection config is missing.');
    }

    $baseConfig['database'] = 'bizeon_test';

    config(["database.connections.{$connectionName}" => $baseConfig]);
    DB::purge($connectionName);

    $actualDatabase = DB::connection($connectionName)->getDatabaseName();

    if ($actualDatabase !== 'bizeon_test') {
        DB::disconnect($connectionName);
        throw new RuntimeException("Refusing to run concurrency test against database [{$actualDatabase}].");
    }

    return $connectionName;
}

/**
 * Build child worker environment from Laravel's active PostgreSQL config while
 * forcing only DB_DATABASE to bizeon_test (never hardcoding credentials).
 *
 * @return array<string, string>
 */
function concurrentWorkerEnv(): array
{
    $pgConfig = config('database.connections.pgsql');

    if (! is_array($pgConfig)) {
        throw new RuntimeException('PostgreSQL connection config is missing.');
    }

    $env = [];

    foreach (getenv() as $key => $value) {
        if (is_string($key) && is_string($value)) {
            $env[$key] = $value;
        }
    }

    $env['APP_ENV'] = 'testing';
    $env['DB_CONNECTION'] = 'pgsql';
    $env['DB_HOST'] = (string) ($pgConfig['host'] ?? '127.0.0.1');
    $env['DB_PORT'] = (string) ($pgConfig['port'] ?? '5432');
    $env['DB_DATABASE'] = 'bizeon_test';
    $env['DB_USERNAME'] = (string) ($pgConfig['username'] ?? '');
    $env['DB_PASSWORD'] = (string) ($pgConfig['password'] ?? '');
    $env['DB_URL'] = '';

    if (isset($pgConfig['sslmode']) && is_string($pgConfig['sslmode']) && $pgConfig['sslmode'] !== '') {
        $env['DB_SSLMODE'] = $pgConfig['sslmode'];
    }

    return $env;
}

/**
 * Shared bootstrap guard injected into every child concurrency worker so no
 * worker can ever connect to or mutate a non-test database.
 */
function concurrencyWorkerBootstrap(): string
{
    return <<<'PHP'
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['database.connections.pgsql.database' => 'bizeon_test']);
Illuminate\Support\Facades\DB::purge('pgsql');

if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'bizeon_test') {
    fwrite(STDERR, 'Refusing to run concurrency worker outside bizeon_test');
    exit(99);
}
PHP;
}

/**
 * Close any open pipes and terminate any child process still running on error paths.
 *
 * @param  list<resource>  $processes
 * @param  list<array<int, resource>>  $pipesList
 */
function terminateOpenWorkers(array &$processes, array &$pipesList): void
{
    foreach ($pipesList as $idx => $pipes) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                @fclose($pipe);
            }
        }
        unset($pipesList[$idx]);
    }

    foreach ($processes as $idx => $proc) {
        if (is_resource($proc)) {
            $status = @proc_get_status($proc);

            if (is_array($status) && ($status['running'] ?? false)) {
                @proc_terminate($proc);
            }

            @proc_close($proc);
        }
        unset($processes[$idx]);
    }
}

/**
 * @param  list<string>  $workspaceIds
 * @param  list<int>  $userIds
 * @param  list<string>  $tempFiles
 */
function cleanupConcurrentFixtures(string $connectionName, array $workspaceIds, array $userIds, array $tempFiles): void
{
    try {
        if (DB::connection($connectionName)->getDatabaseName() === 'bizeon_test') {
            if ($workspaceIds !== []) {
                DB::connection($connectionName)->table('audit_logs')->whereIn('workspace_id', $workspaceIds)->delete();
                DB::connection($connectionName)->table('workspace_memberships')->whereIn('workspace_id', $workspaceIds)->delete();
                DB::connection($connectionName)->table('workspaces')->whereIn('id', $workspaceIds)->delete();
            }

            if ($userIds !== []) {
                DB::connection($connectionName)->table('audit_logs')->whereIn('actor_user_id', $userIds)->delete();
                DB::connection($connectionName)->table('workspace_memberships')->whereIn('user_id', $userIds)->delete();
                DB::connection($connectionName)->table('users')->whereIn('id', $userIds)->delete();
            }
        }
    } finally {
        DB::disconnect($connectionName);

        foreach ($tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}

function waitForBlockedLockWaiters(string $connectionName, int $expectedCount, string $needle, int $timeoutMs = 10000): int
{
    $deadline = microtime(true) + ($timeoutMs / 1000);
    $count = 0;

    while (microtime(true) < $deadline) {
        $result = DB::connection($connectionName)->selectOne(
            "SELECT count(*)::int AS cnt FROM pg_stat_activity WHERE datname = 'bizeon_test' AND pid <> pg_backend_pid() AND state = 'active' AND wait_event_type = 'Lock' AND query LIKE ?",
            ["%{$needle}%"],
        );

        $count = is_object($result) && isset($result->cnt) ? (int) $result->cnt : 0;

        if ($count >= $expectedCount) {
            return $count;
        }

        usleep(50_000);
    }

    return $count;
}

test('concurrent mutual owner demotions serialize cleanly in postgresql without deadlock', function () {
    $conn = configureConcurrentTestConnection();
    $observerConn = null;
    $basePath = base_path();
    $workspaceIds = [];
    $userIds = [];
    $tempFiles = [];
    $processes = [];
    $pipesList = [];

    $workerScript = tempnam(sys_get_temp_dir(), 'bizeon_mutual_demote_');
    expect($workerScript)->not->toBeFalse();
    $tempFiles[] = $workerScript;

    $bootstrap = concurrencyWorkerBootstrap();
    file_put_contents($workerScript, "<?php\n[\$_, \$basePath, \$actorId, \$workspaceId, \$targetMembershipId] = \$argv;\n{$bootstrap}\n".<<<'PHP'
$actor = App\Models\User::query()->findOrFail((int) $actorId);
$workspace = App\Domain\Workspaces\Models\Workspace::query()->findOrFail($workspaceId);
$target = App\Domain\Workspaces\Models\WorkspaceMembership::query()->findOrFail($targetMembershipId);

try {
    app(App\Domain\Workspaces\Actions\UpdateWorkspaceMembershipRole::class)->handle(
        actor: $actor,
        workspace: $workspace,
        targetMembership: $target,
        newRole: App\Domain\Workspaces\Enums\WorkspaceRole::Staff,
    );
    echo json_encode(['status' => 'updated']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'exception' => get_class($e), 'message' => $e->getMessage()]);
}
PHP);

    try {
        $owner1Id = (int) DB::connection($conn)->table('users')->insertGetId([
            'name' => 'Concurrent Owner 1',
            'email' => 'concurrent-owner-1-'.Str::lower(Str::random(8)).'@example.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner2Id = (int) DB::connection($conn)->table('users')->insertGetId([
            'name' => 'Concurrent Owner 2',
            'email' => 'concurrent-owner-2-'.Str::lower(Str::random(8)).'@example.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userIds = [$owner1Id, $owner2Id];

        $workspaceId = (string) Str::uuid7();
        $workspaceIds[] = $workspaceId;
        DB::connection($conn)->table('workspaces')->insert([
            'id' => $workspaceId,
            'name' => 'Concurrent Mutual Workspace',
            'slug' => 'concurrent-mutual-'.Str::lower(Str::random(6)),
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $membership1Id = (string) Str::uuid7();
        $membership2Id = (string) Str::uuid7();
        DB::connection($conn)->table('workspace_memberships')->insert([
            [
                'id' => $membership1Id,
                'workspace_id' => $workspaceId,
                'user_id' => $owner1Id,
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $membership2Id,
                'workspace_id' => $workspaceId,
                'user_id' => $owner2Id,
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $observerConn = $conn.'_obs';
        config(["database.connections.{$observerConn}" => config("database.connections.{$conn}")]);
        DB::purge($observerConn);

        DB::connection($conn)->beginTransaction();
        DB::connection($conn)->selectOne('SELECT id FROM workspaces WHERE id = ? FOR UPDATE', [$workspaceId]);

        $env = concurrentWorkerEnv();
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

        $p1 = proc_open([PHP_BINARY, $workerScript, $basePath, (string) $owner1Id, $workspaceId, $membership2Id], $descriptors, $pipes1, $basePath, $env);
        $p2 = proc_open([PHP_BINARY, $workerScript, $basePath, (string) $owner2Id, $workspaceId, $membership1Id], $descriptors, $pipes2, $basePath, $env);

        expect($p1)->not->toBeFalse()->and($p2)->not->toBeFalse();
        $processes = [$p1, $p2];
        $pipesList = [$pipes1, $pipes2];

        $waiting = waitForBlockedLockWaiters($observerConn, 2, 'workspaces');
        expect($waiting)->toBe(2);

        DB::connection($conn)->commit();

        $results = [];
        foreach ($processes as $idx => $proc) {
            $out = stream_get_contents($pipesList[$idx][1]);
            $err = stream_get_contents($pipesList[$idx][2]);
            fclose($pipesList[$idx][0]);
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            unset($pipesList[$idx]);
            $code = proc_close($proc);
            unset($processes[$idx]);

            expect($code)->toBe(0, "Worker {$idx} stderr: {$err}");
            $results[] = json_decode((string) $out, true);
        }

        $statuses = [$results[0]['status'] ?? null, $results[1]['status'] ?? null];
        sort($statuses);
        expect($statuses)->toBe(['error', 'updated']);

        $errorResult = ($results[0]['status'] ?? null) === 'error' ? $results[0] : $results[1];
        expect($errorResult['exception'] ?? null)->toBe(AuthorizationException::class);

        $activeOwnerCount = DB::connection($conn)->table('workspace_memberships')
            ->where('workspace_id', $workspaceId)
            ->where('role', WorkspaceRole::Owner->value)
            ->where('status', MembershipStatus::Active->value)
            ->count();

        expect($activeOwnerCount)->toBe(1);
    } finally {
        if (DB::connection($conn)->transactionLevel() > 0) {
            DB::connection($conn)->rollBack();
        }
        terminateOpenWorkers($processes, $pipesList);
        if ($observerConn !== null) {
            DB::disconnect($observerConn);
        }
        cleanupConcurrentFixtures($conn, $workspaceIds, $userIds, $tempFiles);
    }
});

test('owner revoked in a concurrent transaction cannot complete a previously authorized role update', function () {
    $conn = configureConcurrentTestConnection();
    $observerConn = null;
    $basePath = base_path();
    $workspaceIds = [];
    $userIds = [];
    $tempFiles = [];
    $processes = [];
    $pipesList = [];

    $workerScript = tempnam(sys_get_temp_dir(), 'bizeon_toctou_');
    expect($workerScript)->not->toBeFalse();
    $tempFiles[] = $workerScript;

    $bootstrap = concurrencyWorkerBootstrap();
    file_put_contents($workerScript, "<?php\n[\$_, \$basePath, \$actorId, \$workspaceId, \$targetMembershipId, \$gateFile] = \$argv;\n{$bootstrap}\n".<<<'PHP'
$actor = App\Models\User::query()->findOrFail((int) $actorId);
$workspace = App\Domain\Workspaces\Models\Workspace::query()->findOrFail($workspaceId);
$target = App\Domain\Workspaces\Models\WorkspaceMembership::query()->findOrFail($targetMembershipId);

$authorizedBeforeLock = Illuminate\Support\Facades\Gate::forUser($actor)->allows('updateRole', [$target, $workspace]);
file_put_contents($gateFile, $authorizedBeforeLock ? 'ALLOWED' : 'DENIED');

try {
    app(App\Domain\Workspaces\Actions\UpdateWorkspaceMembershipRole::class)->handle(
        actor: $actor,
        workspace: $workspace,
        targetMembership: $target,
        newRole: App\Domain\Workspaces\Enums\WorkspaceRole::Staff,
    );
    echo json_encode(['status' => 'updated']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'exception' => get_class($e)]);
}
PHP);

    $gateFile = tempnam(sys_get_temp_dir(), 'bizeon_gate_');
    expect($gateFile)->not->toBeFalse();
    $tempFiles[] = $gateFile;
    @unlink($gateFile);

    try {
        $ownerIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $ownerIds[$i] = (int) DB::connection($conn)->table('users')->insertGetId([
                'name' => "TOCTOU Owner {$i}",
                'email' => "toctou-owner-{$i}-".Str::lower(Str::random(8)).'@example.test',
                'password' => bcrypt('password'),
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $userIds[] = $ownerIds[$i];
        }

        $workspaceId = (string) Str::uuid7();
        $workspaceIds[] = $workspaceId;
        DB::connection($conn)->table('workspaces')->insert([
            'id' => $workspaceId,
            'name' => 'TOCTOU Workspace',
            'slug' => 'toctou-ws-'.Str::lower(Str::random(6)),
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $membershipIds = [];
        for ($i = 1; $i <= 3; $i++) {
            $membershipIds[$i] = (string) Str::uuid7();
            DB::connection($conn)->table('workspace_memberships')->insert([
                'id' => $membershipIds[$i],
                'workspace_id' => $workspaceId,
                'user_id' => $ownerIds[$i],
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $observerConn = $conn.'_obs2';
        config(["database.connections.{$observerConn}" => config("database.connections.{$conn}")]);
        DB::purge($observerConn);

        DB::connection($conn)->beginTransaction();
        DB::connection($conn)->selectOne('SELECT id FROM workspaces WHERE id = ? FOR UPDATE', [$workspaceId]);
        DB::connection($conn)->table('workspace_memberships')
            ->where('id', $membershipIds[2])
            ->update(['role' => WorkspaceRole::Staff->value]);

        $env = concurrentWorkerEnv();
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open([PHP_BINARY, $workerScript, $basePath, (string) $ownerIds[2], $workspaceId, $membershipIds[3], $gateFile], $descriptors, $pipes, $basePath, $env);
        expect($proc)->not->toBeFalse();
        $processes = [$proc];
        $pipesList = [$pipes];

        $waiting = waitForBlockedLockWaiters($observerConn, 1, 'workspaces');
        expect($waiting)->toBe(1)
            ->and(file_exists($gateFile))->toBeTrue()
            ->and(file_get_contents($gateFile))->toBe('ALLOWED');

        DB::connection($conn)->commit();

        $out = stream_get_contents($pipesList[0][1]);
        $err = stream_get_contents($pipesList[0][2]);
        fclose($pipesList[0][0]);
        fclose($pipesList[0][1]);
        fclose($pipesList[0][2]);
        unset($pipesList[0]);
        $exitCode = proc_close($processes[0]);
        unset($processes[0]);

        expect($exitCode)->toBe(0, "Worker stderr: {$err}");

        $res = json_decode((string) $out, true);
        expect($res['status'] ?? null)->toBe('error')
            ->and($res['exception'] ?? null)->toBe(AuthorizationException::class);

        $owner3Role = DB::connection($conn)->table('workspace_memberships')
            ->where('id', $membershipIds[3])
            ->value('role');

        expect($owner3Role)->toBe(WorkspaceRole::Owner->value);
    } finally {
        if (DB::connection($conn)->transactionLevel() > 0) {
            DB::connection($conn)->rollBack();
        }
        terminateOpenWorkers($processes, $pipesList);
        if ($observerConn !== null) {
            DB::disconnect($observerConn);
        }
        cleanupConcurrentFixtures($conn, $workspaceIds, $userIds, $tempFiles);
    }
});

test('owner revoked in a concurrent transaction cannot complete a previously authorized workspace profile update', function () {
    $conn = configureConcurrentTestConnection();
    $observerConn = null;
    $basePath = base_path();
    $workspaceIds = [];
    $userIds = [];
    $tempFiles = [];
    $processes = [];
    $pipesList = [];

    $workerScript = tempnam(sys_get_temp_dir(), 'bizeon_profile_toctou_');
    expect($workerScript)->not->toBeFalse();
    $tempFiles[] = $workerScript;

    $bootstrap = concurrencyWorkerBootstrap();
    file_put_contents($workerScript, "<?php\n[\$_, \$basePath, \$actorId, \$workspaceId, \$gateFile] = \$argv;\n{$bootstrap}\n".<<<'PHP'
$actor = App\Models\User::query()->findOrFail((int) $actorId);
$workspace = App\Domain\Workspaces\Models\Workspace::query()->findOrFail($workspaceId);

$authorizedBeforeLock = Illuminate\Support\Facades\Gate::forUser($actor)->allows('update', $workspace);
file_put_contents($gateFile, $authorizedBeforeLock ? 'ALLOWED' : 'DENIED');

try {
    app(App\Domain\Workspaces\Actions\UpdateWorkspaceProfile::class)->handle(
        actor: $actor,
        workspace: $workspace,
        input: [
            'name' => 'Unauthorized Rename',
            'business_type' => 'wholesale',
            'country_code' => 'GB',
            'timezone' => 'Europe/London',
            'locale' => 'en-GB',
        ],
    );
    echo json_encode(['status' => 'updated']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'exception' => get_class($e)]);
}
PHP);

    $gateFile = tempnam(sys_get_temp_dir(), 'bizeon_profile_gate_');
    expect($gateFile)->not->toBeFalse();
    $tempFiles[] = $gateFile;
    @unlink($gateFile);

    try {
        $owner1Id = (int) DB::connection($conn)->table('users')->insertGetId([
            'name' => 'Profile Owner 1',
            'email' => 'profile-owner-1-'.Str::lower(Str::random(8)).'@example.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner2Id = (int) DB::connection($conn)->table('users')->insertGetId([
            'name' => 'Profile Owner 2',
            'email' => 'profile-owner-2-'.Str::lower(Str::random(8)).'@example.test',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userIds = [$owner1Id, $owner2Id];

        $workspaceId = (string) Str::uuid7();
        $workspaceIds[] = $workspaceId;
        DB::connection($conn)->table('workspaces')->insert([
            'id' => $workspaceId,
            'name' => 'Original Profile Name',
            'slug' => 'profile-race-'.Str::lower(Str::random(6)),
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $membership2Id = (string) Str::uuid7();
        DB::connection($conn)->table('workspace_memberships')->insert([
            [
                'id' => (string) Str::uuid7(),
                'workspace_id' => $workspaceId,
                'user_id' => $owner1Id,
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $membership2Id,
                'workspace_id' => $workspaceId,
                'user_id' => $owner2Id,
                'role' => WorkspaceRole::Owner->value,
                'status' => MembershipStatus::Active->value,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $observerConn = $conn.'_obs3';
        config(["database.connections.{$observerConn}" => config("database.connections.{$conn}")]);
        DB::purge($observerConn);

        DB::connection($conn)->beginTransaction();
        DB::connection($conn)->selectOne('SELECT id FROM workspaces WHERE id = ? FOR UPDATE', [$workspaceId]);
        DB::connection($conn)->table('workspace_memberships')
            ->where('id', $membership2Id)
            ->update(['role' => WorkspaceRole::Staff->value]);

        $env = concurrentWorkerEnv();
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open([PHP_BINARY, $workerScript, $basePath, (string) $owner2Id, $workspaceId, $gateFile], $descriptors, $pipes, $basePath, $env);
        expect($proc)->not->toBeFalse();
        $processes = [$proc];
        $pipesList = [$pipes];

        $waiting = waitForBlockedLockWaiters($observerConn, 1, 'workspaces');
        expect($waiting)->toBe(1)
            ->and(file_exists($gateFile))->toBeTrue()
            ->and(file_get_contents($gateFile))->toBe('ALLOWED');

        DB::connection($conn)->commit();

        $out = stream_get_contents($pipesList[0][1]);
        $err = stream_get_contents($pipesList[0][2]);
        fclose($pipesList[0][0]);
        fclose($pipesList[0][1]);
        fclose($pipesList[0][2]);
        unset($pipesList[0]);
        $exitCode = proc_close($processes[0]);
        unset($processes[0]);

        expect($exitCode)->toBe(0, "Worker stderr: {$err}");

        $res = json_decode((string) $out, true);
        expect($res['status'] ?? null)->toBe('error')
            ->and($res['exception'] ?? null)->toBe(AuthorizationException::class);

        $storedName = DB::connection($conn)->table('workspaces')
            ->where('id', $workspaceId)
            ->value('name');

        expect($storedName)->toBe('Original Profile Name');
    } finally {
        if (DB::connection($conn)->transactionLevel() > 0) {
            DB::connection($conn)->rollBack();
        }
        terminateOpenWorkers($processes, $pipesList);
        if ($observerConn !== null) {
            DB::disconnect($observerConn);
        }
        cleanupConcurrentFixtures($conn, $workspaceIds, $userIds, $tempFiles);
    }
});

test('concurrent automatic slug generation produces unique slugs without unhandled exceptions', function () {
    $conn = configureConcurrentTestConnection();
    $basePath = base_path();
    $workspaceIds = [];
    $userIds = [];
    $tempFiles = [];
    $processes = [];
    $pipesList = [];
    $barrierHandle = null;

    $workerScript = tempnam(sys_get_temp_dir(), 'bizeon_slug_race_');
    expect($workerScript)->not->toBeFalse();
    $tempFiles[] = $workerScript;

    $barrierFile = tempnam(sys_get_temp_dir(), 'bizeon_slug_barrier_');
    expect($barrierFile)->not->toBeFalse();
    $tempFiles[] = $barrierFile;

    $bootstrap = concurrencyWorkerBootstrap();
    file_put_contents($workerScript, "<?php\n[\$_, \$basePath, \$userId, \$businessName, \$barrierFile, \$readyFile] = \$argv;\n{$bootstrap}\n".<<<'PHP'
$creator = App\Models\User::query()->findOrFail((int) $userId);

file_put_contents($readyFile, '1');
$handle = fopen($barrierFile, 'r');
flock($handle, LOCK_SH);
flock($handle, LOCK_UN);
fclose($handle);

try {
    $workspace = app(App\Domain\Workspaces\Actions\CreateWorkspace::class)->handle($creator, [
        'name' => $businessName,
        'slug' => null,
        'country_code' => 'US',
        'default_currency' => 'USD',
        'timezone' => 'UTC',
        'locale' => 'en-US',
    ]);
    echo json_encode(['status' => 'created', 'id' => $workspace->id, 'slug' => $workspace->slug]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'exception' => get_class($e), 'message' => $e->getMessage()]);
}
PHP);

    try {
        $businessName = 'Race Retail '.Str::upper(Str::random(5));

        $barrierHandle = fopen($barrierFile, 'c+');
        expect($barrierHandle)->not->toBeFalse();
        flock($barrierHandle, LOCK_EX);

        $readyFiles = [];
        $env = concurrentWorkerEnv();
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

        for ($i = 1; $i <= 3; $i++) {
            $uid = (int) DB::connection($conn)->table('users')->insertGetId([
                'name' => "Slug Racer {$i}",
                'email' => "slug-racer-{$i}-".Str::lower(Str::random(8)).'@example.test',
                'password' => bcrypt('password'),
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $userIds[] = $uid;

            $readyFile = tempnam(sys_get_temp_dir(), 'bizeon_ready_');
            expect($readyFile)->not->toBeFalse();
            @unlink($readyFile);
            $tempFiles[] = $readyFile;
            $readyFiles[] = $readyFile;

            $proc = proc_open([PHP_BINARY, $workerScript, $basePath, (string) $uid, $businessName, $barrierFile, $readyFile], $descriptors, $pipes, $basePath, $env);
            expect($proc)->not->toBeFalse();
            $processes[] = $proc;
            $pipesList[] = $pipes;
        }

        $deadline = microtime(true) + 10.0;
        foreach ($readyFiles as $readyFile) {
            while (! file_exists($readyFile) && microtime(true) < $deadline) {
                usleep(25_000);
            }
            expect(file_exists($readyFile))->toBeTrue();
        }

        flock($barrierHandle, LOCK_UN);
        fclose($barrierHandle);
        $barrierHandle = null;

        $slugs = [];
        foreach ($processes as $idx => $proc) {
            $out = stream_get_contents($pipesList[$idx][1]);
            $err = stream_get_contents($pipesList[$idx][2]);
            fclose($pipesList[$idx][0]);
            fclose($pipesList[$idx][1]);
            fclose($pipesList[$idx][2]);
            unset($pipesList[$idx]);
            $exitCode = proc_close($proc);
            unset($processes[$idx]);

            expect($exitCode)->toBe(0, "Slug worker {$idx} stderr: {$err}");

            $decoded = json_decode((string) $out, true);
            expect($decoded['status'] ?? null)->toBe('created', 'Worker failed: '.(string) $out);

            $workspaceIds[] = (string) $decoded['id'];
            $slugs[] = (string) $decoded['slug'];
        }

        expect(count(array_unique($slugs)))->toBe(3);

        $ownerCount = DB::connection($conn)->table('workspace_memberships')
            ->whereIn('workspace_id', $workspaceIds)
            ->where('role', WorkspaceRole::Owner->value)
            ->count();

        $auditCount = DB::connection($conn)->table('audit_logs')
            ->whereIn('workspace_id', $workspaceIds)
            ->where('action', 'workspace.created')
            ->count();

        expect($ownerCount)->toBe(3)
            ->and($auditCount)->toBe(3);
    } finally {
        if (is_resource($barrierHandle)) {
            @flock($barrierHandle, LOCK_UN);
            @fclose($barrierHandle);
        }
        terminateOpenWorkers($processes, $pipesList);
        cleanupConcurrentFixtures($conn, $workspaceIds, $userIds, $tempFiles);
    }
});
