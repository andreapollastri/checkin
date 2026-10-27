<?php

namespace App\Models;

use App\Enums\ClientAccess;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property int $id
 * @property string $uuid the public, stable identifier ("sub") handed to applications
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property string|null $username
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $last_login_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'username'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /**
     * Applications explicitly assigned to this person.
     *
     * @return BelongsToMany<Client, $this>
     */
    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'client_user')->withTimestamps();
    }

    /**
     * @return HasMany<AccessLog, $this>
     */
    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class);
    }

    /**
     * Google, GitHub or Microsoft identities connected to the account.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** May this person use the administration pages? */
    public function canAdminister(): bool
    {
        return $this->isAdmin() && ! $this->isSuspended();
    }

    /**
     * May this person sign in to the given application?
     */
    public function canAccessClient(Client $client): bool
    {
        if ($this->isSuspended() || $client->revoked) {
            return false;
        }

        return $client->isOpenToEveryone() || $this->clients()->whereKey($client->getKey())->exists();
    }

    /**
     * The applications this person may launch, in display order.
     *
     * @return Builder<Client>
     */
    public function accessibleClients(): Builder
    {
        return Client::query()
            ->where('revoked', false)
            ->where(function (Builder $query): void {
                $query->where('access', ClientAccess::Everyone->value)
                    ->orWhereHas('users', fn (Builder $users) => $users->whereKey($this->getKey()));
            })
            ->orderBy('sort')
            ->orderBy('name');
    }

    /**
     * The authentication methods set up on the account, as OIDC "amr" values.
     *
     * @return list<string>
     */
    public function authenticationMethods(): array
    {
        $methods = ['pwd'];

        if ($this->hasEnabledTwoFactorAuthentication()) {
            $methods[] = 'otp';
        }

        if ($this->passkeys()->exists()) {
            $methods[] = 'hwk';
        }

        return $methods;
    }

    public function hasSecondFactor(): bool
    {
        return $this->hasEnabledTwoFactorAuthentication() || $this->passkeys()->exists();
    }

    public function emailLocalPart(): string
    {
        return Str::before($this->email, '@');
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
