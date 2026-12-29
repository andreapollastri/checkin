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
    case TwoFactorFailed = 'two_factor_failed';
    case EmailCodesEnabled = 'email_codes_enabled';
    case EmailCodesDisabled = 'email_codes_disabled';
    case NewDevice = 'new_device';
    case AccountLocked = 'account_locked';
    case AddressBlocked = 'address_blocked';
    case Unblocked = 'unblocked';
    case Reported = 'reported';
    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserDeleted = 'user_deleted';
    case UserSuspended = 'user_suspended';
    case UserReactivated = 'user_reactivated';
    case ClientCreated = 'client_created';
    case ClientUpdated = 'client_updated';
    case ClientDeleted = 'client_deleted';
    case SecretRegenerated = 'secret_regenerated';
    case Exported = 'exported';
    case PasswordChanged = 'password_changed';
    case EmailChanged = 'email_changed';
    case ProfileUpdated = 'profile_updated';
    case DataExported = 'data_exported';
    case AccountDeleted = 'account_deleted';
    case SessionsRevoked = 'sessions_revoked';
    case SecondFactorsReset = 'second_factors_reset';
    case PasswordLinkSent = 'password_link_sent';
    case SettingsUpdated = 'settings_updated';
    case DomainChanged = 'domain_changed';
    case UpdateRequested = 'update_requested';
    case UpdateSettingsChanged = 'update_settings_changed';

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
            self::TwoFactorFailed => 'Second factor failed',
            self::EmailCodesEnabled => 'Codes by email on',
            self::EmailCodesDisabled => 'Codes by email off',
            self::NewDevice => 'New device',
            self::AccountLocked => 'Account locked',
            self::AddressBlocked => 'Address blocked',
            self::Unblocked => 'Unblocked',
            self::Reported => 'Reported as not me',
            self::UserCreated => 'Person added',
            self::UserUpdated => 'Person changed',
            self::UserDeleted => 'Person deleted',
            self::UserSuspended => 'Person suspended',
            self::UserReactivated => 'Person reactivated',
            self::ClientCreated => 'Application registered',
            self::ClientUpdated => 'Application changed',
            self::ClientDeleted => 'Application deleted',
            self::SecretRegenerated => 'Secret regenerated',
            self::Exported => 'Audit log exported',
            self::PasswordChanged => 'Password changed',
            self::EmailChanged => 'E-mail changed',
            self::ProfileUpdated => 'Profile changed',
            self::DataExported => 'Own data exported',
            self::AccountDeleted => 'Account deleted',
            self::SessionsRevoked => 'Signed out everywhere',
            self::SecondFactorsReset => 'Second factors reset',
            self::PasswordLinkSent => 'Password link sent',
            self::SettingsUpdated => 'Branding changed',
            self::DomainChanged => 'Domain changed',
            self::UpdateRequested => 'Update requested',
            self::UpdateSettingsChanged => 'Update settings changed',
        };
    }

    /** A Flux badge color. */
    public function color(): string
    {
        return match ($this) {
            self::Login, self::TokenIssued, self::AppAuthorized => 'emerald',
            self::Failed, self::Lockout, self::AppDenied, self::TwoFactorFailed, self::AccountLocked, self::AddressBlocked, self::Reported => 'red',
            self::TwoFactorDisabled, self::PasskeyDeleted, self::SocialDisconnected, self::EmailCodesDisabled, self::NewDevice, self::UserSuspended, self::UserDeleted, self::ClientDeleted, self::SecretRegenerated,
            self::PasswordChanged, self::EmailChanged, self::AccountDeleted, self::SessionsRevoked, self::SecondFactorsReset, self::DomainChanged => 'amber',
            self::UserCreated, self::UserUpdated, self::UserReactivated, self::ClientCreated, self::ClientUpdated, self::Unblocked, self::Exported,
            self::ProfileUpdated, self::DataExported, self::PasswordLinkSent, self::SettingsUpdated, self::UpdateRequested, self::UpdateSettingsChanged => 'sky',
            default => 'zinc',
        };
    }

    /**
     * Something an administrator did, rather than a sign-in or a change to one's own account.
     */
    public function isAdministrative(): bool
    {
        return in_array($this, [
            self::UserCreated, self::UserUpdated, self::UserDeleted, self::UserSuspended, self::UserReactivated,
            self::ClientCreated, self::ClientUpdated, self::ClientDeleted, self::SecretRegenerated, self::Unblocked, self::Exported,
            self::SecondFactorsReset, self::PasswordLinkSent, self::SettingsUpdated, self::DomainChanged, self::UpdateRequested, self::UpdateSettingsChanged,
        ], true);
    }

    /**
     * A failed or suspicious attempt: what the brute-force protection and the alerts look at.
     */
    public function isFailure(): bool
    {
        return in_array($this, [self::Failed, self::Lockout, self::TwoFactorFailed, self::AccountLocked, self::AddressBlocked, self::AppDenied], true);
    }

    /**
     * @return list<self>
     */
    public static function administrative(): array
    {
        return array_values(array_filter(self::cases(), fn (self $event): bool => $event->isAdministrative()));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $event): string => $event->label(), self::cases()));
    }
}
