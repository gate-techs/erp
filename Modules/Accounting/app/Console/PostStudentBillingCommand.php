<?php

namespace Modules\Accounting\Console;

use Illuminate\Console\Command;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Services\StudentBillingPostingService;
use Throwable;

class PostStudentBillingCommand extends Command
{
    protected $signature = 'accounting:post-student-billing
                            {--entity= : Accounting entity ID (defaults to every entity)}
                            {--type=all : fees, packages, products or all}
                            {--date= : Only movements dated on or before this date (YYYY-MM-DD)}
                            {--limit=500 : Maximum number of movements to review per entity}
                            {--dry-run : Review what would be posted without writing anything}';

    protected $description = "Post unposted student collections (fees, installments, packages, store orders) using the configured routing rules. Read-only on the other system's tables: entries are written in the accounting tables only.";

    public function handle(StudentBillingPostingService $service): int
    {
        $type = (string) $this->option('type');
        $allowed = ['all', StudentBillingPostingService::TYPE_FEES, StudentBillingPostingService::TYPE_PACKAGES, StudentBillingPostingService::TYPE_PRODUCTS];

        if (!in_array($type, $allowed, true)) {
            $this->error(__('النوع :type غير معروف. استخدم: fees أو packages أو products أو all.', ['type' => $type]));

            return self::FAILURE;
        }

        $entities = $this->resolveEntities();

        if ($entities->isEmpty()) {
            $this->error(__('لا يوجد كيان محاسبي بهذا الرقم.'));

            return self::FAILURE;
        }

        foreach ($entities as $entity) {
            $this->runForEntity($service, $entity, $type);
        }

        return self::SUCCESS;
    }

