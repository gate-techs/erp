<?php

namespace Modules\Accounting\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Accounting\Services\DeferredRevenueRecognitionService;

class RecognizeDeferredRevenuesCommand extends Command
{
    protected $signature = 'accounting:recognize-deferred-revenues
                            {--date= : Date to evaluate recognition rules for (YYYY-MM-DD, defaults to today)}
                            {--entity= : Limit execution to a specific accounting entity ID}
                            {--all : Ignore schedule date and run all active rules with available balance}';

    protected $description = 'Automatically recognize due deferred revenue rules into actual revenue journal entries.';

    public function handle(DeferredRevenueRecognitionService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now();
        $entityId = $this->option('entity') ? (int) $this->option('entity') : null;
        $ignoreSchedule = (bool) $this->option('all');

        $this->info("Running deferred revenue recognition for {$date->toDateString()}...");

        $summary = $service->runDueRules($date, $entityId, 'scheduled', null, $ignoreSchedule);

        $this->info("Completed: {$summary['processed']} recognized, {$summary['skipped']} skipped, {$summary['failed']} failed.");

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
