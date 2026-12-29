<?php

namespace App\Domain\Workspaces\Support;

use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use LogicException;

/**
 * Request-scoped holder for the active tenant workspace and membership.
 *
 * Intentionally fails closed when read outside a verified workspace request.
 */
class WorkspaceContext
{
    private ?Workspace $workspace = null;

    private ?WorkspaceMembership $membership = null;

    public function set(Workspace $workspace, WorkspaceMembership $membership): void
    {
        if ($membership->workspace_id !== $workspace->id) {
            throw new LogicException('Membership does not belong to the resolved workspace.');
        }

        if (! $workspace->isActive()) {
            throw new LogicException('Cannot activate context for an inactive workspace.');
        }

        if (! $membership->isActive()) {
            throw new LogicException('Cannot activate context for an inactive membership.');
        }

        $this->workspace = $workspace;
        $this->membership = $membership;
    }

    public function clear(): void
    {
        $this->workspace = null;
        $this->membership = null;
    }

    public function hasWorkspace(): bool
    {
        return $this->workspace !== null && $this->membership !== null;
    }

    public function workspace(): Workspace
    {
        if ($this->workspace === null) {
            throw new LogicException('Active workspace context has not been resolved.');
        }

        return $this->workspace;
    }

    public function workspaceOrNull(): ?Workspace
    {
        return $this->workspace;
    }

    public function membership(): WorkspaceMembership
    {
        if ($this->membership === null) {
            throw new LogicException('Active workspace membership context has not been resolved.');
        }

        return $this->membership;
    }

    public function membershipOrNull(): ?WorkspaceMembership
    {
        return $this->membership;
    }

    public function workspaceId(): string
    {
        return $this->workspace()->id;
    }
}