    protected function runForEntity(StudentBillingPostingService $service, Entity $entity, string $type): void
    {
        $dryRun = (bool) $this->option('dry-run');
        $upToDate = $this->option('date') ?: null;
        $limit = max(1, (int) $this->option('limit'));

        $this->newLine();
        $this->info($dryRun
            ? __('مراجعة فقط (dry-run) — لن يُكتب أي قيد. الكيان: :entity', ['entity' => $entity->code])
            : __('ترحيل حركات الطلاب غير المرحّلة — الكيان: :entity (قراءة فقط من جداول النظام الآخر)', ['entity' => $entity->code]));

        $sources = $service->availableSources();
        $missing = array_filter($sources, fn ($source) => !$source['available']);

        if (!empty($missing)) {
            $this->warn(__('جداول المصدر التالية غير موجودة في قاعدة البيانات الحالية، فلا تُقرأ منها أي حركة: :tables', [
                'tables' => implode('، ', array_map(fn ($source) => $source['table'], $missing)),
            ]));
        }

        $movements = $service->pendingMovements((int) $entity->id, $type, $upToDate, $limit);

        if (empty($movements)) {
            $this->info(__('لا توجد حركات غير مرحّلة.'));

            if ($type === 'all' || $type === StudentBillingPostingService::TYPE_ACTIVITIES) {
                $this->line(__('ملاحظة: اشتراكات الأنشطة لا تُقرأ من الجداول لأنها لا تحمل سعرًا، وتُرحّل من شاشة الاشتراك عبر خدمة الترحيل.'));
            }

            return;
        }

        $messages = [];
        $ready = 0;
        $posted = 0;
        $skipped = 0;
        $refused = 0;
        $warnings = [];
        $rows = [];

        foreach ($movements as $movement) {
            $state = $movement['state'];
            $didPost = false;

            if ($state === StudentBillingPostingService::STATE_READY && !$dryRun) {
                try {
                    $movement = match ($movement['type']) {
                        StudentBillingPostingService::TYPE_FEES => $service->postFeePayment((int) $entity->id, (int) $movement['id']),
                        StudentBillingPostingService::TYPE_PACKAGES => $service->postPackageOrder((int) $entity->id, (int) $movement['id']),
                        StudentBillingPostingService::TYPE_PRODUCTS => $service->postProductOrder((int) $entity->id, (int) $movement['id']),
                        default => $movement,
                    };
                    $state = $movement['state'];
                    $didPost = $state === StudentBillingPostingService::STATE_POSTED;
                } catch (Throwable $e) {
                    $state = StudentBillingPostingService::STATE_BLOCKED;
                    $movement['message'] = $e->getMessage();
                }
            }

            foreach (($movement['warnings'] ?? []) as $warning) {
                $warnings[$warning] = true;
            }

            if ($state === StudentBillingPostingService::STATE_POSTED) {
                if ($didPost) {
                    $posted++;
                }
                $label = $didPost ? __('مُرحّلة الآن') : __('مُرحّلة بالفعل');
            } elseif ($state === StudentBillingPostingService::STATE_BLOCKED) {
                $refused++;
                $label = __('محتاجة ضبط');
            } elseif ($state === StudentBillingPostingService::STATE_READY) {
                $ready++;
                $label = __('جاهزة للترحيل');
            } else {
                $skipped++;
                $label = __('مستبعدة');
            }

            $note = $movement['message'] ?: ($movement['entry']?->entry_number ?? '');

            if (mb_strlen((string) $note) > 90) {
                $note = mb_substr((string) $note, 0, 90) . '…';
            }

            if (!empty($movement['message'])) {
                $messages[(string) $movement['message']] = true;
            }

            $student = $movement['student_name'] ?? null;
            if (!$student && !empty($movement['student_id'])) {
                $student = '#' . $movement['student_id'];
            }

            $rows[] = [
                $this->typeLabel($movement['type']),
                $movement['id'] ?: '—',
                $movement['reference'] ?: '—',
                $student ?: '—',
                number_format((float) $movement['amount'], 3),
                $label,
                $note,
            ];
        }

        $this->table([
            __('النوع'),
            __('الرقم'),
            __('المرجع'),
            __('الطالب'),
            __('المبلغ'),
            __('الحالة'),
            __('ملاحظات'),
        ], $rows);

        if (!empty($messages)) {
            $this->newLine();
            $this->warn(__('رسائل الرفض:'));
            foreach (array_keys($messages) as $message) {
                $this->line(' - ' . $message);
            }
        }

        if (!empty($warnings)) {
            $this->newLine();
            $this->warn(__('تنبيهات:'));
            foreach (array_keys($warnings) as $warning) {
                $this->line(' - ' . $warning);
            }
        }

        $this->newLine();

        if ($dryRun) {
            $this->info(__('مراجعة: :ready جاهزة للترحيل، :refused محتاجة ضبط، :skipped مستبعدة، :already مُرحّلة بالفعل.', [
                'ready' => $ready,
                'refused' => $refused,
                'skipped' => $skipped,
                'already' => $posted,
            ]));
        } else {
            $this->info(__('تم الترحيل: :posted قيد جديد، :refused محتاجة ضبط، :skipped مستبعدة.', [
                'posted' => $posted,
                'refused' => $refused,
                'skipped' => $skipped,
            ]));
        }

        if ($refused > 0) {
            $this->warn(__('حركات محتاجة ضبط: :count — بقيت معلّقة ولم تُرحّل، وتظهر في عدّاد الشاشة. الأمر لا يفشل بسبب حركة واحدة.', ['count' => $refused]));
        }
    }

    protected function resolveEntities()
    {
        if ($this->option('entity')) {
            return Entity::where('id', (int) $this->option('entity'))->get();
        }

        return Entity::orderBy('id')->get();
    }

    protected function typeLabel(string $type): string
    {
        return match ($type) {
            StudentBillingPostingService::TYPE_FEES => __('رسوم دراسية'),
            StudentBillingPostingService::TYPE_PACKAGES => __('باقة'),
            StudentBillingPostingService::TYPE_PRODUCTS => __('طلب منتجات'),
            StudentBillingPostingService::TYPE_ACTIVITIES => __('اشتراك نشاط'),
            default => $type,
        };
    }
}
