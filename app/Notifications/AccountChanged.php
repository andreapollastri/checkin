<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person: something that guards their account changed — the password, the e-mail address,
 * the second factors. Whoever did it at their keyboard is told nothing new; whoever did not learns
 * it in time to act.
 */
class AccountChanged extends Notification
{
    use Queueable;

    public const string PASSWORD = 'password';

    public const string EMAIL = 'email';

    public const string SECOND_FACTORS_RESET = 'second_factors_reset';

    /**
     * @param  string|null  $address  where it was done from, when the person did it themselves
     * @param  string|null  $detail  the new e-mail address, for a change of address
     */
    public function __construct(public string $kind, public ?string $address = null, public ?string $detail = null, public bool $byAdministrator = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');

        [$subject, $line] = match ($this->kind) {
            self::EMAIL => [
                __('The e-mail address of your :app account was changed', ['app' => $app]),
                __('The address of your account is now :email. This message is the last one sent to the previous address.', ['email' => (string) $this->detail]),
            ],
            self::SECOND_FACTORS_RESET => [
                __('The second factors of your :app account were reset', ['app' => $app]),
                __('An administrator removed the authenticator app, the passkeys and the codes by email of your account, and signed it out everywhere. Sign in with your password and set them up again in Settings → Security.'),
            ],
            default => [
                __('The password of your :app account was changed', ['app' => $app]),
                $this->byAdministrator
                    ? __('An administrator chose a new password for your account, and it was signed out everywhere.')
                    : __('The password of your account was changed, and its other sessions were closed.'),
            ],
        };

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting(__('Hello :name,', ['name' => data_get($notifiable, 'name', '')]))
            ->line($line)
            ->line(__('When: :when', ['when' => now()->toDayDateTimeString().' UTC']));

        if ($this->address !== null) {
            $message->line(__('From: :address', ['address' => $this->address]));
        }

        return $message->line(__('If it was you, there is nothing to do. If it was not, choose a new password from the sign-in page ("Forgot your password?") and tell an administrator.'));
    }
}
