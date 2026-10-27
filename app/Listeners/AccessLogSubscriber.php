<?php

namespace App\Listeners;

use App\Enums\AccessEvent;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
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

        AccessLog::record(AccessEvent::Login, $event->user, context: array_filter([
            'remember' => $event->remember ?: null,
            'method' => $this->loginMethod(),
        ]));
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
            is_string($via) && $request->routeIs('social.callback', 'two-factor.login.store') => $via,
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

        AccessLog::record(
            AccessEvent::Failed,
            $event->user instanceof User ? $event->user : null,
            email: isset($event->credentials['email']) ? (string) $event->credentials['email'] : null,
        );
    }

    public function onLockout(Lockout $event): void
    {
        AccessLog::record(AccessEvent::Lockout, email: $event->request->input('email'), request: $event->request);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            AccessLog::record(AccessEvent::PasswordReset, $event->user);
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
