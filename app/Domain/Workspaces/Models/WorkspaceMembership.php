<?php

namespace App\Domain\Workspaces\Models;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\Domain\Workspaces\WorkspaceMembershipFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $workspace_id
 * @property int $user_id
 * @property WorkspaceRole $role
 * @property MembershipStatus $status
 * @property CarbonInterface|null $joined_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class WorkspaceMembership extends Model
{
    /** @use HasFactory<WorkspaceMembershipFactory> */
    use HasFactory, HasUuids;

    /**
     * Role and status transitions are controlled explicitly in domain actions.
     *
     * @var list<string>
     */
    protected $fillable = [
        'workspace_id',
        'user_id',
        'joined_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => WorkspaceRole::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WorkspaceMembershipFactory
    {
        return WorkspaceMembershipFactory::new();
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function isOwner(): bool
    {
        return $this->role === WorkspaceRole::Owner;
    }
}
