<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Inventory\Support\CostLayers;

class InventorySetting extends Model
{
    protected $table = 'inventory_settings';

    protected $fillable = ['entity_id', 'cost_method', 'updated_by'];

    protected $attributes = ['cost_method' => CostLayers::AVERAGE];

    protected $casts = [
        'entity_id' => 'integer',
        'updated_by' => 'integer',
    ];
}
