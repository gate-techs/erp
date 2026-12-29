<?php

namespace Modules\HR\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HrWorkPolicy extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'hr_work_policies';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'group',
        'key',
        'value',
        'type',
        'label_ar',
        'label_en',
        'options',
        'sort_order',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'options'    => 'array',
        'sort_order' => 'integer',
    ];

    //======================
    /**
     * Get a policy value by key with optional default fallback.
     */
    public static function getVal(string $key, mixed $default = null): mixed
    {
        $policy = static::where('key', $key)->first();
        if (!$policy) {
            return $default;
        }

        return match ($policy->type) {
            'number'  => is_numeric($policy->value) ? (str_contains((string)$policy->value, '.') ? (float)$policy->value : (int)$policy->value) : $default,
            'boolean' => filter_var($policy->value, FILTER_VALIDATE_BOOLEAN),
            default   => $policy->value ?? $default,
        };
    }

    //======================
    /**
     * Set a policy value by key.
     */
    public static function setVal(string $key, mixed $value, ?string $group = null): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            array_filter([
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string)$value,
                'group' => $group,
            ], fn($v) => !is_null($v))
        );
    }

    //======================
    /**
     * Get all policy key-value pairs for a specific group as an associative array.
     */
    public static function getGroup(string $group): array
    {
        $policies = static::where('group', $group)->orderBy('sort_order')->get();
        $result = [];

        foreach ($policies as $p) {
            $val = match ($p->type) {
                'number'  => is_numeric($p->value) ? (str_contains((string)$p->value, '.') ? (float)$p->value : (int)$p->value) : $p->value,
                'boolean' => filter_var($p->value, FILTER_VALIDATE_BOOLEAN),
                default   => $p->value,
            };
            $result[$p->key] = $val;
        }

        return $result;
    }

    //======================
    /**
     * Check whether monthly payroll cutoff is enabled.
     */
    public static function isCutoffEnabled(): bool
    {
        return (bool) static::getVal('payroll_cutoff_enabled', false);
    }

    //======================
    /**
     * Get the configured monthly cutoff day (clamped to 1..28).
     */
    public static function getCutoffDay(): int
    {
        return max(1, min(28, (int) static::getVal('payroll_cutoff_day', 25)));
    }

    //======================
    /**
     * Resolve [start, end] Y-m-d dates for a payroll month (Y-m),
     * respecting the monthly cutoff policy when enabled.
     *
     * @return array{start: string, end: string, cutoff_enabled: bool, cutoff_day: int}
     */
    public static function getPayrollPeriod(string $month): array
    {
        $monthStart = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $cutoffEnabled = static::isCutoffEnabled();
        $cutoffDay = static::getCutoffDay();

        if (! $cutoffEnabled) {
            return [
                'start'          => $monthStart->toDateString(),
                'end'            => $monthStart->copy()->endOfMonth()->toDateString(),
                'cutoff_enabled' => false,
                'cutoff_day'     => $cutoffDay,
            ];
        }

        $prevMonth = $monthStart->copy()->subMonthNoOverflow();

        return [
            'start'          => $prevMonth->copy()->day($cutoffDay + 1)->toDateString(),
            'end'            => $monthStart->copy()->day($cutoffDay)->toDateString(),
            'cutoff_enabled' => true,
            'cutoff_day'     => $cutoffDay,
        ];
    }

    //======================
    /**
     * Resolve the target payroll month (Y-m) for a given transaction date.
     * When cutoff is enabled, dates after the cutoff day shift to the next month.
     */
    public static function resolvePayrollMonthForDate(Carbon|string $date): string
    {
        $d = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();

        if (! static::isCutoffEnabled()) {
            return $d->format('Y-m');
        }

        $cutoffDay = static::getCutoffDay();

        return $d->day > $cutoffDay
            ? $d->copy()->startOfMonth()->addMonthNoOverflow()->format('Y-m')
            : $d->format('Y-m');
    }
}
