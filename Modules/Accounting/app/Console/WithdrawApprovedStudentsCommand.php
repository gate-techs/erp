<?php

namespace Modules\Accounting\Console;

use Illuminate\Console\Command;
use Modules\Accounting\Services\WithdrawnStudentsService;

class WithdrawApprovedStudentsCommand extends Command
{
    protected $signature = 'accounting:withdraw-approved-students';

    protected $description = 'Mark as withdrawn the students whose approved withdrawal date has come (تطبيق طلبات الانسحاب المعتمدة).';

    public function handle(WithdrawnStudentsService $service): int
    {
        $this->info("Requests applied: {$service->applyDue()}");

        return self::SUCCESS;
    }
}
