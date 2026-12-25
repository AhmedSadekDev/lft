<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Car extends Model
{
    use HasFactory;
    protected $guarded = [];

    public const OWNERSHIP_COMPANY = 'company';
    public const OWNERSHIP_EXTERNAL = 'external';

    public function isCompanyOwned(): bool
    {
        return ($this->ownership ?? self::OWNERSHIP_EXTERNAL) === self::OWNERSHIP_COMPANY;
    }

    public function fleetLabel(): string
    {
        $name = trim((string) ($this->fleet_name ?? ''));

        return $name !== '' ? $name . ' — ' . $this->car_number : (string) $this->car_number;
    }

    public function scopeCompanyOwned($query)
    {
        return $query->where('ownership', self::OWNERSHIP_COMPANY);
    }

    public function rememberOdometer($odometer): void
    {
        if ($odometer === null || $odometer === '') {
            return;
        }

        $next = (int) $odometer;
        $current = $this->odometer === null ? null : (int) $this->odometer;
        if ($current !== null && $next < $current) {
            return;
        }

        $this->odometer = $next;
        $this->save();
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d', strtotime($value));
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }
    
    public function deliveryPolicies()
    {
        return $this->hasMany(DeliveryPolicy::class);
    }
    public function payingcars()
    {
        return $this->hasMany(Payingcar::class);
    }

    /** Preserve the listing's contains and SQL wildcard semantics. */
    public function scopeSearchListing($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('car_number', 'like', "%{$search}%");
        });
    }
}
