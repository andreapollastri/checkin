<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An account locked, or an address blocked, after too many failed sign-ins (App\Security\BruteForce).
 *
 * @property int $id
 * @property string $kind
 * @property string $value
 * @property int $level
 * @property int $failures
 * @property Carbon $blocked_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class SecurityBlock extends Model
{
    use MassPrunable;

    public const string ACCOUNT = 'account';

    public const string ADDRESS = 'address';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'failures' => 'integer',
            'blocked_until' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->blocked_until->isFuture();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('blocked_until', '>', now());
    }

    /**
     * A lock names an account, a block an address: once over, they are kept for the doubling of the
     * next one (a day) and for the record, then forgotten (`checkin.retention.block_days`).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('blocked_until', '<', now()->subDays(max(1, (int) config('checkin.retention.block_days', 30))));
    }
}
