<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Models\Setting;
use Modules\Settings\Repositories\Contracts\PrintTemplateRepositoryInterface;

/**
 * Print templates of the accounting reports: the ones a report page offers and
 * the one its printed page uses.
 */
class ReportPrintService
{
    //--------------------------------------------------
    public function __construct(
        protected PrintTemplateRepositoryInterface $templates
    ) {}

    //--------------------------------------------------
    /**
     * What a report page needs to offer its print button.
     *
     * @return array<string, mixed>
     */
    public function forIndex(): array
    {
        return ['printTemplates' => $this->activeTemplates()];
    }

    //--------------------------------------------------
    /**
     * What the printable layout needs; without a chosen template the general report is used.
     *
     * @return array<string, mixed>
     */
    public function forPrint(?int $templateId = null): array
    {
        $templates = $this->activeTemplates();

        return [
            'template' => $templates->firstWhere('id', $templateId)
                ?? $templates->firstWhere('code', 'general_report')
                ?? $templates->firstWhere('is_default', true)
                ?? $templates->first(),
            'availableTemplates' => $templates,
            'globalSetting' => Setting::first(),
            'printedAt' => now(),
        ];
    }

    //--------------------------------------------------
    protected function activeTemplates(): Collection
    {
        return $this->templates->getAll(['is_active' => true]);
    }
}
