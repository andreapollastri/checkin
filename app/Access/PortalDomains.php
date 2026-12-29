<?php

namespace App\Access;

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Models\AccessLog;
use App\Models\User;
use App\Security\AccountSessions;
use App\Settings\Settings;
use Illuminate\Support\Collection;

/**
 * The e-mail domains whose addresses may have an account on this installation: reading the list,
 * knowing whom a new one would leave outside, and storing it.
 *
 * Storing a list signs out, everywhere, the accounts it leaves outside — their browsers, their
 * "remember me" and the tokens the applications hold. Nothing of theirs is deleted: they come
 * back when the list admits them again, or their address changes.
 */
final class PortalDomains
{
    public function __construct(private readonly Settings $settings, private readonly AccountSessions $sessions) {}

    /**
     * @return list<string>
     */
    public function current(): array
    {
        return EmailDomains::portal();
    }

    /**
     * The addresses of the accounts a list would leave outside.
     *
     * @param  list<string>  $domains
     * @return Collection<int, string>
     */
    public function outside(array $domains): Collection
    {
        if ($domains === []) {
            return collect();
        }

        return User::query()->orderBy('email')->pluck('email')
            ->reject(fn (string $email): bool => EmailDomains::match($domains, $email))
            ->values();
    }

    /**
     * The administrators who could not come back with a list: nobody stores one that has any.
     *
     * @param  list<string>  $domains
     * @return Collection<int, string>
     */
    public function administratorsOutside(array $domains): Collection
    {
        if ($domains === []) {
            return collect();
        }

        return User::query()->where('role', UserRole::Admin->value)->whereNull('suspended_at')->orderBy('email')->pluck('email')
            ->reject(fn (string $email): bool => EmailDomains::match($domains, $email))
            ->values();
    }

    /**
     * Stores the list (empty: every address again) and signs out the accounts it leaves outside.
     *
     * @param  list<string>  $domains  as EmailDomains::parse() returns them
     * @return int how many accounts are outside, and were signed out
     */
    public function store(array $domains, bool $console = false): int
    {
        $previous = $this->current();

        $this->settings->put([EmailDomains::SETTING => $domains === [] ? null : $domains]);

        $outside = 0;

        if ($domains !== []) {
            User::query()->select(['id', 'email'])->lazyById(500)->each(function (User $user) use ($domains, &$outside): void {
                if (! EmailDomains::match($domains, $user->email)) {
                    $this->sessions->revoke($user);
                    $outside++;
                }
            });
        }

        if ($previous !== $domains) {
            AccessLog::action(AccessEvent::SettingsUpdated, context: array_filter([
                'changed' => ['email_domains'],
                'from' => $previous,
                'to' => $domains,
                'outside' => $outside ?: null,
                'by' => $console ? 'console' : null,
            ], fn (mixed $value): bool => $value !== null));
        }

        return $outside;
    }
}
