<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
}
