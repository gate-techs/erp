<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;

/**
 * Registration forms as the books hold them: a form is the reference of its entries,
 * "S00111-School Expenses-2026-2027-00001" (student, academic year, number).
 */
interface RegistrationFormRepositoryInterface
{
    /**
     * Changes with every entry written, changed or deleted, and with the entities the user may see.
     */
    public function version(): string;

    //--------------------------------------------------
    /**
     * Academic years that have forms, newest first.
     *
     * @return string[]
     */
    public function years(): array;

    //--------------------------------------------------
    /**
     * One row per form of the year: code, student_code, student_name, student_name_en, guardian_name, cost_center_id, stage, is_withdrawal, form_date, start_date,
     * has_fees, reversed, and the registration_ and tuition_ gross, discount, advance and moved amounts, and settled.
     */
    public function formsOfYear(string $year): Collection;

    //--------------------------------------------------
    /**
     * Receipts that name a form of the year: narration, description, credit, entry_date, reference.
     */
    public function receiptsOfYear(string $year): Collection;

    //--------------------------------------------------
    /**
     * School record of these students, keyed by student id, with the names in both languages,
     * the class, and what is known of the father and mother.
     *
     * @param int[] $studentIds
     */
    public function students(array $studentIds): Collection;

    //--------------------------------------------------
    /**
     * @return Collection<string, string> the stages of the forms
     */
    public function stages(): Collection;
}
