<?php

namespace Modules\Accounting\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Accounting\Services\FixedAssetService;

class DepreciateFixedAssetsCommand extends Command
{
    protected $signature = 'accounting:depreciate-fixed-assets
                            {--date= : Process due depreciations up to this date (YYYY-MM-DD, defaults to today)}
                            {--entity= : Limit execution to a specific accounting entity ID}';

    protected $description = 'Automatically generate monthly depreciation journal entries for active fixed assets.';

    public function handle(FixedAssetService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now();
        $entityId = $this->option('entity') ? (int) $this->option('entity') : null;

        $this->info("Running fixed asset depreciation up to {$date->toDateString()}...");

        $summary = $service->runDueDepreciations($date, $entityId);

        $this->info("Completed: {$summary['processed']} processed, {$summary['failed']} failed.");

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
