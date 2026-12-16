<?php

namespace Modules\HR\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SyncEmployeeEmailFromUserSeeder extends Seeder
{
    /**
     * The 61 targeted employee codes only.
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
     * Sync employees.email from users.email for the 61 targeted employees only.
     */
    public function run(): void
    {
        // Never overwrite emails for a user_id shared across multiple employees
        $sharedUserIds = DB::table('employees')
            ->whereNull('deleted_at')
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('user_id')
            ->all();

        $rows = DB::table('employees as e')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->whereIn('e.employee_code', $this->employeeCodes)
            ->when(!empty($sharedUserIds), fn ($q) => $q->whereNotIn('e.user_id', $sharedUserIds))
            ->whereNull('e.deleted_at')
            ->whereNotNull('u.email')
            ->where('u.email', '!=', '')
            ->select('e.id', 'e.employee_code', 'e.email as emp_email', 'u.email as user_email')
            ->get();

        $updated = 0;
        $alreadySynced = 0;

        foreach ($rows as $row) {
            $userEmail = trim((string) $row->user_email);
            $empEmail  = trim((string) ($row->emp_email ?? ''));

            if (strtolower($empEmail) === strtolower($userEmail)) {
                $alreadySynced++;
                continue;
            }

            DB::table('employees')
                ->where('id', $row->id)
                ->update([
                    'email'      => $userEmail,
                    'updated_at' => now(),
                ]);

            $updated++;
        }

        $this->command?->info(
            "SyncEmployeeEmailFromUserSeeder: matched={$rows->count()}/" . count($this->employeeCodes)
            . ", updated={$updated}, already_synced={$alreadySynced}"
        );
    }
}
