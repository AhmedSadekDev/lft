<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetTrip extends Model
{
    public const KINDS = [
        'external_office' => 'نقلة لمكتب خارجي',
        'reefer' => 'براد دولي',
        'other' => 'أخرى',
    ];

    public const LEGACY_KINDS = [
        'container' => 'حاوية',
    ];

    protected $guarded = [];

    protected $casts = [
        'trip_amount' => 'float',
        'trip_date' => 'date',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FleetDriverEntry::class, 'fleet_trip_id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? self::LEGACY_KINDS[$this->kind] ?? $this->kind;
    }
}
