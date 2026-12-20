<?php

namespace App\Console\Commands;

use App\Support\SecurityAudit;
use Illuminate\Console\Command;

class SecurityCheck extends Command
{
    protected $signature = 'security:check';

    protected $description = 'Check that the configuration is safe for a production release';

    public function handle(SecurityAudit $audit): int
    {
        $failed = 0;

        foreach ($audit->run() as $row) {
            if ($row['ok']) {
                $this->line('<info>PASS</info>  ' . $row['name']);
            } else {
                $failed++;
                $this->line('<error>FAIL</error>  ' . $row['name'] . '  (' . $row['detail'] . ')');
            }
        }

        $this->newLine();
        $failed === 0 ? $this->info('Configuration is release-ready.') : $this->error("$failed check(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
