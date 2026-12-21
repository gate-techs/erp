<?php

namespace Modules\Nursery\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Nursery\Models\SemesterFee;
use Modules\Nursery\Repositories\Contracts\SemesterFeeRepositoryInterface;

class SemesterFeeRepository implements SemesterFeeRepositoryInterface
{
    public function getDataTableQuery(array $filters = []): Builder
    {
        $query = SemesterFee::query()
            ->with([
                'translations',
                'nursery.translations',
                'branch.translations',
                'semester.translations',
                'stage.translations',
                'creator',
            ])
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'desc');

        if (!empty($filters['nursery_id'])) {
            $query->where('nursery_id', $filters['nursery_id']);
        }

        if (!empty($filters['branch_id'])) {
            $query->where('branch_id', $filters['branch_id']);
        }

        if (!empty($filters['semester_id'])) {
            $query->where('semester_id', $filters['semester_id']);
        }

        if (!empty($filters['stage_id'])) {
            $query->where('stage_id', $filters['stage_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== null) {
            $query->where('status', (int) $filters['status']);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('fee', 'like', "%{$search}%")
                    ->orWhereHas('translations', function (Builder $tq) use ($search) {
                        $tq->where('title', 'like', "%{$search}%")
                            ->orWhere('body', 'like', "%{$search}%");
                    })
                    ->orWhereHas('branch.translations', function (Builder $bq) use ($search) {
                        $bq->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('stage.translations', function (Builder $sq) use ($search) {
                        $sq->where('title', 'like', "%{$search}%");
                    })
                    ->orWhereHas('semester.translations', function (Builder $semQ) use ($search) {
                        $semQ->where('title', 'like', "%{$search}%");
                    });
            });
        }

        return $query;
    }

    public function findById(
        int $id,
        array $with = ['translations', 'nursery.translations', 'branch.translations', 'semester.translations', 'stage.translations', 'creator']
    ): ?SemesterFee {
        return SemesterFee::with($with)->find($id);
    }

    public function create(array $data): SemesterFee
    {
        return SemesterFee::create($data);
    }

    public function update(SemesterFee $fee, array $data): SemesterFee
    {
        $fee->update($data);

        return $fee->fresh(['translations', 'nursery.translations', 'branch.translations', 'semester.translations', 'stage.translations', 'creator']);
    }

    public function delete(SemesterFee $fee): bool
    {
        return (bool) $fee->delete();
    }

    public function countAll(): int
    {
        return SemesterFee::count();
    }
}
