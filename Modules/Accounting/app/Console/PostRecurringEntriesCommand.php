<?php

namespace Modules\Accounting\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Services\RecurringEntryService;

class PostRecurringEntriesCommand extends Command
{
    protected $signature = 'accounting:post-recurring-entries
                            {--date= : Run date (YYYY-MM-DD, defaults to today)}
                            {--entity= : Accounting entity ID (defaults to every entity)}
                            {--dry-run : Show what would be generated without writing anything}';

    protected $description = 'Generate the journal entries of due recurring templates (rent, subscriptions, monthly accruals) for the run date.';

    public function handle(RecurringEntryService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : now()->startOfDay();
        $dryRun = (bool) $this->option('dry-run');

        $entities = $this->option('entity')
            ? Entity::where('id', (int) $this->option('entity'))->get()
            : Entity::orderBy('id')->get();

        if ($entities->isEmpty()) {
            $this->error(__('لا يوجد كيان محاسبي بهذا الرقم.'));

            return self::FAILURE;
        }

        foreach ($entities as $entity) {
            $this->newLine();
            $this->info($dryRun
                ? __('مراجعة فقط (dry-run) — القيود المتكررة حتى :date — الكيان: :entity', ['date' => $date->toDateString(), 'entity' => $entity->code])
                : __('توليد القيود المتكررة حتى :date — الكيان: :entity', ['date' => $date->toDateString(), 'entity' => $entity->code]));

            $results = $service->run((int) $entity->id, $date, $dryRun);

            if (empty($results)) {
                $this->info(__('لا توجد قيود متكررة مستحقة.'));
                continue;
            }

            $rows = [];
            $posted = 0;
            $blocked = 0;
            $skipped = 0;
            $messages = [];

            foreach ($results as $result) {
                if ($result['state'] === RecurringEntryService::STATE_POSTED) {
                    $posted++;
                    $label = __('مُرحّل');
                } elseif ($result['state'] === RecurringEntryService::STATE_BLOCKED) {
                    $blocked++;
                    $label = __('محتاج ضبط');
                } elseif ($result['state'] === RecurringEntryService::STATE_READY) {
                    $label = __('جاهز للترحيل');
                } else {
                    $skipped++;
                    $label = __('مستبعد');
                }

                if (!empty($result['message'])) {
                    $messages[(string) $result['message']] = true;
                }

                $rows[] = [
                    $result['id'],
                    $result['name'],
                    $result['reference'],
                    $result['entry_date'] ?: '—',
                    number_format((float) $result['amount'], 3),
                    $label,
                    $result['entry']?->entry_number ?? '',
                ];
            }

            $this->table([
                __('الرقم'),
                __('الاسم'),
                __('المرجع'),
                __('تاريخ القيد'),
                __('المبلغ'),
                __('الحالة'),
                __('القيد'),
            ], $rows);

            if (!empty($messages)) {
                $this->newLine();
                $this->warn(__('رسائل الرفض:'));
                foreach (array_keys($messages) as $message) {
                    $this->line(' - ' . $message);
                }
            }

            $this->newLine();
            $this->info($dryRun
                ? __('مراجعة: :posted جاهز، :blocked محتاج ضبط، :skipped مستبعد.', ['posted' => $posted, 'blocked' => $blocked, 'skipped' => $skipped])
                : __('تم التوليد: :posted قيد، :blocked محتاج ضبط، :skipped مستبعد.', ['posted' => $posted, 'blocked' => $blocked, 'skipped' => $skipped]));
        }

        return self::SUCCESS;
    }
}
