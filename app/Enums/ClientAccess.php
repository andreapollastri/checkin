<?php

namespace App\Enums;

/**
 * Who may sign in to an application.
 */
enum ClientAccess: string
{
    case Everyone = 'everyone';
    case Assigned = 'assigned';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => 'Everyone',
            self::Assigned => 'Assigned people only',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Everyone => 'Any active Checkin account can sign in.',
            self::Assigned => 'Only the people listed on the application can sign in.',
        };
    }

    /** A Flux badge color. */
    public function color(): string
    {
        return match ($this) {
            self::Everyone => 'sky',
            self::Assigned => 'zinc',
        };
    }
}
