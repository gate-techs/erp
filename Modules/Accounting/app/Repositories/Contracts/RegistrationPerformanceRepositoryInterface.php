<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;

/** A branch here is its cost center. */
interface RegistrationPerformanceRepositoryInterface
{
    /** @return string[] newest first */
    public function years(): array;

    /** @return int[] branches with a form or a target in any year */
    public function branchIds(): array;

    /** Number of forms by branch, stage, category and withdrawal. */
    public function counts(string $year, array $branchIds): Collection;

    /** @return array<int, int> branch id => target */
    public function targets(string $year, array $branchIds): array;

    public function lastFormDate(): ?string;

    /** Saves each form once, by its code. */
    public function saveForms(array $rows): void;

    /** @param array<int, int|null> $targets branch id => target, null removes it */
    public function saveTargets(string $year, array $targets): void;

    /** @param array<int, int|null> $regions branch id => region number */
    public function saveRegions(array $regions): void;

    /** Runs the work in one transaction. */
    public function transaction(\Closure $work): mixed;
}
