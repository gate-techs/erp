<?php

namespace Modules\Nursery\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Nursery\Models\Nursery;
use Modules\Nursery\Models\NurseryBranch;
use Modules\Nursery\Models\Semester;
use Modules\Nursery\Models\SemesterFee;
use Modules\Nursery\Models\Stage;
use Modules\Nursery\Repositories\Contracts\SemesterFeeRepositoryInterface;

class SemesterFeeService
{
    public function __construct(
        protected SemesterFeeRepositoryInterface $feeRepo
    ) {}

    /**
     * Get DataTable query with applied filters.
     *
     * @param array<string, mixed> $filters
     */
    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->feeRepo->getDataTableQuery($filters);
    }

    /**
     * Get dropdown options for filters and offcanvas form.
     *
     * @return array<string, mixed>
     */
    public function getFormOptions(): array
    {
        return [
            'nurseries'  => Nursery::with('translations')->orderBy('id')->get(),
            'branches'   => NurseryBranch::with('translations')->orderBy('id')->get(),
            'semesters'  => Semester::with('translations')->orderBy('id', 'desc')->get(),
            'stages'     => Stage::with('translations')->orderBy('sort')->orderBy('id')->get(),
            'totalCount' => $this->feeRepo->countAll(),
        ];
    }

    /**
     * Find a semester fee by ID.
     */
    public function getById(int $id): ?SemesterFee
    {
        return $this->feeRepo->findById($id);
    }

    /**
     * Create a new semester fee with Arabic & English translations.
     *
     * @param array<string, mixed> $validated
     */
    public function create(array $validated, int $userId): SemesterFee
    {
        return DB::transaction(function () use ($validated, $userId) {
            $payload = $this->buildPayload($validated);
            $payload['created_by'] = $userId;
            $payload['updated_by'] = $userId;

            return $this->feeRepo->create($payload);
        });
    }

    /**
     * Update an existing semester fee with Arabic & English translations.
     *
     * @param array<string, mixed> $validated
     * @throws Exception
     */
    public function update(int $id, array $validated, int $userId): SemesterFee
    {
        $fee = $this->feeRepo->findById($id);
        if (!$fee) {
            throw new Exception(__('Academic fee record not found.'));
        }

        return DB::transaction(function () use ($fee, $validated, $userId) {
            $payload = $this->buildPayload($validated);
            $payload['updated_by'] = $userId;

            return $this->feeRepo->update($fee, $payload);
        });
    }

    /**
     * Duplicate an existing semester fee along with its translations.
     *
     * @throws Exception
     */
    public function duplicate(int $id, int $userId): SemesterFee
    {
        $original = $this->feeRepo->findById($id);
        if (!$original) {
            throw new Exception(__('Academic fee record not found.'));
        }

        return DB::transaction(function () use ($original, $userId) {
            $arTitle = $original->translate('ar')?->title;
            $enTitle = $original->translate('en')?->title;

            $payload = [
                'nursery_id'   => $original->nursery_id,
                'branch_id'    => $original->branch_id,
                'classroom_id' => $original->classroom_id,
                'semester_id'  => $original->semester_id,
                'stage_id'     => $original->stage_id,
                'fee'          => $original->fee,
                'sort'         => $original->sort,
                'status'       => $original->status ? 1 : 0,
                'created_by'   => $userId,
                'updated_by'   => $userId,
                'ar'           => [
                    'title' => $arTitle ? ($arTitle . ' (نسخة)') : null,
                    'body'  => $original->translate('ar')?->body,
                ],
                'en'           => [
                    'title' => $enTitle ? ($enTitle . ' (Copy)') : null,
                    'body'  => $original->translate('en')?->body,
                ],
            ];

            return $this->feeRepo->create($payload);
        });
    }

    /**
     * Toggle active/inactive status for a semester fee.
     *
     * @throws Exception
     */
    public function toggleStatus(int $id, int $userId): SemesterFee
    {
        $fee = $this->feeRepo->findById($id);
        if (!$fee) {
            throw new Exception(__('Academic fee record not found.'));
        }

        return $this->feeRepo->update($fee, [
            'status'     => $fee->status ? 0 : 1,
            'updated_by' => $userId,
        ]);
    }

    /**
     * Soft-delete a semester fee record.
     *
     * @throws Exception
     */
    public function delete(int $id, int $userId): bool
    {
        $fee = $this->feeRepo->findById($id);
        if (!$fee) {
            throw new Exception(__('Academic fee record not found.'));
        }

        return DB::transaction(function () use ($fee, $userId) {
            $fee->update(['deleted_by' => $userId]);

            return $this->feeRepo->delete($fee);
        });
    }

    /**
     * Build normalized Astrotomic Translatable payload from validated request data.
     *
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    protected function buildPayload(array $validated): array
    {
        return [
            'nursery_id'  => (int) $validated['nursery_id'],
            'branch_id'   => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'semester_id' => !empty($validated['semester_id']) ? (int) $validated['semester_id'] : null,
            'stage_id'    => !empty($validated['stage_id']) ? (int) $validated['stage_id'] : null,
            'fee'         => (float) $validated['fee'],
            'sort'        => (int) ($validated['sort'] ?? 0),
            'status'      => isset($validated['status']) ? (int) $validated['status'] : 1,
            'ar'          => [
                'title' => $validated['title_ar'],
                'body'  => $validated['body_ar'] ?? null,
            ],
            'en'          => [
                'title' => $validated['title_en'],
                'body'  => $validated['body_en'] ?? null,
            ],
        ];
    }
}
