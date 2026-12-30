<?php

namespace Modules\Inventory\Traits;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Reads the lines of an uploaded Excel file. The class names its columns in COLUMNS
 * (column => heading) and REQUIRED.
 */
trait ReadsItemSheets
{
    //--------------------------------------------------
    private function rows(UploadedFile $file): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath(), [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_CSV]);
            $reader->setReadDataOnly(true);

            return $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, false, false);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('The file could not be read. Use the downloaded Excel file.')]);
        }
    }

    //--------------------------------------------------
    /**
     * Where each column is, by its Arabic or English heading.
     *
     * @return array<string, int>
     */
    private function columns(array $headings): array
    {
        $headings = array_map(fn ($heading) => $this->normalize((string) $heading), $headings);
        $columns = [];

        foreach (self::COLUMNS as $column => $heading) {
            foreach (['ar', 'en'] as $locale) {
                $at = array_search($this->normalize(__($heading, [], $locale)), $headings, true);

                if ($at !== false) {
                    $columns[$column] = $at;
                }
            }
        }

        if ($missing = array_diff(self::REQUIRED, array_keys($columns))) {
            throw ValidationException::withMessages(['file' => __('These columns are missing from the file: :columns', [
                'columns' => implode('، ', array_map(fn (string $column) => __(self::COLUMNS[$column]), $missing)),
            ])]);
        }

        return $columns;
    }

    //--------------------------------------------------
    private function normalize(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    //--------------------------------------------------
    private function number(string $text): ?float
    {
        $text = str_replace([',', ' '], '', $text);

        return is_numeric($text) ? (float) $text : null;
    }
}
