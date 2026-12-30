<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel file of the registration forms. Styles are set on whole columns, not cell by cell:
 * a year has thousands of forms.
 */
class RegistrationFormsExportService
{
    private const FORMATS = ['money' => '#,##0.000', 'percent' => '0.00', 'count' => '#,##0'];

    //--------------------------------------------------
    public function __construct(
        protected RegistrationFormsReportService $report
    ) {}

    //--------------------------------------------------
    /**
     * All the forms in one sheet, or a summary of the branches and a sheet for each one.
     */
    public function download(array $report, bool $byBranch): StreamedResponse
    {
        $name = 'registration-forms-' . $report['filters']['year'] . ($byBranch ? '-by-branch' : '') . '.xlsx';

        return $this->stream($name, function (Spreadsheet $workbook) use ($report, $byBranch) {
            $title = __('Registration forms') . ' ' . $report['filters']['year'];

            if ($byBranch) {
                $this->addSummary($workbook, $title, $report);
                foreach ($report['rows']->groupBy('branch')->sortKeys() as $branch => $rows) {
                    $this->addSheet($workbook, $branch, "{$title} - {$branch}", $report['columns'], $report['groups'], $rows, $this->report->totals($rows, $report['columns']));
                }
            } else {
                $this->addSheet($workbook, __('Registration forms'), $title, $report['columns'], $report['groups'], $report['rows'], $report['totals']);
            }
        });
    }

    //--------------------------------------------------
    /** One sheet of any report with the same columns, rows and totals. */
    public function downloadSheet(array $report, string $title, string $name): StreamedResponse
    {
        return $this->stream("{$name}.xlsx", fn (Spreadsheet $workbook) => $this->addSheet(
            $workbook, $title, $title, $report['columns'], $report['groups'], $report['rows'], $report['totals']
        ));
    }

    //--------------------------------------------------
    /** @param \Closure(Spreadsheet): void $fill */
    protected function stream(string $name, \Closure $fill): StreamedResponse
    {
        return response()->streamDownload(function () use ($fill) {
            $workbook = new Spreadsheet();
            $workbook->removeSheetByIndex(0);
            $fill($workbook);
            $workbook->setActiveSheetIndex(0);
            $writer = new Xlsx($workbook);
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');
            $workbook->disconnectWorksheets();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    //--------------------------------------------------
    protected function addSummary(Spreadsheet $workbook, string $title, array $report): void
    {
        $columns = [
            'branch' => [__('Branch'), 'text', ''],
            'forms' => [__('Number of forms'), 'count', ''],
            'net' => [__('Amount due'), 'money', ''],
            'paid' => [__('Amount paid'), 'money', ''],
            'remaining' => [__('Remaining'), 'money', ''],
        ];
        $groups = array_map(fn (string $key) => ['label' => '', 'columns' => [$key]], array_keys($columns));

        $this->addSheet($workbook, __('Branches summary'), $title, $columns, $groups, collect($this->report->byBranch($report['rows'])), $report['summary']);
    }

    //--------------------------------------------------
    protected function addSheet(Spreadsheet $workbook, string $name, string $title, array $columns, array $groups, Collection $rows, array $totals): void
    {
        $sheet = $workbook->createSheet();
        $sheet->setTitle($this->sheetName($workbook, $name));
        $sheet->setRightToLeft(app()->getLocale() === 'ar');

        $last = Coordinate::stringFromColumnIndex(count($columns));
        $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
        $sheet->mergeCells("A1:{$last}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $this->writeTitles($sheet, $columns, $groups);
        $totalsRow = $this->writeRows($sheet, $columns, $rows, $totals);

        $sheet->getStyle("A1:{$last}{$totalsRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A1:{$last}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A2:{$last}{$totalsRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $this->highlight($sheet, "A2:{$last}3", 'DCE6F1');
        $this->highlight($sheet, "A{$totalsRow}:{$last}{$totalsRow}", 'F1F5F9');

        $sheet->freezePane(isset($columns['student']) ? 'C4' : 'B4');
        $sheet->setAutoFilter("A3:{$last}" . max(3, $totalsRow - 1));
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(2, 3);
    }

    //--------------------------------------------------
    /** Rows 2 and 3: the groups, and the columns under them. */
    protected function writeTitles(Worksheet $sheet, array $columns, array $groups): void
    {
        $column = 1;

        foreach ($groups as $group) {
            $first = Coordinate::stringFromColumnIndex($column);

            foreach ($group['columns'] as $key) {
                $sheet->setCellValueExplicit([$column++, 3], $columns[$key][0], DataType::TYPE_STRING);
            }

            if ($group['label'] !== '') {
                $sheet->setCellValueExplicit("{$first}2", $group['label'], DataType::TYPE_STRING);
                $sheet->mergeCells("{$first}2:" . Coordinate::stringFromColumnIndex($column - 1) . '2');
            }
        }
    }

    //--------------------------------------------------
    /** @return int the row of the totals */
    protected function writeRows(Worksheet $sheet, array $columns, Collection $rows, array $totals): int
    {
        $totalsRow = $rows->count() + 4;
        $index = 0;

        foreach ($columns as $key => [$label, $type]) {
            $index++;
            $isNumber = isset(self::FORMATS[$type]);
            $widest = mb_strlen($label);
            $row = 4;

            foreach ($rows as $values) {
                $value = $values[$key];
                if ($value !== null && $value !== '') {
                    $text = $isNumber ? $value : RegistrationFormsReportService::display($value, $type);
                    $sheet->setCellValueExplicit([$index, $row], $text, $isNumber ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    $widest = max($widest, mb_strlen((string) $text));
                }
                $row++;
            }

            if (isset($totals[$key])) {
                $sheet->setCellValueExplicit([$index, $totalsRow], $totals[$key], DataType::TYPE_NUMERIC);
            }

            $letter = Coordinate::stringFromColumnIndex($index);
            if ($isNumber) {
                $sheet->getStyle("{$letter}4:{$letter}{$totalsRow}")->getNumberFormat()->setFormatCode(self::FORMATS[$type]);
            }
            $sheet->getColumnDimension($letter)->setWidth(min(45, max(12, $widest * 1.2 + 3)));
        }

        $sheet->setCellValueExplicit("A{$totalsRow}", __('Total'), DataType::TYPE_STRING);

        return $totalsRow;
    }

    //--------------------------------------------------
    protected function highlight(Worksheet $sheet, string $range, string $color): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    //--------------------------------------------------
    /** Excel allows 31 characters, without some signs, and no name twice. */
    protected function sheetName(Spreadsheet $workbook, string $name): string
    {
        $name = trim(str_replace(Worksheet::getInvalidCharacters(), ' ', $name), " '") ?: '-';
        $unique = mb_substr($name, 0, 31);

        for ($copy = 2; $workbook->sheetNameExists($unique); $copy++) {
            $unique = mb_substr($name, 0, 27) . " ({$copy})";
        }

        return $unique;
    }
}
