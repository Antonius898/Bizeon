<?php

namespace App\Domain\Workspaces\Models;

use App\Domain\Workspaces\Enums\MembershipStatus;
use App\Domain\Workspaces\Enums\WorkspaceStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\Domain\Workspaces\WorkspaceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string|null $business_type
 * @property string $country_code
 * @property string $default_currency
 * @property string $timezone
 * @property string $locale
 * @property WorkspaceStatus $status
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'business_type',
        'country_code',
        'default_currency',
        'timezone',
        'locale',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WorkspaceStatus::class,
        ];
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): WorkspaceFactory
    {
        return WorkspaceFactory::new();
    }

    /**
     * Use the globally unique slug as the default route key.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Determine whether the workspace is active and operational.
     */
    public function isActive(): bool
    {
        return $this->status === WorkspaceStatus::Active;
    }

    /**
     * @return HasMany<WorkspaceMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    /**
     * @return HasMany<WorkspaceMembership, $this>
     */
    public function activeMemberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class)
            ->where('status', MembershipStatus::Active->value);
    }

    /**
     * @return BelongsToMany<User, $this, Pivot>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_memberships')
            ->withPivot(['id', 'role', 'status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
