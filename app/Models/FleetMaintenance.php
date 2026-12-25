<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetMaintenance extends Model
{
    protected $guarded = [];

    protected $casts = [
        'cost' => 'float',
        'paid_from_custody' => 'boolean',
        'maintained_at' => 'date',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function driverEntry(): BelongsTo
    {
        return $this->belongsTo(FleetDriverEntry::class, 'driver_entry_id');
    }
}
