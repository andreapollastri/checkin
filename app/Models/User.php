<?php

namespace App\Models;

use App\Access\EmailDomains;
use App\Enums\ClientAccess;
use App\Enums\UserRole;
use App\Security\AccountSessions;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
 * @property Carbon|null $email_two_factor_at
 * @property string|null $remember_token
 * @property Carbon|null $last_login_at
 * @property Carbon|null $suspended_at
 * @property Carbon|null $sessions_invalidated_at sessions opened before this are closed (App\Security\AccountSessions)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
// The role is not here on purpose: it is given by an administrator (forceFill), never by a form.
#[Fillable(['name', 'email', 'password', 'username'])]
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

        // The tokens the applications hold die with the account, and its pending password link.
        static::deleting(function (User $user): void {
            app(AccountSessions::class)->revoke($user);
            DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))->where('email', $user->email)->delete();
        });

        // What the account did stays in the audit log; who it was does not (GDPR, art. 17).
        static::deleted(fn (User $user) => AccessLog::forget($user));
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
            'sessions_invalidated_at' => 'datetime',
            'email_two_factor_at' => 'datetime',
        ];
    }

    /**
     * Applications explicitly assigned to this person.
     *
     * @return BelongsToMany<Client, $this>
     */
    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'client_user')->withPivot('roles')->withTimestamps();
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

    /**
     * Other administrators who can still sign in: nobody removes the last one.
     */
    public function isLastAdministrator(): bool
    {
        return $this->canAdminister()
            && ! self::query()->where('role', UserRole::Admin->value)->whereNull('suspended_at')->whereKeyNot($this->getKey())->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Why this account may not sign in at all, when it may not: `suspended`, or `domain` when its
     * address is outside the e-mail domains this installation admits (App\Access\EmailDomains).
     */
    public function barredFor(): ?string
    {
        return match (true) {
            $this->isSuspended() => 'suspended',
            ! EmailDomains::admits($this->email) => 'domain',
            default => null,
        };
    }

    /** No sign-in, no session, no tokens: suspended, or with an address this installation does not admit. */
    public function isBarred(): bool
    {
        return $this->barredFor() !== null;
    }

    /**
     * What a person who may not sign in is told.
     */
    public static function barredMessage(?string $reason): string
    {
        return $reason === 'domain'
            ? __('Your address is not in a domain that may sign in here. Contact an administrator.')
            : __('Your account is suspended. Contact an administrator.');
    }

    /** May this person use the administration pages? */
    public function canAdminister(): bool
    {
        return $this->isAdmin() && ! $this->isBarred();
    }

    /**
     * May this person sign in to the given application?
     */
    public function canAccessClient(Client $client): bool
    {
        // An address nobody confirmed is not handed to an application: it could be anybody's.
        if ($this->isBarred() || ! $this->hasVerifiedEmail() || $client->revoked || ! $client->admitsEmail($this->email)) {
            return false;
        }

        return $client->isOpenToEveryone() || $this->clients()->whereKey($client->getKey())->exists();
    }

    /**
     * The applications this person may open, in display order: open to everyone or assigned to
     * them, and not kept to e-mail domains theirs is outside of.
     *
     * @return Collection<int, Client>
     */
    public function launchableClients(): Collection
    {
        return $this->accessibleClients()->get()->filter(fn (Client $client): bool => $client->admitsEmail($this->email))->values();
    }

    /**
     * The applications open to everyone or assigned to this person, in display order. The e-mail
     * domains of an application are not a column to ask the database about: launchableClients().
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
     * The second factors the account has set up (the `amr` of a sign-in is in App\Auth\AuthenticationMethods).
     *
     * @return list<string>
     */
    public function authenticationMethods(): array
    {
        $methods = ['pwd'];

        if ($this->hasEnabledTwoFactorAuthentication() || $this->usesEmailCodes()) {
            $methods[] = 'otp';
        }

        if ($this->passkeys()->exists()) {
            $methods[] = 'hwk';
        }

        return $methods;
    }

    /**
     * Any second factor: the authenticator app, a passkey or security key, or codes by email.
     */
    public function hasSecondFactor(): bool
    {
        return $this->hasEnabledTwoFactorAuthentication() || $this->usesEmailCodes() || $this->passkeys()->exists();
    }

    /**
     * Codes by email as the second factor.
     */
    public function usesEmailCodes(): bool
    {
        return $this->email_two_factor_at !== null;
    }

    /**
     * Whether `checkin.security.require_second_factor` asks this account for one.
     */
    public function requiresSecondFactor(): bool
    {
        return match ((string) config('checkin.security.require_second_factor', 'none')) {
            'everyone', 'all' => true,
            'admins', 'administrators' => $this->isAdmin(),
            default => false,
        };
    }

    /**
     * People with no second factor at all: no authenticator app, no passkey, no codes by email.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithoutSecondFactor(Builder $query): void
    {
        $query->whereNull('two_factor_confirmed_at')->whereNull('email_two_factor_at')->whereDoesntHave('passkeys');
    }

    /**
     * People with at least one second factor.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithSecondFactor(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNotNull('two_factor_confirmed_at')->orWhereNotNull('email_two_factor_at')->orWhereHas('passkeys'));
    }

    public function mustSetUpSecondFactor(): bool
    {
        return $this->requiresSecondFactor() && ! $this->hasSecondFactor();
    }

    /**
     * The roles of this person in the application, for the `roles` claim: the ones given to them
     * there, or else the application's default roles (for everyone who may sign in to it).
     *
     * @return list<string>
     */
    public function rolesFor(Client $client): array
    {
        $assigned = $this->clients()->whereKey($client->getKey())->first()?->pivot?->getAttribute('roles');
        $roles = is_string($assigned) ? json_decode($assigned, true) : $assigned;

        if (is_array($roles) && $roles !== []) {
            return array_values(array_filter($roles, 'is_string'));
        }

        return array_values(array_filter($client->default_roles ?? [], 'is_string'));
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
