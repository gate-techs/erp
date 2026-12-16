<?php

namespace Modules\Accounting\Enums;

enum FixedAssetStatus: string
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case FULLY_DEPRECIATED = 'fully_depreciated';
    case DISPOSED = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => __('Active'),
            self::PAUSED => __('Paused'),
            self::FULLY_DEPRECIATED => __('Fully Depreciated'),
            self::DISPOSED => __('Disposed / Sold'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ACTIVE => 'bg-label-success',
            self::PAUSED => 'bg-label-warning',
            self::FULLY_DEPRECIATED => 'bg-label-info',
            self::DISPOSED => 'bg-label-secondary',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
