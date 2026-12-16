<?php

namespace Modules\Accounting\Models;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Enums\RecognitionMethod;
use Modules\Accounting\Traits\AccountingAuditable;

class DeferredRevenueRule extends Model
{
    use HasFactory, SoftDeletes, AccountingAuditable;

    protected $table = 'accounting_deferred_revenue_rules';

    protected $fillable = [
        'entity_id',
        'name',
        'deferred_account_id',
        'revenue_account_id',
        'journal_id',
        'cost_center_id',
        'recognition_month',
        'recognition_day',
        'recognition_method',
        'installment_months',
        'execution_mode',
        'is_active',
        'notes',
        'last_recognized_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'deferred_account_id' => 'integer',
        'revenue_account_id' => 'integer',
        'journal_id' => 'integer',
        'cost_center_id' => 'integer',
        'recognition_month' => 'integer',
        'recognition_day' => 'integer',
        'recognition_method' => RecognitionMethod::class,
        'installment_months' => 'integer',
        'execution_mode' => RecognitionExecutionMode::class,
        'is_active' => 'boolean',
        'last_recognized_at' => 'datetime',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    //--------------------------------------------------
    // Relationships
    //--------------------------------------------------

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function deferredAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deferred_account_id');
    }

    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'revenue_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(DeferredRevenueRun::class, 'rule_id')->latest('recognition_date')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    //--------------------------------------------------
    // Scopes
    //--------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForEntity($query, int $entityId)
    {
        return $query->where('entity_id', $entityId);
    }

    //--------------------------------------------------
    // Helpers
    //--------------------------------------------------

    public function getScheduleLabelAttribute(): string
    {
        return sprintf('%02d-%02d', $this->recognition_day, $this->recognition_month);
    }

    public function getNextRecognitionDate(?Carbon $referenceDate = null): Carbon
    {
        $ref = ($referenceDate ?? now())->copy()->startOfDay();
        $day = max(1, min(31, (int) $this->recognition_day));
        $month = max(1, min(12, (int) $this->recognition_month));

        $candidate = Carbon::create($ref->year, $month, 1)->startOfDay();
        $candidate->day(min($day, $candidate->daysInMonth));

        if ($this->recognition_method === RecognitionMethod::MONTHLY) {
            $months = max(1, (int) $this->installment_months);
            // Check current cycle (which may have started last year) and next cycle
            foreach ([$ref->year - 1, $ref->year, $ref->year + 1] as $startYear) {
                $cycleStart = Carbon::create($startYear, $month, 1)->startOfDay();
                for ($i = 0; $i < $months; $i++) {
                    $instDate = $cycleStart->copy()->addMonthsNoOverflow($i);
                    $instDate->day(min($day, $instDate->daysInMonth));
                    if ($instDate->greaterThanOrEqualTo($ref)) {
                        return $instDate;
                    }
                }
            }
        }

        if ($candidate->lessThan($ref)) {
            $candidate = Carbon::create($ref->year + 1, $month, 1)->startOfDay();
            $candidate->day(min($day, $candidate->daysInMonth));
        }

        return $candidate;
    }
}
