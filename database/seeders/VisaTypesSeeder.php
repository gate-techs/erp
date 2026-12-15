<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\HR\Enums\HrSettingStatus;
use Modules\HR\Enums\HrSettingType;
use Modules\HR\Models\HrSetting;

class VisaTypesSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'en' => ['name' => 'Article 18 Ahli', 'description' => 'Private sector work residency (Article 18 Ahli)'],
                'ar' => ['name' => 'مادة 18 أهلي', 'description' => 'إقامة عمل بالقطاع الأهلي (مادة 18)'],
            ],
            [
                'en' => ['name' => 'Article 18 Small Project', 'description' => 'Small and medium enterprises work residency (Article 18)'],
                'ar' => ['name' => 'مادة 18 مشاريع صغيرة', 'description' => 'إقامة عمل مشاريع صغيرة ومتوسطة (مادة 18)'],
            ],
            [
                'en' => ['name' => 'Article 18 Government Visa', 'description' => 'Government project contract residency (Article 18)'],
                'ar' => ['name' => 'مادة 18 عقد حكومي', 'description' => 'إقامة عمل عقد حكومي (مادة 18)'],
            ],
            [
                'en' => ['name' => 'Article 22 Family', 'description' => 'Family / dependent residency (Article 22)'],
                'ar' => ['name' => 'مادة 22 التحاق بعائل', 'description' => 'إقامة التحاق بعائل (مادة 22)'],
            ],
            [
                'en' => ['name' => 'Article 20 House Worker', 'description' => 'Domestic / house worker residency (Article 20)'],
                'ar' => ['name' => 'مادة 20 عمالة منزلية', 'description' => 'إقامة عمالة منزلية (مادة 20)'],
            ],
        ];

        $created = 0;
        $skipped = 0;

        foreach ($items as $item) {
            $exists = HrSetting::query()
                ->where('type', HrSettingType::VISA_TYPES->value)
                ->whereHas('translations', function ($q) use ($item) {
                    $q->where('locale', 'en')
                        ->whereRaw('LOWER(name) = ?', [strtolower($item['en']['name'])]);
                })
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            $setting = HrSetting::create([
                'type'   => HrSettingType::VISA_TYPES->value,
                'status' => HrSettingStatus::ACTIVE->value,
                'en'     => $item['en'],
                'ar'     => $item['ar'],
            ]);

            if ($setting) {
                $created++;
            }
        }

        $this->command?->info("VisaTypesSeeder: {$created} created, {$skipped} already existed.");
    }
}
