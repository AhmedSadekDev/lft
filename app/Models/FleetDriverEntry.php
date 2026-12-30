<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FleetDriverEntry extends Model
{
    public const KINDS = [
        'custody' => 'عهدة',
        'expense' => 'مصروف',
        'return' => 'رد نقدية',
    ];

    public const CATEGORIES = [
        'oil' => 'زيت',
        'fuel' => 'بنزين',
        'tire' => 'كاوتش',
        'card' => 'كارتة',
        'violation' => 'مخالفة',
        'port' => 'ميناء',
        'traffic' => 'مرور',
        'permit' => 'تصريح',
        'road' => 'طريق',
        'overnight' => 'بياتة',
        'personal' => 'مصروف شخصي',
        'maintenance' => 'صيانة',
        'other' => 'أخرى',
    ];

    /** Built-in items plus the ones added from the dashboard. */
    public static function categoryOptions(): array
    {
        $options = self::CATEGORIES;
        if (FleetExpenseCategory::ready()) {
            foreach (FleetExpenseCategory::query()->orderBy('id')->pluck('name') as $name) {
                $options['c:'.$name] = $name;
            }
        }

        return $options;
    }

    protected $guarded = [];

    protected $casts = [
        'amount' => 'float',
        'entry_date' => 'date',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(FleetTrip::class, 'fleet_trip_id');
    }

    public function isManual(): bool
    {
        return ($this->source ?? 'manual') === 'manual' && ! $this->fleet_trip_id && ! $this->fleet_maintenance_id;
    }

    public function signedAmount(): float
    {
        $amount = round((float) $this->amount, 2);

        return $this->kind === 'custody' ? $amount : -$amount;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function categoryLabel(): string
    {
        if (! $this->category) {
            return '—';
        }

        if (str_starts_with((string) $this->category, 'c:')) {
            return substr($this->category, 2);
        }

        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
