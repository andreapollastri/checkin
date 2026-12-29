<?php

namespace App\Console\Commands;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use Illuminate\Console\Command;

class PruneAccountsCommand extends Command
{
    protected $signature = 'checkin:prune-accounts {--dry-run : Say how many accounts would be deleted, and delete none}';

    protected $description = 'Delete the accounts that never confirmed their e-mail address within CHECKIN_UNVERIFIED_RETENTION_DAYS';

    public function handle(): int
    {
        $days = (int) config('checkin.retention.unverified_days', 0);

        if ($days <= 0) {
            $this->components->info('Unverified accounts are kept (CHECKIN_UNVERIFIED_RETENTION_DAYS is 0).');

            return self::SUCCESS;
        }

        // Somebody who registered and never came back; never an administrator, never an account that signed in.
        $query = User::query()
            ->whereNull('email_verified_at')
            ->whereNull('last_login_at')
            ->where('role', '!=', 'admin')
            ->where('created_at', '<', now()->subDays($days));

        if ($this->option('dry-run')) {
            $this->components->info($query->count().' accounts would be deleted.');

            return self::SUCCESS;
        }

        $deleted = 0;

        $query->lazyById(200)->each(function (User $user) use (&$deleted): void {
            $alias = AccessLog::alias($user);
            $user->delete();
            AccessLog::record(AccessEvent::AccountDeleted, context: ['account' => $alias, 'by' => 'retention']);
            $deleted++;
        });

        $this->components->info("{$deleted} unverified accounts deleted.");

        return self::SUCCESS;
    }
}
