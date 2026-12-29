<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the administrators: the nightly check of the audit log found entries changed, removed or
 * written without a digest (App\Audit\AuditChain).
 */
class AuditLogTampered extends Notification
{
    use Queueable;

    /**
     * @param  array{entries: int, sealed: int, pending: int, redacted: int, unsigned: list<int>, altered: list<int>, broken: list<int>}  $report
     */
    public function __construct(public array $report) {}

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
            ->error()
            ->subject('['.config('app.name').'] '.__('The audit log does not add up'))
            ->line(__('The nightly check of the audit log found entries that were changed, removed or written by something other than :app.', ['app' => config('app.name')]))
            ->line(__('Content changed: :count', ['count' => count($this->report['altered'])]))
            ->line(__('Chain broken (an entry removed before): :count', ['count' => count($this->report['broken'])]))
            ->line(__('Written without a digest: :count', ['count' => count($this->report['unsigned'])]))
            ->line(__('Run "php artisan checkin:audit" on the server for the entries, and compare with the copy your log collector holds. Treat it as an incident until explained.'))
            ->action(__('Open the audit log'), route('admin.access-logs.index'));
    }
}
