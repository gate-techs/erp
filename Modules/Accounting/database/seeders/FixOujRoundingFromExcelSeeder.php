<?php

namespace Modules\Accounting\Database\Seeders;

/**
 * يصلّح بس القيود اللي اتحفظت متقرّبة لرقمين عشريين (من الشاشات قبل إصلاح الـ 3 أرقام)،
 * ويرجّع مبالغها زي الإكسل بالظبط (3 أرقام = فلوس).
 *
 * مش بيضيف قيود، ومش بيمسح، ومش بيغيّر تاريخ أو بيان أو مرجع أو دفتر أي قيد.
 * القيد اللي فرقه عن الإكسل أكبر من التقريب بيتخطّاه (ده شغل SyncOujJournalEntriesSeeder).
 * القيود المدخلة من النظام الجديد مش موجودة في الإكسل، فمش بيلمسها.
 *
 * الملف: file_2/GL Full Export - Journal Format.xlsx (أو OUJ_GL_FILE).
 *
 * تجربة بدون حفظ (الافتراضي):
 *   php artisan db:seed --class="Modules\Accounting\Database\Seeders\FixOujRoundingFromExcelSeeder" --force
 * التنفيذ الفعلي:
 *   OUJ_IMPORT_COMMIT=1 php artisan db:seed --class="Modules\Accounting\Database\Seeders\FixOujRoundingFromExcelSeeder" --force
 */
class FixOujRoundingFromExcelSeeder extends SyncOujJournalEntriesSeeder
{
    protected bool $roundingOnly = true;
}
