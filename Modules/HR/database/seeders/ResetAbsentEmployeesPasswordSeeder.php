<?php

namespace Modules\HR\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\HR\Models\Employee;

class ResetAbsentEmployeesPasswordSeeder extends Seeder
{
    /**
     * The 61 employee codes from absent_today_61_with_passwords.xlsx.
     *
     * @var array<int, string>
     */
    private array $employeeCodes = [
        'EMP065',
        'EMP012',
        'EMP015',
        'EMP017',
        'EMP018',
        'EMP020',
        'EMP023',
        'EMP024',
        'EMP026',
        'EMP031',
        'EMP039',
        'EMP041',
        'EMP043',
        'EMP053',
        'EMP056',
        'EMP057',
        'EMP058',
        'EMP062',
        'EMP085',
        'EMP095',
        'EMP098',
        'EMP102',
        'EMP103',
        'EMP104',
        'EMP115',
        'EMP116',
        'EMP-0115',
        'EMP-0118',
        'EMP-0120',
        'EMP016',
        'EMP019',
        'EMP027',
        'EMP038',
        'EMP066',
        'EMP094',
        'EMP118',
        'EMP022',
        'EMP028',
        'EMP-0114',
        'EMP105',
        'EMP033',
        'EMP-0121',
        'EMP006',
        'EMP007',
        'EMP030',
        'EMP034',
        'EMP040',
        'EMP059',
        'EMP060',
        'EMP061',
        'EMP071',
        'EMP075',
        'EMP091',
        'EMP092',
        'EMP107',
        'EMP109',
        'EMP110',
        'EMP130',
        'EMP133',
        'EMP-0124',
        'EMP-0127',
    ];

    /**
     * Reset passwords of the 61 targeted employees to "astro@123".
     */
    public function run(): void
    {
        $employees = Employee::whereIn('employee_code', $this->employeeCodes)
            ->get(['id', 'employee_code', 'user_id']);

        $userIds = $employees->pluck('user_id')->filter()->unique()->values();
        $withoutUser = $employees->whereNull('user_id')->pluck('employee_code')->values();

        if ($userIds->isEmpty()) {
            $this->command?->warn('No linked users found for the specified employee codes.');
            return;
        }

        $updatedUsers = User::whereIn('id', $userIds)->update([
            'password' => Hash::make('astro@123'),
        ]);

        $this->command?->info(
            "ResetAbsentEmployeesPasswordSeeder: matched_employees={$employees->count()}/" . count($this->employeeCodes)
            . ", updated_users={$updatedUsers}"
            . ", without_user={$withoutUser->count()}"
        );
    }
}
