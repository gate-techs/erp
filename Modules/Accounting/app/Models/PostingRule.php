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
