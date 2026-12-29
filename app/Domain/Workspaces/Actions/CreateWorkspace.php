<?php

namespace App\Domain\Workspaces\Actions;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Enums\WorkspaceStatus;
use App\Domain\Workspaces\Models\AuditLog;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Domain\Workspaces\Support\WorkspaceOptions;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateWorkspace
{
    private const int MAX_AUTO_SLUG_ATTEMPTS = 5;

    /**
     * Create a workspace, grant owner membership to the creator, and record an audit log entry.
     *
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     business_type?: string|null,
     *     country_code: string,
     *     default_currency: string,
     *     timezone: string,
     *     locale: string,
     * }  $input
     */
    public function handle(User $creator, array $input, ?string $ipAddress = null): Workspace
    {
        $explicitSlug = isset($input['slug']) && trim($input['slug']) !== ''
            ? trim($input['slug'])
            : null;

        if ($explicitSlug !== null) {
            try {
                return $this->createInTransaction($creator, $input, $explicitSlug, $ipAddress);
            } catch (UniqueConstraintViolationException $exception) {
                if ($this->isWorkspaceSlugUniqueViolation($exception)) {
                    throw ValidationException::withMessages([
                        'slug' => 'This workspace URL slug is already taken.',
                    ]);
                }

                throw $exception;
            }
        }

        for ($attempt = 1; $attempt <= self::MAX_AUTO_SLUG_ATTEMPTS; $attempt++) {
            try {
                return $this->createInTransaction($creator, $input, null, $ipAddress);
            } catch (UniqueConstraintViolationException $exception) {
                if (! $this->isWorkspaceSlugUniqueViolation($exception) || $attempt === self::MAX_AUTO_SLUG_ATTEMPTS) {
                    throw $exception;
                }
            }
        }

        throw new \LogicException('Unable to allocate a unique workspace slug.');
    }

    /**
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     business_type?: string|null,
     *     country_code: string,
     *     default_currency: string,
     *     timezone: string,
     *     locale: string,
     * }  $input
     */
    private function createInTransaction(
        User $creator,
        array $input,
        ?string $explicitSlug,
        ?string $ipAddress,
    ): Workspace {
        return DB::transaction(function () use ($creator, $input, $explicitSlug, $ipAddress): Workspace {
            $slug = $explicitSlug !== null
                ? $this->validateExplicitSlug($explicitSlug)
                : $this->generateUniqueSlug($input['name']);

            $workspace = new Workspace([
                'name' => trim($input['name']),
                'slug' => $slug,
                'business_type' => isset($input['business_type']) && trim($input['business_type']) !== ''
                    ? trim($input['business_type'])
                    : null,
                'country_code' => strtoupper(trim($input['country_code'])),
                'default_currency' => strtoupper(trim($input['default_currency'])),
                'timezone' => trim($input['timezone']),
                'locale' => trim($input['locale']),
            ]);
            $workspace->status = WorkspaceStatus::Active;
            $workspace->save();

            $membership = new WorkspaceMembership;
            $membership->workspace_id = $workspace->id;
            $membership->user_id = $creator->id;
            $membership->role = WorkspaceRole::Owner;
            $membership->status = MembershipStatus::Active;
            $membership->joined_at = now();
            $membership->save();

            AuditLog::create([
                'workspace_id' => $workspace->id,
                'actor_user_id' => $creator->id,
                'action' => 'workspace.created',
                'subject_type' => 'workspace',
                'subject_id' => $workspace->id,
                'metadata' => [
                    'name' => $workspace->name,
                    'slug' => $workspace->slug,
                    'default_currency' => $workspace->default_currency,
                ],
                'ip_address' => $ipAddress,
                'created_at' => now(),
            ]);

            return $workspace;
        });
    }

    private function isWorkspaceSlugUniqueViolation(UniqueConstraintViolationException $exception): bool
    {
        $errorInfo = $exception->errorInfo;

        if (! is_array($errorInfo) || ($errorInfo[0] ?? null) !== '23505' || ! is_string($errorInfo[2] ?? null)) {
            return false;
        }

        return str_contains($errorInfo[2], '"workspaces_slug_unique"');
    }

    private function validateExplicitSlug(string $slug): string
    {
        if (Workspace::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => 'This workspace URL slug is already taken.',
            ]);
        }

        return $slug;
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::of(Str::slug($name))
            ->limit(52, '')
            ->trim('-')
            ->value();

        if (strlen($base) < 2 || WorkspaceOptions::isReservedSlug($base)) {
            $base = 'workspace';
        }

        $candidate = $base;
        $suffix = 2;

        while (
            WorkspaceOptions::isReservedSlug($candidate)
            || Workspace::query()->where('slug', $candidate)->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }
}
