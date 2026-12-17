<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Accounting\Traits\AccountingAuditable;

class PostingRule extends Model
{
    use HasFactory, AccountingAuditable;

    protected $table = 'accounting_posting_rules';

    protected $fillable = [
        'entity_id',
        'module',
        'rule_key',
        'title_ar',
        'title_en',
        'description_ar',
        'description_en',
        'debit_account_id',
        'credit_account_id',
        'commission_account_id',
        'commission_type',
        'commission_value',
        'journal_id',
        'auto_post',
        'is_active',
        'sort_order',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'debit_account_id' => 'integer',
        'credit_account_id' => 'integer',
        'commission_account_id' => 'integer',
        'commission_value' => 'float',
        'journal_id' => 'integer',
        'auto_post' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'updated_by' => 'integer',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'debit_account_id');
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'credit_account_id');
    }

    public function commissionAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'commission_account_id');
    }

    public function calculateCommission(float $grossAmount): float
    {
        if (!$this->commission_account_id || $grossAmount <= 0) {
            return 0.0;
        }

        $type = $this->commission_type ?: 'none';
        $value = (float) ($this->commission_value ?? 0);

        if ($value <= 0 || $type === 'none') {
            return 0.0;
        }

        $commission = $type === 'percentage'
            ? round(($grossAmount * $value) / 100, 4)
            : round($value, 4);

        // Commission can never exceed or equal the gross amount
        return ($commission > 0 && $commission < $grossAmount) ? $commission : 0.0;
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function getTitleAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->title_ar : ($this->title_en ?: $this->title_ar);
    }

    public function getDescriptionAttribute(): ?string
    {
        return app()->getLocale() === 'ar' ? $this->description_ar : ($this->description_en ?: $this->description_ar);
    }
}
