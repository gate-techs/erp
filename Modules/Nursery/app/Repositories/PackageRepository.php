<?php

namespace Modules\Nursery\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Nursery\Models\Nursery;
use Modules\Nursery\Models\Package;
use Modules\Nursery\Repositories\Contracts\PackageRepositoryInterface;

class PackageRepository implements PackageRepositoryInterface
{
    public function getFilteredQuery(array $filters = []): Builder
    {
        $query = Package::query()
            ->with(['translations', 'nursery.translations', 'creator'])
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'desc');

        if (!empty($filters['nursery_id'])) {
            $query->where('nursery_id', $filters['nursery_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== null) {
            $statusVal = in_array($filters['status'], ['active', '1', 1, true], true) ? 1 : 0;
            $query->where('status', $statusVal);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('price', 'like', "%{$search}%")
                    ->orWhere('total_price', 'like', "%{$search}%")
                    ->orWhereHas('translations', function (Builder $tq) use ($search) {
                        $tq->where('title', 'like', "%{$search}%")
                            ->orWhere('body', 'like', "%{$search}%");
                    })
                    ->orWhereHas('nursery.translations', function (Builder $nq) use ($search) {
                        $nq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query;
    }

    public function all(): Collection
    {
        return Package::with(['translations', 'nursery.translations'])
            ->orderBy('sort')
            ->orderBy('id', 'desc')
            ->get();
    }

    public function find(int $id): ?Package
    {
        return Package::with(['translations', 'nursery.translations', 'creator'])->find($id);
    }

    public function create(array $data): Package
    {
        return Package::create($data);
    }

    public function update(int $id, array $data): ?Package
    {
        $package = $this->find($id);
        if (!$package) {
            return null;
        }

        $package->update($data);

        return $package->fresh(['translations', 'nursery.translations', 'creator']);
    }

    public function delete(int $id): bool
    {
        $package = $this->find($id);
        if (!$package) {
            return false;
        }

        return (bool) $package->delete();
    }

    public function toggleStatus(int $id): ?Package
    {
        $package = $this->find($id);
        if (!$package) {
            return null;
        }

        $package->update([
            'status'     => $package->status ? 0 : 1,
            'updated_by' => auth()->id(),
        ]);

        return $package->fresh(['translations', 'nursery.translations']);
    }

    public function getNurseries(): Collection
    {
        return Nursery::with('translations')->orderBy('id')->get();
    }
}
