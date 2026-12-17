<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    use BelongsToBranch, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'sku',
        'name',
        'category',
        'brand',
        'size_label',
        'description',
        'image_path',
        'show_in_portal',
        'cost_price',
        'selling_price',
        'stock_quantity',
        'reorder_threshold',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'stock_quantity' => 'integer',
        'reorder_threshold' => 'integer',
        'show_in_portal' => 'boolean',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }

    public function supplementOrders(): HasMany
    {
        return $this->hasMany(SupplementOrder::class);
    }
}
