<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetStockIssue extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float',
        'unit_cost' => 'float',
        'total_cost' => 'float',
        'issued_at' => 'date',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(FleetStockBatch::class, 'batch_id');
    }
}
