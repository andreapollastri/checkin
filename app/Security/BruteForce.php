<?php

namespace App\Security;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\SecurityBlock;
use App\Models\User;
use App\Notifications\AccountLocked;
use App\Notifications\SecurityAlert;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Brute-force protection, on top of the per-minute rate limits: failed sign-ins (password,
 * authenticator code, code by email, passkey) are counted per account, wherever they come
 * from, and per address, whatever account they try. Past the limit the account is locked, or
 * the address blocked, for a while that doubles at every new lock within a day.
 */
final class BruteForce
{
    /**
     * Counts a failed attempt. The email is the account tried (it may not exist).
     */
    public function failed(?string $email, ?string $ip): void
    {
        $window = max(1, (int) config('checkin.security.window_minutes', 15)) * 60;

        if (is_string($email) && ($email = self::normalize($email)) !== '') {
            $this->count(SecurityBlock::ACCOUNT, $email, (int) config('checkin.security.account_failures', 8), $window);
        }

        if (is_string($ip) && $ip !== '') {
            $this->count(SecurityBlock::ADDRESS, $ip, (int) config('checkin.security.address_failures', 25), $window);
        }
    }

    /**
     * A successful sign-in: the account starts counting again (the address does not).
     */
    public function succeeded(string $email): void
    {
        RateLimiter::clear(self::key(SecurityBlock::ACCOUNT, self::normalize($email)));
    }

    public function accountLockedUntil(?string $email): ?CarbonInterface
    {
        return is_string($email) && $email !== '' ? $this->blockedUntil(SecurityBlock::ACCOUNT, self::normalize($email)) : null;
    }

    public function addressBlockedUntil(?string $ip): ?CarbonInterface
    {
        return is_string($ip) && $ip !== '' ? $this->blockedUntil(SecurityBlock::ADDRESS, $ip) : null;
    }

    /**
     * An administrator lifts a lock (Administration → Security).
     */
    public function lift(SecurityBlock $block): void
    {
        RateLimiter::clear(self::key($block->kind, $block->value));
        $block->forceFill(['blocked_until' => now()])->save();

        AccessLog::action(AccessEvent::Unblocked, $block->kind === SecurityBlock::ACCOUNT ? User::query()->where('email', $block->value)->first() : null, context: [
            'kind' => $block->kind,
            'value' => $block->kind === SecurityBlock::ADDRESS ? $block->value : null,
        ]);
    }

    private function blockedUntil(string $kind, string $value): ?CarbonInterface
    {
        $block = SecurityBlock::query()->where('kind', $kind)->where('value', $value)->first();

        return $block !== null && $block->isActive() ? $block->blocked_until : null;
    }

    private function count(string $kind, string $value, int $limit, int $window): void
    {
        $key = self::key($kind, $value);
        RateLimiter::hit($key, $window);

        if ($limit > 0 && RateLimiter::attempts($key) >= $limit) {
            RateLimiter::clear($key);
            $this->block($kind, $value, $limit);
        }
    }

    private function block(string $kind, string $value, int $failures): void
    {
        $block = SecurityBlock::query()->firstOrNew(['kind' => $kind, 'value' => $value]);

        // Again within a day of the previous lock: twice as long.
        $level = $block->exists && $block->blocked_until->greaterThan(now()->subDay()) ? $block->level + 1 : 1;
        $minutes = min(
            max(1, (int) config('checkin.security.max_lock_minutes', 1440)),
            max(1, (int) config('checkin.security.lock_minutes', 5)) * (2 ** min($level - 1, 16)),
        );

        $block->forceFill([
            'level' => $level,
            'failures' => $failures,
            'blocked_until' => now()->addMinutes($minutes),
        ])->save();

        try {
            $this->announce($block, $minutes);
        } catch (Throwable $exception) {
            // A mail server that is down must not unlock anything nor break the page.
            report($exception);
        }
    }

    private function announce(SecurityBlock $block, int $minutes): void
    {
        $user = $block->kind === SecurityBlock::ACCOUNT ? User::query()->where('email', $block->value)->first() : null;
        $event = $block->kind === SecurityBlock::ACCOUNT ? AccessEvent::AccountLocked : AccessEvent::AddressBlocked;

        $entry = AccessLog::record($event, $user, context: ['minutes' => $minutes, 'level' => $block->level], email: $block->kind === SecurityBlock::ACCOUNT ? $block->value : null);

        if ($user !== null && config('checkin.security.notify_locked_account', true)) {
            $user->notify(new AccountLocked($entry, $minutes));
        }

        if (config('checkin.security.alert_administrators', true)) {
            $administrators = User::query()->where('role', 'admin')->whereNull('suspended_at')->get();

            // One alert per account or address and hour: an attack does not become a flood of email.
            if ($administrators->isNotEmpty() && RateLimiter::attempt('security-alert:'.$block->kind.':'.sha1($block->value), 1, fn (): bool => true, 3600)) {
                Notification::send($administrators, new SecurityAlert($entry, $block, $minutes));
            }
        }
    }

    private static function key(string $kind, string $value): string
    {
        return 'brute-force:'.$kind.':'.sha1($value);
    }

    private static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }
}
