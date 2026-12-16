<?php

namespace Modules\Accounting\Enums;

enum RecognitionMethod: string
{
    case LUMP_SUM = 'lump_sum';
    case MONTHLY = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::LUMP_SUM => __('Lump Sum (One-Time)'),
            self::MONTHLY => __('Monthly Installments'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::LUMP_SUM => 'bg-label-primary',
            self::MONTHLY => 'bg-label-info',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
