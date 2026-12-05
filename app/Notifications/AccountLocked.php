<?php

namespace App\Notifications;

use App\Models\AccessLog;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person: too many failed sign-ins locked their account for a while.
 */
class AccountLocked extends Notification
{
    use Queueable;

    public function __construct(public AccessLog $entry, public int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your :app account was locked', ['app' => config('app.name')]))
            ->greeting(__('Hello :name,', ['name' => data_get($notifiable, 'name')]))
            ->line(__('Somebody typed the wrong password or code for your account too many times, so it is locked for :minutes minutes.', ['minutes' => $this->minutes]))
            ->line(__('Last attempt from :address, :when.', ['address' => $this->entry->ip_address ?? __('an unknown address'), 'when' => $this->entry->created_at->toDayDateTimeString().' UTC']))
            ->action(__('This was not me'), $this->entry->reportUrl())
            ->line(__('If it was you, wait and try again, or reset your password. If it was not, report it: every session and app token of your account is signed out, and a link to choose a new password is sent to you.'));
    }
}
