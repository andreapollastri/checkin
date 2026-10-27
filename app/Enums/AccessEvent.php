<?php

namespace App\Enums;

enum AccessEvent: string
{
    case Login = 'login';
    case Logout = 'logout';
    case Failed = 'failed';
    case Lockout = 'lockout';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case PasskeyRegistered = 'passkey_registered';
    case PasskeyDeleted = 'passkey_deleted';
    case PasswordReset = 'password_reset';
    case SocialConnected = 'social_connected';
    case SocialDisconnected = 'social_disconnected';
    case AppAuthorized = 'app_authorized';
    case AppDenied = 'app_denied';
    case TokenIssued = 'token_issued';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Signed in',
            self::Logout => 'Signed out',
            self::Failed => 'Failed sign-in',
            self::Lockout => 'Locked out',
            self::TwoFactorEnabled => '2FA enabled',
            self::TwoFactorDisabled => '2FA disabled',
            self::PasskeyRegistered => 'Passkey added',
            self::PasskeyDeleted => 'Passkey removed',
            self::PasswordReset => 'Password reset',
            self::SocialConnected => 'Account connected',
            self::SocialDisconnected => 'Account disconnected',
            self::AppAuthorized => 'App authorized',
            self::AppDenied => 'App access denied',
            self::TokenIssued => 'Token issued',
        };
    }

    /** A Flux badge color. */
    public function color(): string
    {
        return match ($this) {
            self::Login, self::TokenIssued, self::AppAuthorized => 'emerald',
            self::Failed, self::Lockout, self::AppDenied => 'red',
            self::TwoFactorDisabled, self::PasskeyDeleted, self::SocialDisconnected => 'amber',
            default => 'zinc',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $event): string => $event->label(), self::cases()));
    }
}
