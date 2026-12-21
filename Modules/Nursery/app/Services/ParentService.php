<?php

namespace Modules\Nursery\Services;

use App\Models\User;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Nursery\Models\Nursery;
use Modules\Nursery\Models\NurseryBranch;

/**
 * Parents (أولياء الأمور) are users holding the Spatie "parent" role on the api guard
 * (the mobile app guard). Students point to them through students.parent_id.
 */
class ParentService
{
    public const ROLE = 'parent';
    public const GUARD = 'api';

    public function parentRoleId(): int
    {
        $id = DB::table('roles')->where('name', self::ROLE)->where('guard_name', self::GUARD)->value('id');
        if (! $id) {
            throw new Exception(__('Parent role is not defined.'));
        }

        return (int) $id;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function getFilteredQuery(array $filters = []): Builder
    {
        $roleId = $this->parentRoleId();

        $query = User::query()
            ->select('users.*')
            ->whereExists(function ($q) use ($roleId) {
                $q->from('model_has_roles')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', User::class)
                    ->where('model_has_roles.role_id', $roleId);
            })
            ->selectSub(
                DB::table('students')->whereColumn('students.parent_id', 'users.id')->whereNull('students.deleted_at')->selectRaw('count(*)'),
                'students_count'
            )
            ->selectSub(
                DB::table('users as creators')->whereColumn('creators.id', 'users.created_by')->select('creators.name'),
                'creator_name'
            );

        if (! empty($filters['nursery_id'])) {
            $query->where('users.nursery_id', (int) $filters['nursery_id']);
        }
        if (! empty($filters['branch_id'])) {
            $query->where('users.branch_id', (int) $filters['branch_id']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('users.status', (int) $filters['status']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('users.created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('users.created_at', '<=', $filters['date_to']);
        }

        return $query;
    }

    public function getNurseries(): Collection
    {
        return Nursery::with('translations')->orderBy('id')->get();
    }

    public function getBranches(?int $nurseryId = null): Collection
    {
        return NurseryBranch::with('translations')
            ->when($nurseryId, fn ($q) => $q->where('nursery_id', $nurseryId))
            ->orderBy('id')
            ->get();
    }

    public function find(int $id): ?User
    {
        return $this->getFilteredQuery()->where('users.id', $id)->first();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data, int $userId): User
    {
        return DB::transaction(function () use ($data, $userId) {
            $user = new User();
            $this->fill($user, $data);
            $user->forceFill([
                'source'     => 'erp',
                'locale'     => 'ar',
                'is_active'  => 1,
                'suspend'    => 0,
                'created_by' => $userId,
                'updated_by' => $userId,
            ])->save();

            DB::table('model_has_roles')->insert([
                'role_id'    => $this->parentRoleId(),
                'model_type' => User::class,
                'model_id'   => $user->id,
            ]);

            return $user;
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(User $user, array $data, int $userId): User
    {
        $this->fill($user, $data);
        $user->forceFill(['updated_by' => $userId])->save();

        return $user;
    }

    public function delete(User $user, int $userId): bool
    {
        if (DB::table('students')->where('parent_id', $user->id)->whereNull('deleted_at')->exists()) {
            throw new Exception(__('This parent has registered students and cannot be deleted.'));
        }

        $user->forceFill(['deleted_by' => $userId])->save();

        return (bool) $user->delete();
    }

    public function toggleStatus(User $user): User
    {
        $user->forceFill(['status' => $user->status ? 0 : 1])->save();

        return $user;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function fill(User $user, array $data): void
    {
        $user->forceFill([
            'nursery_id'   => (int) $data['nursery_id'],
            'branch_id'    => (int) $data['branch_id'],
            'name'         => trim($data['name']),
            'email'        => strtolower(trim($data['email'])),
            'country_code' => $data['country_code'],
            'mobile'       => preg_replace('/\D+/', '', $data['mobile']),
            'status'       => (int) ($data['status'] ?? 1),
        ]);

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        if (($data['avatar'] ?? null) instanceof UploadedFile) {
            $old = $user->avatar;
            $user->avatar = $data['avatar']->store('parents/avatars', 'public');
            if ($old && ! str_starts_with($old, 'http') && ! str_starts_with($old, 'employees/')) {
                Storage::disk('public')->delete($old);
            }
        }
    }
}
