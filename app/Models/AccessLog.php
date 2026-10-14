<?php

namespace App\Models;

use App\Enums\AccessEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One security-relevant event: a sign-in, a failed attempt, a passkey added...
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $client_id
 * @property AccessEvent $event
 * @property string|null $email
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $context
 * @property Carbon $created_at
 */
class AccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AccessEvent::class,
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function record(AccessEvent $event, ?User $user = null, ?Client $client = null, array $context = [], ?string $email = null, ?Request $request = null): self
    {
        $request ??= request();

        return self::query()->create([
            'user_id' => $user?->getKey(),
            'client_id' => $client?->getKey(),
            'event' => $event,
            'email' => $email ?? $user?->email,
            'ip_address' => $request->ip(),
            'user_agent' => is_string($agent = $request->userAgent()) && $agent !== '' ? mb_substr($agent, 0, 512) : null,
            'context' => $context === [] ? null : $context,
            'created_at' => now(),
        ]);
    }
}
