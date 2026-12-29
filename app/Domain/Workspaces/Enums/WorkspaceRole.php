<?php

namespace App\Domain\Workspaces\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Staff => 'Staff',
        };
    }

    public function isOwner(): bool
    {
        return $this === self::Owner;
    }
}
