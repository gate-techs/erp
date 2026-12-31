<?php

namespace Modules\Accounting\Repositories;

use Modules\Accounting\Models\ReportLayout;
use Modules\Accounting\Repositories\Contracts\ReportLayoutRepositoryInterface;

class ReportLayoutRepository implements ReportLayoutRepositoryInterface
{
    //--------------------------------------------------
    public function settings(int $userId, string $report): array
    {
        return ReportLayout::query()->firstWhere(['user_id' => $userId, 'report' => $report])?->settings ?? [];
    }

    //--------------------------------------------------
    public function save(int $userId, string $report, array $settings): void
    {
        ReportLayout::query()->updateOrCreate(['user_id' => $userId, 'report' => $report], ['settings' => $settings]);
    }

    //--------------------------------------------------
    public function delete(int $userId, string $report): void
    {
        ReportLayout::query()->where(['user_id' => $userId, 'report' => $report])->delete();
    }
}
