<?php

namespace Modules\HR\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\HR\Services\AttendanceAlertService;

class NotifyMissingAttendanceCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'hr:notify-missing-attendance
                            {--date= : Date to check (Y-m-d), defaults to today in Kuwait}
                            {--dry-run : Show the result without sending anything}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify the HR manager about employees who did not check in.';

    /**
     * Execute the console command.
     */
    public function handle(AttendanceAlertService $alertService): int
    {
        $date = $this->option('date') ?: AttendanceAlertService::today();
        if (! Carbon::hasFormat($date, 'Y-m-d')) {
            $this->error('The date must be in Y-m-d format.');

            return self::FAILURE;
        }

        $missing = $alertService->getMissingEmployees($date)->count();
        if ($missing === 0) {
            $this->info("{$date}: no missing employees, nothing to send.");

            return self::SUCCESS;
        }

        // Nobody checked in at all: a missing import or an unregistered holiday, not real absence
        if (! $alertService->hasCheckIns($date)) {
            Log::warning("hr:notify-missing-attendance skipped: no check-ins recorded on {$date}.");
            $this->warn("{$date}: no check-ins recorded at all, nothing sent.");

            return self::SUCCESS;
        }

        $recipients = $alertService->getRecipients()->pluck('name')->implode(', ');
        if ($recipients === '') {
            Log::warning('hr:notify-missing-attendance skipped: no active HR manager account was found.');
            $this->error('No active HR manager account was found.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("{$date}: {$missing} missing, would notify {$recipients} (dry run).");

            return self::SUCCESS;
        }

        $alertService->notifyHr($date);
        $this->info("{$date}: {$missing} missing, notified {$recipients}.");

        return self::SUCCESS;
    }
}
