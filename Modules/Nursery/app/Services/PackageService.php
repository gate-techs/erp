<?php

namespace Modules\Nursery\Services;

use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Nursery\Models\Package;
use Modules\Nursery\Repositories\Contracts\PackageRepositoryInterface;

class PackageService
{
    public function __construct(
        protected PackageRepositoryInterface $packageRepo
    ) {}

    /**
     * Get DataTable query with filters.
     *
     * @param array<string, mixed> $filters
     */
    public function getFilteredQuery(array $filters = []): Builder
    {
        return $this->packageRepo->getFilteredQuery($filters);
    }

    public function getNurseries(): Collection
    {
        return $this->packageRepo->getNurseries();
    }

    public function find(int $id): ?Package
    {
        return $this->packageRepo->find($id);
    }

    /**
     * Create a new package with Arabic & English translations, features, and videos.
     *
     * @param array<string, mixed> $validated
     */
    public function create(array $validated, int $userId): Package
    {
        return DB::transaction(function () use ($validated, $userId) {
            $payload = $this->buildPayload($validated);
            $payload += $this->handleImages($validated, null);
            $payload['user_id'] = $userId;
            $payload['created_by'] = $userId;
            $payload['updated_by'] = $userId;

            return $this->packageRepo->create($payload);
        });
    }

    /**
     * Update an existing package with translations, features, and videos.
     *
     * @param array<string, mixed> $validated
     * @throws Exception
     */
    public function update(int $id, array $validated, int $userId): Package
    {
        return DB::transaction(function () use ($id, $validated, $userId) {
            $payload = $this->buildPayload($validated);
            $payload += $this->handleImages($validated, $this->packageRepo->find($id));
            $payload['updated_by'] = $userId;

            $updated = $this->packageRepo->update($id, $payload);
            if (!$updated) {
                throw new Exception(__('Package not found.'));
            }

            return $updated;
        });
    }

    /**
     * Soft-delete a package.
     *
     * @throws Exception
     */
    public function delete(int $id, int $userId): bool
    {
        $package = $this->packageRepo->find($id);
        if (!$package) {
            throw new Exception(__('Package not found.'));
        }

        return DB::transaction(function () use ($package, $id, $userId) {
            $package->update(['deleted_by' => $userId]);

            return $this->packageRepo->delete($id);
        });
    }

    /**
     * Toggle active/inactive status.
     *
     * @throws Exception
     */
    public function toggleStatus(int $id): Package
    {
        $updated = $this->packageRepo->toggleStatus($id);
        if (!$updated) {
            throw new Exception(__('Package not found.'));
        }

        return $updated;
    }

    /**
     * Store the cover image and gallery uploads; delete files that were replaced or removed.
     *
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    protected function handleImages(array $validated, ?Package $package): array
    {
        $disk = Storage::disk('public');
        $data = [];

        $currentImage = $package?->image;
        if (($validated['image'] ?? null) instanceof UploadedFile) {
            $data['image'] = $validated['image']->store('packages', 'public');
            if ($currentImage) {
                $disk->delete($currentImage);
            }
        } elseif (! empty($validated['remove_image']) && $currentImage) {
            $disk->delete($currentImage);
            $data['image'] = null;
        }

        $currentGallery = $package?->images ?? [];
        $keep = array_values(array_intersect($currentGallery, $validated['keep_images'] ?? []));
        foreach (array_diff($currentGallery, $keep) as $removed) {
            $disk->delete($removed);
        }
        foreach ($validated['images'] ?? [] as $file) {
            if ($file instanceof UploadedFile) {
                $keep[] = $file->store('packages/gallery', 'public');
            }
        }
        $data['images'] = $keep;

        return $data;
    }

    /**
     * Build normalized Astrotomic Translatable payload.
     *
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    protected function buildPayload(array $validated): array
    {
        $price = round((float) ($validated['price'] ?? 0), 3);
        $discount = round((float) ($validated['discount'] ?? 0), 3);
        $totalPrice = max(0.0, round($price - $discount, 3));

        $features = collect($validated['features'] ?? [])
            ->map(fn ($v) => is_string($v) ? trim($v) : '')
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all();

        $videos = collect($validated['videos'] ?? [])
            ->map(fn ($v) => is_string($v) ? trim($v) : '')
            ->filter(fn ($v) => $v !== '')
            ->values()
            ->all();

        return [
            'nursery_id'  => (int) $validated['nursery_id'],
            'price'       => $price,
            'discount'    => $discount,
            'total_price' => $totalPrice,
            'features'    => $features,
            'videos'      => $videos,
            'sort'        => (int) ($validated['sort'] ?? 0),
            'status'      => in_array($validated['status'] ?? 1, [1, '1', true, 'active'], true) ? 1 : 0,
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
