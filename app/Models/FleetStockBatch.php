<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetStockBatch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'remaining_qty' => 'float',
        'unit_cost' => 'float',
        'purchased_at' => 'date',
    ];

    public function issues(): HasMany
    {
        return $this->hasMany(FleetStockIssue::class, 'batch_id');
    }
}
