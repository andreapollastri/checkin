<?php

namespace App\Notifications;

use App\Models\AccessLog;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the person: a sign-in from a browser or a place their account had not used lately.
 */
class NewSignIn extends Notification
{
    use Queueable;

    public function __construct(public AccessLog $entry) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $method = (string) ($this->entry->context['method'] ?? 'password');

        return (new MailMessage)
            ->subject(__('New sign-in to your :app account', ['app' => config('app.name')]))
            ->greeting(__('Hello :name,', ['name' => data_get($notifiable, 'name')]))
            ->line(__('Your account was used from a browser or a place it had not used lately.'))
            ->line(__('When: :when', ['when' => $this->entry->created_at->toDayDateTimeString().' UTC']))
            ->line(__('Address: :address', ['address' => $this->entry->ip_address ?? __('unknown')]))
            ->line(__('Browser: :agent', ['agent' => $this->entry->user_agent ?? __('unknown')]))
            ->line(__('With: :method', ['method' => $method]))
            ->action(__('This was not me'), $this->entry->reportUrl())
            ->line(__('If it was you, there is nothing to do.'));
    }
}
