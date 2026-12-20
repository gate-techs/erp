<?php

namespace Modules\HR\Console;

use Illuminate\Console\Command;
use Modules\HR\Services\AttendanceService;

class MarkExemptEmployeesPresentCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'hr:mark-exempt-attendance
                            {--date= : Specific date to process (Y-m-d), defaults to today}
                            {--from= : Start date for backfill range (Y-m-d)}
                            {--to= : End date for backfill range (Y-m-d)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically mark active attendance-exempt employees as Present for working days.';

    /**
     * Execute the console command.
     */
    public function handle(AttendanceService $attendanceService): int
    {
        $date = $this->option('date') ?: null;
        $from = $this->option('from') ?: null;
        $to   = $this->option('to') ?: null;

        $summary = $attendanceService->markExemptEmployeesPresent($date, $from, $to);

        $this->info(sprintf(
            'Processed %d exempt employee(s): %d created, %d updated (from absent), %d skipped (existing), %d skipped (holiday), %d skipped (off-day), %d skipped (before hire date).',
            $summary['employees_count'],
            $summary['created'],
            $summary['updated'] ?? 0,
            $summary['skipped_existing'],
            $summary['skipped_holiday'],
            $summary['skipped_off_day'],
            $summary['skipped_not_hired']
        ));

        return self::SUCCESS;
    }
}
