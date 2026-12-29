<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Driver extends Model
{
    use HasFactory;
    protected $guarded = [];

    protected $casts = ['extra_phones' => 'array'];

    public static function extraPhonesReady(): bool
    {
        return Schema::hasColumn('drivers', 'extra_phones');
    }

    /** @return string[] */
    public function extraPhones(): array
    {
        $phones = $this->extra_phones;

        return is_array($phones) ? array_values(array_filter(array_map('strval', $phones), 'strlen')) : [];
    }

    /** Main number followed by the extra ones. @return string[] */
    public function allPhones(): array
    {
        $main = filled($this->phone) ? [(string) $this->phone] : [];

        return array_values(array_unique(array_merge($main, $this->extraPhones())));
    }

    public function phonesText(): string
    {
        return implode(' - ', $this->allPhones());
    }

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
