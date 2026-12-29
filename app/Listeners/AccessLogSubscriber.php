<?php

namespace App\Listeners;

use App\Auth\AuthenticationMethods;
use App\Enums\AccessEvent;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\NewSignIn;
use App\Security\AccountSessions;
use App\Security\BruteForce;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passport\Events\AccessTokenCreated;

/**
 * Writes the access log from the authentication events of Laravel, Fortify,
 * Passkeys and Passport.
 */
class AccessLogSubscriber
{
    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            PasswordReset::class => 'onPasswordReset',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'onTwoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
            PasskeyRegistered::class => 'onPasskeyRegistered',
            PasskeyDeleted::class => 'onPasskeyDeleted',
            AccessTokenCreated::class => 'onAccessTokenCreated',
        ];
    }

    public function onLogin(Login $event): void
    {
        if (! $event->user instanceof User || $event->guard !== 'web') {
            return;
        }

        // "auth_time" in ID tokens; updated quietly so "updated_at" keeps meaning a profile change.
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        $method = $this->loginMethod();
        $request = request();

        // How the person proved who they are: the `amr` and `auth_time` of the ID tokens.
        AuthenticationMethods::remember($request, $method);

        // A sign-in made at the keyboard, just now, is also the confirmation the sensitive pages ask
        // for. A session brought back by "remember me" is not: those pages ask again.
        if ($request->hasSession() && $request->routeIs('login.store', 'two-factor.login.store', 'email-code.store', 'two-factor.passkey', 'passkey.login', 'social.callback')) {
            $request->session()->passwordConfirmed();
        }
        app(BruteForce::class)->succeeded($event->user->email);

        $knownDevice = $this->isKnownDevice($event->user, $request->ip(), $request->userAgent());

        $entry = AccessLog::record(AccessEvent::Login, $event->user, context: array_filter([
            'remember' => $event->remember ?: null,
            'method' => $method,
            'amr' => AuthenticationMethods::of($request),
        ]));

        // A browser or a place not seen lately: the person hears of it, with a "this was not me" link.
        if ($knownDevice === false && config('checkin.security.notify_new_device', true)) {
            AccessLog::record(AccessEvent::NewDevice, $event->user, context: ['login' => $entry->getKey()]);

            rescue(fn () => $event->user->notify(new NewSignIn($entry)));
        }
    }

    /**
     * Null for the first sign-in ever (nothing to compare with), else whether this browser signed in
     * from this network (IPv4 /24, IPv6 /48) in the last 90 days.
     */
    private function isKnownDevice(User $user, ?string $ip, ?string $agent): ?bool
    {
        $previous = AccessLog::query()
            ->where('user_id', $user->getKey())
            ->where('event', AccessEvent::Login->value)
            ->where('created_at', '>=', now()->subDays(90))
            ->latest('id')
            ->limit(200)
            ->get(['ip_address', 'user_agent']);

        if ($previous->isEmpty()) {
            return $user->accessLogs()->where('event', AccessEvent::Login->value)->exists() ? false : null;
        }

        $network = self::network($ip);

        return $previous->contains(fn (AccessLog $login): bool => $login->user_agent === ($agent === null ? null : mb_substr($agent, 0, 512))
            && self::network($login->ip_address) === $network);
    }

    private static function network(?string $ip): ?string
    {
        if ($ip === null) {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return (string) preg_replace('/\.\d+$/', '.0', $ip);
        }

        return ($packed = @inet_pton($ip)) === false ? $ip : bin2hex(substr($packed, 0, 6));
    }

    /**
     * "passkey", "password", or the provider ("google", "github", "microsoft") when the
     * sign-in started there, including when it ends at the two-factor challenge.
     */
    private function loginMethod(): string
    {
        $request = request();
        $via = $request->hasSession() ? $request->session()->pull(SocialLoginController::VIA) : null;

        return match (true) {
            $request->routeIs('passkey.login') => 'passkey',
            is_string($via) && $request->routeIs('social.callback', 'two-factor.login.store', 'email-code.store', 'two-factor.passkey') => $via,
            default => 'password',
        };
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User && $event->guard === 'web') {
            AccessLog::record(AccessEvent::Logout, $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        $email = isset($event->credentials['email']) ? (string) $event->credentials['email'] : null;

        AccessLog::record(
            AccessEvent::Failed,
            $event->user instanceof User ? $event->user : null,
            email: $email,
        );

        app(BruteForce::class)->failed($email, request()->ip());
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        AccessLog::record(AccessEvent::TwoFactorFailed, $event->user, context: ['method' => 'app']);
        app(BruteForce::class)->failed($event->user->email, request()->ip());
    }

    public function onLockout(Lockout $event): void
    {
        AccessLog::record(AccessEvent::Lockout, email: $event->request->input('email'), request: $event->request);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        AccessLog::record(AccessEvent::PasswordReset, $event->user);

        // Whoever held the old password is out, everywhere: browsers, "remember me", the tokens of the applications.
        app(AccountSessions::class)->revoke($event->user);

        // An invitation is the first password of an account: there is nothing to warn about.
        if ($event->user->last_login_at !== null) {
            rescue(fn () => $event->user->notify(new AccountChanged(AccountChanged::PASSWORD, request()->ip())));
        }
    }

    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        AccessLog::record(AccessEvent::TwoFactorEnabled, $event->user);
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        AccessLog::record(AccessEvent::TwoFactorDisabled, $event->user);
    }

    public function onPasskeyRegistered(PasskeyRegistered $event): void
    {
        if ($event->user instanceof User) {
            AccessLog::record(AccessEvent::PasskeyRegistered, $event->user, context: ['passkey' => $event->passkey->name]);
        }
    }

    public function onPasskeyDeleted(PasskeyDeleted $event): void
    {
        if ($event->user instanceof User) {
            AccessLog::record(AccessEvent::PasskeyDeleted, $event->user, context: ['passkey' => $event->passkey->name]);
        }
    }

    public function onAccessTokenCreated(AccessTokenCreated $event): void
    {
        $user = $event->userId ? User::query()->find($event->userId) : null;
        $client = Client::query()->find($event->clientId);

        AccessLog::record(AccessEvent::TokenIssued, $user, $client, ['token_id' => $event->tokenId]);
    }
}
