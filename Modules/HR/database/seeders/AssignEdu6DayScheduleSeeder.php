<?php

namespace Modules\HR\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\HR\Models\Employee;
use Modules\HR\Models\WorkSchedule;

class AssignEdu6DayScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $schedule = WorkSchedule::where('code', 'SCH-EDU-6D')->first();

        if (! $schedule) {
            if ($this->command) {
                $this->command->error('Work schedule SCH-EDU-6D not found.');
            }
            return;
        }

        $updated = Employee::whereNull('deleted_at')
            ->where(function ($q) use ($schedule) {
                $q->whereNull('work_schedule_id')
                    ->orWhere('work_schedule_id', '!=', $schedule->id);
            })
            ->update(['work_schedule_id' => $schedule->id]);

        if ($this->command) {
            $this->command->info("Assigned SCH-EDU-6D (#{$schedule->id}) to {$updated} employee(s).");
        }
    }
}
