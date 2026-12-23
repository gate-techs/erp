<?php

namespace Modules\Accounting\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Accounting\Services\PrepaidExpenseService;

class AmortizePrepaidExpensesCommand extends Command
{
    protected $signature = 'accounting:amortize-prepaid-expenses
                            {--date= : Run date (YYYY-MM-DD, defaults to today)}
                            {--entity= : Accounting entity ID (defaults to every entity)}';

    protected $description = 'Post the due monthly installments of prepaid expense schedules (إطفاء المصروفات المقدمة).';

    public function handle(PrepaidExpenseService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : now()->startOfDay();
        $entityId = $this->option('entity') ? (int) $this->option('entity') : null;

        $runs = $service->runDue($date, $entityId);

        if (empty($runs)) {
            $this->info(__('لا توجد أقساط مصروفات مقدمة مستحقة حتى :date.', ['date' => $date->toDateString()]));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($runs as $run) {
            foreach ($run['results'] as $result) {
                $rows[] = [
                    $run['schedule']->id,
                    $run['schedule']->name,
                    $result['seq'],
                    $result['state'] === 'posted' ? __('مُرحّل') : __('متوقف'),
                    $result['entry']?->entry_number ?? '',
                    $result['message'] ?? '',
                ];
            }
        }

        $this->table([__('الجدولة'), __('الاسم'), __('القسط'), __('الحالة'), __('القيد'), __('ملاحظة')], $rows);

        return self::SUCCESS;
    }
}
