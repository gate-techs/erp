<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\LockDate;
use Modules\Accounting\Models\LockException;
use Modules\Accounting\Repositories\Contracts\LockDateRepositoryInterface;
use Modules\Accounting\Services\FinancialActionNotifier;

class LockDateService
{
    public const LOCK_TYPES = [
        LockException::TYPE_LOCK_ALL,
        LockException::TYPE_TAX,
        LockException::TYPE_FISCAL_YEAR,
    ];

    //===============================
    public function __construct(
        protected LockDateRepositoryInterface $repository
    ) {}

    //===============================
    public function getLockDates(int $entityId): ?LockDate
    {
        return $this->repository->getByEntity($entityId);
    }

    //===============================
    public function getExceptions(int $entityId, bool $withRevoked = true): Collection
    {
        return $this->repository->getExceptions($entityId, $withRevoked);
    }

    //===============================
    public function saveLockDates(int $entityId, array $data, int $userId): LockDate
    {
        $dates = [];

        foreach (['lock_all_date', 'tax_lock_date', 'fiscal_year_lock_date', 'hard_lock_date'] as $field) {
            $dates[$field] = !empty($data[$field]) ? $data[$field] : null;
        }

        $dates['updated_by'] = $userId;

        $lockDate = DB::transaction(fn () => $this->repository->saveDates($entityId, $dates));

        app(FinancialActionNotifier::class)->notify(__('تعديل تواريخ الإقفال المحاسبي'), [
            'module' => 'accounting',
            'entity_name' => \Modules\Accounting\Models\Entity::find($entityId)?->translate(app()->getLocale())?->name,
            'action_date' => now()->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.lock-dates.index'),
            'details' => array_filter([
                'إقفال كل الحركات' => $dates['lock_all_date'] ?? null,
                'إقفال السنة المالية' => $dates['fiscal_year_lock_date'] ?? null,
                'الإقفال النهائي' => $dates['hard_lock_date'] ?? null,
                'إقفال الضريبة' => $dates['tax_lock_date'] ?? null,
            ]),
        ]);

        return $lockDate;
    }

    //===============================
    public function createException(array $data, int $createdBy): LockException
    {
        if (!in_array($data['lock_type'], self::LOCK_TYPES, true)) {
            throw ValidationException::withMessages(['lock_type' => __('This lock type does not support exceptions.')]);
        }

        $from = Carbon::parse($data['valid_from']);
        $until = Carbon::parse($data['valid_until']);

        if ($until->lessThanOrEqualTo($from)) {
            throw ValidationException::withMessages([
                'valid_until' => __('The exception end must be after the start date.'),
            ]);
        }

        $exception = DB::transaction(fn () => $this->repository->createException([
            'entity_id' => (int) $data['entity_id'],
            'user_id' => (int) $data['user_id'],
            'lock_type' => $data['lock_type'],
            'valid_from' => $from,
            'valid_until' => $until,
            'reason' => $data['reason'],
            'created_by' => $createdBy,
        ]));

        app(FinancialActionNotifier::class)->notify(__('منح استثناء إقفال محاسبي'), [
            'module' => 'accounting',
            'entity_name' => \Modules\Accounting\Models\Entity::find((int) $data['entity_id'])?->translate(app()->getLocale())?->name,
            'action_date' => now()->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.lock-dates.index'),
            'details' => array_filter([
                'المستخدم' => \App\Models\User::find((int) $data['user_id'])?->name,
                'نوع الإقفال' => $data['lock_type'],
                'من' => $from->toDateString(),
                'إلى' => $until->toDateString(),
                'السبب' => $data['reason'] ?? null,
            ]),
        ]);

        return $exception;
    }

    //===============================
    public function revokeException(int $id, int $userId): LockException
    {
        $exception = $this->repository->findException($id);

        if (!$exception) {
            throw ValidationException::withMessages(['exception' => __('Lock exception not found.')]);
        }

        if ($exception->revoked_at) {
            throw ValidationException::withMessages(['exception' => __('This lock exception has already been revoked.')]);
        }

        $revoked = DB::transaction(fn () => $this->repository->revokeException($exception, $userId));

        app(FinancialActionNotifier::class)->notify(__('إلغاء استثناء إقفال محاسبي'), [
            'module' => 'accounting',
            'action_date' => now()->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.lock-dates.index'),
            'details' => array_filter(['المستخدم' => $exception->user?->name]),
        ]);

        return $revoked;
    }
}
