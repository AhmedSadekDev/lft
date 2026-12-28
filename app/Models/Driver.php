<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Driver extends Model
{
    use HasFactory;
    protected $guarded = [];

    public const OWNERSHIP_COMPANY = 'company';
    public const OWNERSHIP_EXTERNAL = 'external';

    public function isCompanyOwned(): bool
    {
        return ($this->ownership ?? self::OWNERSHIP_EXTERNAL) === self::OWNERSHIP_COMPANY;
    }

    public function scopeCompanyOwned($query)
    {
        return $query->where('ownership', self::OWNERSHIP_COMPANY);
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d', strtotime($value));
    }


    /** Preserve the listing's contains and SQL wildcard semantics. */
    public function scopeSearchListing($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('national_id', 'like', "%{$search}%")
                ->orWhere('passport_number', 'like', "%{$search}%");
        });
    }
}
