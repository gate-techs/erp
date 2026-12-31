<?php

namespace Modules\Accounting\Repositories\Contracts;

interface ReportLayoutRepositoryInterface
{
    //--------------------------------------------------
    /**
     * @return array<string, mixed>  empty when the user never arranged this report
     */
    public function settings(int $userId, string $report): array;

    //--------------------------------------------------
    public function save(int $userId, string $report, array $settings): void;

    //--------------------------------------------------
    public function delete(int $userId, string $report): void;
}
