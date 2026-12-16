<?php

namespace Modules\Accounting\Enums;

enum RecognitionExecutionMode: string
{
    case DRAFT = 'draft';
    case AUTO_POST = 'auto_post';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => __('Create as Draft (Review First)'),
            self::AUTO_POST => __('Auto-Post Journal Entry'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'bg-label-warning',
            self::AUTO_POST => 'bg-label-success',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
