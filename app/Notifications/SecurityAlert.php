<?php

namespace App\Notifications;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\SecurityBlock;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the administrators: an account locked, an address blocked, or a person who reported a
 * sign-in that was not theirs.
 */
class SecurityAlert extends Notification
{
    use Queueable;

    /**
     * @param  string|null  $headline  what happened, for the alerts that are not about a lock or a report
     */
    public function __construct(public AccessLog $entry, public ?SecurityBlock $block = null, public ?int $minutes = null, public ?string $headline = null) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->headline ?? match ($this->entry->event) {
            AccessEvent::DomainChanged => __('The address of :app changed: :from → :to', [
                'app' => config('app.name'),
                'from' => (string) ($this->entry->context['from'] ?? '?'),
                'to' => (string) ($this->entry->context['to'] ?? '?'),
            ]),
            AccessEvent::AccountLocked => __('Account locked: :email', ['email' => $this->entry->email]),
            AccessEvent::AddressBlocked => __('Address blocked: :address', ['address' => $this->block?->value]),
            AccessEvent::Reported => __('Sign-in reported as not theirs: :email', ['email' => $this->entry->email]),
            default => $this->entry->event->label(),
        };

        $message = (new MailMessage)
            ->subject('['.config('app.name').'] '.$subject)
            ->line($subject);

        if ($this->block !== null) {
            $message->line(__(':failures failed attempts; blocked for :minutes minutes (lock number :level within a day).', [
                'failures' => $this->block->failures,
                'minutes' => (int) $this->minutes,
                'level' => $this->block->level,
            ]));
        }

        if ($this->entry->event === AccessEvent::Reported) {
            $message->line(__('Their sessions and app tokens were signed out, and a link to choose a new password was sent to them.'));
        }

        if ($this->entry->event === AccessEvent::DomainChanged) {
            $message->line(__('The issuer the applications trust and the address passkeys are bound to changed with it: update the applications, and expect people to add their passkeys again. If nobody meant this, go back with "php artisan checkin:domain --reset" and look at the audit log.'));
        }

        if ($this->entry->actor !== null) {
            $message->line(__('By: :name', ['name' => $this->entry->actor->name.' <'.$this->entry->actor->email.'>']));
        }

        return $message
            ->line(__('From :address, :when.', ['address' => $this->entry->ip_address ?? __('an unknown address'), 'when' => $this->entry->created_at->toDayDateTimeString().' UTC']))
            ->action(__('Open the security page'), route('admin.security'));
    }
}
