<?php

namespace Modules\HR\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\HR\Models\Employee;

class FixSharedUser5044EmployeesSeeder extends Seeder
{
    /**
     * Original emails for the 19 employees who were wrongly linked to Yasser's
     * user_id (5044) because they shared phone "00000000".
     * (PT-003 is Yasser himself and stays on user_id = 5044.)
     *
     * @var array<string, string>
     */
    private array $originalEmails = [
        'EMP034' => 'vajitha@astroleaderskw.com',
        'EMP075' => 'suguna@astroleaderskw.com',
        'EMP091' => 'sruthi@astroleaderskw.com',
        'EMP092' => 'vijaya@astroleaderskw.com',
        'EMP094' => 'arelene@astroleaderskw.com',
        'EMP095' => 'delaila@astroleaderskw.com',
        'EMP098' => 'gracelyn@astroleaderskw.com',
        'EMP101' => 'mary@astroleaderskw.com',
        'EMP102' => 'noraisa@astroleaderskw.com',
        'EMP103' => 'ramyalatha@astroleaderskw.com',
        'EMP104' => 'rissa@astroleaderskw.com',
        'EMP107' => 'gangadevi_kambam@astroleaderskw.com',
        'EMP109' => 'naga@astroleaderskw.com',
        'EMP110' => 'prasanna@astroleaderskw.com',
        'EMP115' => 'babelyn@astroleaderskw.com',
        'EMP130' => 'gangadevi_madhineni@astroleaderskw.com',
        'EMP132' => 'gowri@astroleaderskw.com',
        'EMP133' => 'gurramma@astroleaderskw.com',
        'PT-004' => 'wael@astroleaderskw.com',
    ];

    /**
     * Restore each employee's original email, create a dedicated User account
     * with password "astro@123", and link employees.user_id to that account.
     */
    public function run(): void
    {
        $employees = Employee::with('translations')
            ->whereIn('employee_code', array_keys($this->originalEmails))
            ->get()
            ->keyBy('employee_code');

        $fixed = 0;
        $createdUsers = 0;

        foreach ($this->originalEmails as $code => $email) {
            $emp = $employees->get($code);
            if (!$emp) {
                continue;
            }

            $empName = $emp->translate('ar')?->name
                ?? $emp->translate('en')?->name
                ?? $code;

            $user = User::where('email', $email)->first();
            if (!$user) {
                $user = User::create([
                    'name'      => $empName,
                    'email'     => $email,
                    'phone'     => $emp->phone,
                    'password'  => Hash::make('astro@123'),
                    'is_active' => true,
                ]);
                $createdUsers++;
            }

            DB::table('employees')
                ->where('id', $emp->id)
                ->update([
                    'email'      => $email,
                    'user_id'    => $user->id,
                    'updated_at' => now(),
                ]);

            $fixed++;
        }

        $this->command?->info(
            "FixSharedUser5044EmployeesSeeder: fixed_employees={$fixed}/" . count($this->originalEmails)
            . ", created_users={$createdUsers}"
        );
    }
}
