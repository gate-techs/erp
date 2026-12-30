<?php

namespace Modules\Accounting\Services;

use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\RegistrationPerformanceRepositoryInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Reads the branch, stage, category and withdrawal of each school form from the workbook of the old system.
 * The amounts of the reports are of the journal entries. No student, fee or entry is changed here.
 */
class RegistrationFormDetailsImportService
{
    private const SHEET = 'استمارات التسجيل';
    private const SCHOOL_FEES = 'School Expenses';
    private const WITHDRAWAL = 'Withdrawal';
    private const APPROVED = 'معتمد';

    public function __construct(
        protected RegistrationPerformanceRepositoryInterface $repository,
        protected CostCenterRepositoryInterface $costCenters,
    ) {}

    //--------------------------------------------------
    /** @return array{forms: int, withdrawals: int} */
    public function import(string $file): array
    {
        $rows = $this->rows($file);
        $this->repository->transaction(fn () => $this->repository->saveForms($rows));

        return ['forms' => count($rows), 'withdrawals' => count(array_filter(array_column($rows, 'is_withdrawal')))];
    }

    //--------------------------------------------------
    protected function rows(string $file): array
    {
        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([self::SHEET]);
        $sheet = $reader->load($file)->getSheetByName(self::SHEET) ?? throw new RuntimeException('Sheet not found: ' . self::SHEET);
        $values = $sheet->toArray(null, true, false, false);
        $titles = array_map(fn ($title) => trim((string) $title), array_shift($values));

        // The workbook has the English name of the cost center as the branch
        $costCenterIds = $this->costCenters->all()
            ->mapWithKeys(fn ($costCenter) => [$costCenter->translate('en')?->name => $costCenter->id]);
        $rows = [];

        foreach ($values as $value) {
            $row = array_combine($titles, array_map(fn ($cell) => trim((string) $cell), $value));
            if ($row['نوع الرسوم'] !== self::SCHOOL_FEES || $row['حالة المستند'] !== self::APPROVED) {
                continue;
            }

            $rows[$row['رقم الاستمارة']] = [
                'form_code' => $row['رقم الاستمارة'],
                'student_code' => $row['كود الطالب'],
                'student_name' => $row['اسم الطالب'] ?: null,
                'student_name_en' => $row['الاسم بالإنجليزية'] ?: null,
                'guardian_name' => $row['ولي الأمر'] ?: null,
                'academic_year' => $row['العام الدراسي'],
                'cost_center_id' => $costCenterIds[$row['الفرع']]
                    ?? throw new RuntimeException("Form [{$row['رقم الاستمارة']}] has an unknown branch [{$row['الفرع']}]."),
                'stage' => $row['المرحلة'] ?: null,
                'category' => $row['فئة الطالب'] ?: null,
                'is_withdrawal' => $row['نوع التسجيل'] === self::WITHDRAWAL || $row['منسحب'] !== '',
                // "name-2026-09-06"
                'withdrawal_date' => preg_match('/(\d{4}-\d{2}-\d{2})$/', $row['منسحب'], $date) ? $date[1] : null,
                'form_date' => $this->date($row['التاريخ']),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return array_values($rows);
    }

    //--------------------------------------------------
    protected function date(string $value): ?string
    {
        return match (true) {
            $value === '' => null,
            is_numeric($value) => ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d'),
            default => substr($value, 0, 10),
        };
    }
}
