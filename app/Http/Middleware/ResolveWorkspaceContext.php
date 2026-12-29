<?php

namespace App\Http\Middleware;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use App\Domain\Workspaces\Support\WorkspaceContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveWorkspaceContext
{
    public function __construct(
        private readonly WorkspaceContext $workspaceContext,
    ) {}

    /**
     * Resolve and verify the active workspace from the URL slug and fail closed otherwise.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->workspaceContext->clear();

        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $workspace = $request->route('workspace');

        if (! $workspace instanceof Workspace) {
            abort(404);
        }

        $membership = WorkspaceMembership::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->first();

        if ($membership === null) {
            abort(404);
        }

        if (! $workspace->isActive()) {
            abort(403, 'This workspace is not active.');
        }

        $this->workspaceContext->set($workspace, $membership);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->workspaceContext->clear();
    }
}
