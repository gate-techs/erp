<?php

namespace Modules\Accounting\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Repositories\Contracts\RegistrationPerformanceRepositoryInterface;

class RegistrationPerformanceRepository implements RegistrationPerformanceRepositoryInterface
{
    private const FORMS = 'accounting_registration_form_details';
    private const TARGETS = 'accounting_registration_targets';

    //--------------------------------------------------
    public function years(): array
    {
        return DB::table(self::FORMS)->distinct()->pluck('academic_year')
            ->merge(DB::table(self::TARGETS)->distinct()->pluck('academic_year'))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    //--------------------------------------------------
    public function branchIds(): array
    {
        return DB::table(self::FORMS)->distinct()->pluck('cost_center_id')
            ->merge(DB::table(self::TARGETS)->distinct()->pluck('cost_center_id'))
            ->unique()
            ->values()
            ->all();
    }

    //--------------------------------------------------
    public function counts(string $year, array $branchIds): Collection
    {
        return DB::table(self::FORMS)
            ->where('academic_year', $year)
            ->whereIn('cost_center_id', $branchIds)
            ->groupBy('cost_center_id', 'stage', 'category', 'is_withdrawal')
            ->selectRaw('cost_center_id, stage, category, is_withdrawal, COUNT(*) as forms')
            ->get();
    }

    //--------------------------------------------------
    public function targets(string $year, array $branchIds): array
    {
        return DB::table(self::TARGETS)
            ->where('academic_year', $year)
            ->whereIn('cost_center_id', $branchIds)
            ->pluck('target', 'cost_center_id')
            ->all();
    }

    //--------------------------------------------------
    public function lastFormDate(): ?string
    {
        return DB::table(self::FORMS)->where('form_date', '<=', today()->toDateString())->max('form_date');
    }

    //--------------------------------------------------
    public function saveForms(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table(self::FORMS)->upsert($chunk, ['form_code'], array_diff(array_keys($chunk[0]), ['form_code', 'created_at']));
        }
    }

    //--------------------------------------------------
    public function saveTargets(string $year, array $targets): void
    {
        foreach ($targets as $branchId => $target) {
            $key = ['cost_center_id' => $branchId, 'academic_year' => $year];

            if ($target === null) {
                DB::table(self::TARGETS)->where($key)->delete();
            } else {
                DB::table(self::TARGETS)->updateOrInsert($key, ['target' => $target, 'updated_at' => now()]);
            }
        }
    }

    //--------------------------------------------------
    public function saveRegions(array $regions): void
    {
        foreach ($regions as $branchId => $region) {
            DB::table('accounting_cost_centers')->where('id', $branchId)->update(['region' => $region]);
        }
    }

    //--------------------------------------------------
    public function transaction(\Closure $work): mixed
    {
        return DB::transaction($work);
    }
}
