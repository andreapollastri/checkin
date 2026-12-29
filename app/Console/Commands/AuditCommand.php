<?php

namespace App\Console\Commands;

use App\Audit\AuditChain;
use App\Models\User;
use App\Notifications\AuditLogTampered;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AuditCommand extends Command
{
    protected $signature = 'checkin:audit
        {action=verify : verify (seal what is pending, then check every entry) or seal}
        {--alert : Tell the administrators by email when the log does not add up (the nightly run)}
        {--json : Print the report as JSON}';

    protected $description = 'Seal the audit log and check that no entry was changed, added or removed';

    public function handle(AuditChain $chain): int
    {
        if ($this->argument('action') === 'seal') {
            $sealed = $chain->seal();

            if ($sealed > 0 || $this->output->isVerbose()) {
                $this->line("{$sealed} entries sealed.");
            }

            return self::SUCCESS;
        }

        if ($this->argument('action') !== 'verify') {
            $this->error('Usage: checkin:audit verify [--alert] [--json] | seal');

            return self::INVALID;
        }

        // Everything written so far is sealed first: what is checked is the whole log.
        while ($chain->seal() > 0) {
            //
        }

        $report = $chain->verify();
        $intact = $report['altered'] === [] && $report['broken'] === [] && $report['unsigned'] === [];

        if ($this->option('json')) {
            $this->line((string) json_encode($report + ['intact' => $intact], JSON_PRETTY_PRINT));
        } else {
            $this->components->twoColumnDetail('Entries', (string) $report['entries']);
            $this->components->twoColumnDetail('Sealed', (string) $report['sealed']);
            $this->components->twoColumnDetail('Waiting to be sealed', (string) $report['pending']);
            $this->components->twoColumnDetail('Redacted (deleted accounts, GDPR art. 17)', (string) $report['redacted']);
            $this->components->twoColumnDetail('Content changed after it was written', self::ids($report['altered']));
            $this->components->twoColumnDetail('Chain broken (an entry removed or re-ordered before)', self::ids($report['broken']));
            $this->components->twoColumnDetail('Written without a digest', self::ids($report['unsigned']));
        }

        if ($intact) {
            if (! $this->option('json')) {
                $this->components->info('The audit log is intact.');
            }

            return self::SUCCESS;
        }

        Log::critical('The audit log does not add up.', $report);

        if ($this->option('alert')) {
            $administrators = User::query()->where('role', 'admin')->whereNull('suspended_at')->get();
            rescue(fn () => Notification::send($administrators, new AuditLogTampered($report)));
        }

        if (! $this->option('json')) {
            $this->components->error('The audit log was tampered with, or damaged: see the entries above.');
        }

        return self::FAILURE;
    }

    /**
     * @param  list<int>  $ids
     */
    private static function ids(array $ids): string
    {
        return $ids === [] ? 'none' : count($ids).' (#'.implode(', #', array_slice($ids, 0, 10)).(count($ids) > 10 ? ', …' : '').')';
    }
}
