<?php

namespace App\Models;

use App\Enums\SocialProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;

/**
 * An external identity (Google, GitHub, Microsoft) connected to a Checkin account.
 *
 * Only the identity is kept: Checkin never stores the provider's tokens.
 *
 * @property int $id
 * @property int $user_id
 * @property SocialProvider $provider
 * @property string $provider_id the provider's stable subject for the person
 * @property string|null $email
 * @property string|null $name
 * @property string|null $nickname
 * @property string|null $avatar
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SocialAccount extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function findFor(SocialProvider $provider, AbstractUser $identity): ?self
    {
        return self::query()
            ->with('user')
            ->where('provider', $provider->value)
            ->where('provider_id', (string) $identity->getId())
            ->first();
    }

    /**
     * The profile as the provider describes it now.
     *
     * @return array<string, string|null>
     */
    public static function profileOf(AbstractUser $identity): array
    {
        return [
            'provider_id' => (string) $identity->getId(),
            'email' => filled($email = $identity->getEmail()) ? Str::lower($email) : null,
            'name' => $identity->getName(),
            'nickname' => $identity->getNickname(),
            'avatar' => filled($avatar = $identity->getAvatar()) && mb_strlen($avatar) <= 2048 ? $avatar : null,
        ];
    }

    /** What to show for this identity: the e-mail, else the handle, else the name. */
    public function displayName(): string
    {
        return $this->email ?? $this->nickname ?? $this->name ?? $this->provider_id;
    }
}
