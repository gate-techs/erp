<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Services\RegistrationFormDetailsImportService;
use RuntimeException;

/**
 * Branch, stage, category and withdrawal of the registration forms, from the My Word workbook in file/.
 * Changes no student, fee or journal entry. Safe to run again.
 *
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\RegistrationFormDetailsSeeder" --force
 */
class RegistrationFormDetailsSeeder extends Seeder
{
    private const FILES = [
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم (1).xlsx',
        'file/بيانات My Word - الأصول والمشتريات والتسجيل والذمم.xlsx',
    ];

    public function run(RegistrationFormDetailsImportService $service): void
    {
        ini_set('memory_limit', '1G');
        $file = collect(self::FILES)->map(fn (string $file) => base_path($file))->first(fn (string $file) => is_file($file))
            ?? throw new RuntimeException('Workbook not found in file/.');

        $done = $service->import($file);
        $this->command?->info("Registration forms: {$done['forms']}, withdrawals: {$done['withdrawals']}.");
    }
}
