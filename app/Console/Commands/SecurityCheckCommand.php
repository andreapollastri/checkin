<?php

namespace App\Console\Commands;

use App\Security\Posture;
use Illuminate\Console\Command;

class SecurityCheckCommand extends Command
{
    protected $signature = 'checkin:security-check {--json : Print the findings as JSON}';

    protected $description = 'Read the configuration of this installation as an auditor would; fails on anything critical';

    public function handle(Posture $posture): int
    {
        $findings = $posture->findings();
        $critical = count(array_filter($findings, fn (array $finding): bool => $finding['level'] === Posture::CRITICAL));

        if ($this->option('json')) {
            $this->line((string) json_encode($findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $critical > 0 ? self::FAILURE : self::SUCCESS;
        }

        if ($findings === []) {
            $this->components->info('Nothing to report.');

            return self::SUCCESS;
        }

        foreach ($findings as $finding) {
            match ($finding['level']) {
                Posture::CRITICAL => $this->components->error($finding['title']),
                Posture::WARNING => $this->components->warn($finding['title']),
                default => $this->components->info($finding['title']),
            };

            $this->line('  '.$finding['detail']);
            $this->newLine();
        }

        return $critical > 0 ? self::FAILURE : self::SUCCESS;
    }
}
