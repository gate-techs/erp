<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Accounting\Models\Entity;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'inventory_suppliers';

    protected $fillable = [
        'entity_id',
        'code',
        'name',
        'phone',
        'email',
        'tax_number',
        'address',
        'notes',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entity_id' => 'integer',
        'is_active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class, 'entity_id');
    }

    public function purchaseInvoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class, 'supplier_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getBalanceDueAttribute(): float
    {
        $totals = $this->purchaseInvoices()
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(paid_amount), 0) as paid')
            ->first();

        return round(max(0, (float) ($totals->total ?? 0) - (float) ($totals->paid ?? 0)), 4);
    }
}
