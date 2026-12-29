<?php

namespace App\Domain\Workspaces\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only workspace activity record.
 *
 * @property string $id
 * @property string $workspace_id
 * @property int|null $actor_user_id
 * @property string $action
 * @property string $subject_type
 * @property string $subject_id
 * @property array<string, mixed> $metadata
 * @property string|null $ip_address
 * @property CarbonInterface $created_at
 */
class AuditLog extends Model
{
    use HasUuids;

    /**
     * Audit log entries do not use an updated_at column.
     */
    public const ?string UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'workspace_id',
        'actor_user_id',
        'action',
        'subject_type',
        'subject_id',
        'metadata',
        'ip_address',
        'created_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Enforce append-only semantics on Eloquent model updates and deletions.
     * Note: Bulk Query\Builder operations and raw DB::table() queries bypass
     * Eloquent model events and must not be used on audit_logs.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Audit log records are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Audit log records are append-only and cannot be deleted.');
        });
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
