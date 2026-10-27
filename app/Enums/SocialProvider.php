<?php

namespace App\Enums;

use Illuminate\Support\Str;
use Laravel\Socialite\AbstractUser;

/**
 * The external identity providers people may sign in with (Laravel Socialite).
 *
 * A provider is enabled when its client id and secret are configured in
 * config/services.php; nothing appears on the login page otherwise.
 */
enum SocialProvider: string
{
    case Google = 'google';
    case GitHub = 'github';
    case Microsoft = 'microsoft';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::GitHub => 'GitHub',
            self::Microsoft => 'Microsoft',
        };
    }

    public function isEnabled(): bool
    {
        return filled(config("services.{$this->value}.client_id"))
            && filled(config("services.{$this->value}.client_secret"));
    }

    /**
     * @return list<self>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::cases(), fn (self $provider): bool => $provider->isEnabled()));
    }

    /**
     * The e-mail address the provider vouches for, or null when it does not.
     *
     * Google states it in "email_verified"; Socialite asks GitHub for verified
     * addresses only. Microsoft returns the user principal name, which tenant
     * administrators can set to any address: it is never trusted.
     */
    public function verifiedEmail(AbstractUser $identity): ?string
    {
        $email = $identity->getEmail();

        if (blank($email)) {
            return null;
        }

        $verified = match ($this) {
            self::Google => filter_var($identity->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
            self::GitHub => true,
            self::Microsoft => false,
        };

        return $verified ? Str::lower($email) : null;
    }
}
