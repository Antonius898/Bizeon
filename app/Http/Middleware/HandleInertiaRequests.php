<?php

namespace App\Http\Middleware;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceStatus;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Domain\Workspaces\Support\WorkspaceContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'activeWorkspace' => function () use ($request): ?array {
                $context = app(WorkspaceContext::class);

                if (! $context->hasWorkspace()) {
                    return null;
                }

                $workspace = $context->workspace();
                $membership = $context->membership();
                $user = $request->user();

                return [
                    'id' => $workspace->id,
                    'name' => $workspace->name,
                    'slug' => $workspace->slug,
                    'business_type' => $workspace->business_type,
                    'country_code' => $workspace->country_code,
                    'default_currency' => $workspace->default_currency,
                    'timezone' => $workspace->timezone,
                    'locale' => $workspace->locale,
                    'role' => $membership->role->value,
                    'can' => [
                        'updateSettings' => $user !== null && $user->can('update', $workspace),
                        'manageMembers' => $user !== null && $user->can('manageMembers', $workspace),
                    ],
                ];
            },
            'workspaces' => function () use ($request): array {
                $user = $request->user();

                if ($user === null) {
                    return [];
                }

                /** @var Collection<int, WorkspaceMembership> $memberships */
                $memberships = WorkspaceMembership::query()
                    ->where('user_id', $user->id)
                    ->where('status', MembershipStatus::Active->value)
                    ->whereHas('workspace', static fn ($query) => $query->where('status', WorkspaceStatus::Active->value))
                    ->with('workspace')
                    ->get();

                return $memberships
                    ->sortBy(static function (WorkspaceMembership $membership): string {
                        $workspace = $membership->workspace;

                        return $workspace instanceof Workspace ? strtolower($workspace->name) : '';
                    })
                    ->values()
                    ->map(static function (WorkspaceMembership $membership): ?array {
                        $workspace = $membership->workspace;

                        if (! $workspace instanceof Workspace) {
                            return null;
                        }

                        return [
                            'id' => $workspace->id,
                            'name' => $workspace->name,
                            'slug' => $workspace->slug,
                            'default_currency' => $workspace->default_currency,
                            'role' => $membership->role->value,
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all();
            },
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
