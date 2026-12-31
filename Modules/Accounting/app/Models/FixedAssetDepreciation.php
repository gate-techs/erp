<?php

namespace Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedAssetDepreciation extends Model
{
    use HasFactory;

    protected $table = 'accounting_fixed_asset_depreciations';

    protected $fillable = [
        'fixed_asset_id',
        'entity_id',
        'period_number',
        'depreciation_date',
        'period_key',
        'amount',
        'accumulated_after',
        'net_book_value_after',
        'status',
        'journal_entry_id',
        'processed_at',
    ];

    protected $casts = [
        'fixed_asset_id' => 'integer',
        'entity_id' => 'integer',
        'period_number' => 'integer',
        'depreciation_date' => 'date',
        'amount' => 'decimal:4',
        'accumulated_after' => 'decimal:4',
        'net_book_value_after' => 'decimal:4',
        'journal_entry_id' => 'integer',
        'processed_at' => 'datetime',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    protected function statusLabel(): Attribute
    {
        return Attribute::get(fn () => __(ucfirst($this->status)));
    }
}
