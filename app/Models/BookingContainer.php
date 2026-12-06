<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;


class BookingContainer extends Model
{
    use HasFactory;
    
    public $timestamps = true;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    public function isStageCompleted(int $type): bool
    {
        $name = \App\Services\ContainerStageService::NAMES[$type];

        return (bool) $this->{$name.'_completed_at'}
            || (int) $this->status >= $type + 1
            || (int) $this->{'superagent_'.$name.'_approved'} === 1;
    }

    public function isWaiting(): bool
    {
        return (int) $this->superagent_specification_approved === 1
            && (int) $this->is_in_loading === 0
            && (int) $this->superagent_loading_approved === 0
            && (int) $this->superagent_unloading_approved === 0;
    }

    public function stages()
    {
        return $this->hasMany(BookingContainerStage::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Exclude containers whose booking already has an invoice (hidden from agent/superagent ops lists).
     */
    public function scopeWithoutInvoicedBooking($query)
    {
        return $query->whereDoesntHave('booking.invoice');
    }


    public function extraExpenses()
    {
        return $this->hasMany(BookingContrainerExtraCosts::class, 'booking_container_id');
    }
    
    
    public function bookingPapers()
    {
        return $this->hasMany(BookingPaper::class);
    }

    /**
     * URLs of every image attached to the latest paper of the given type
     * (a paper may now hold several images).
     *
     * @return array<int, string>
     */
    public function paperImageUrls(int $type): array
    {
        $paper = $this->bookingPapers->where('type', $type)->last();
        if (! $paper) {
            return [];
        }

        // One query for every paper of this container (not one per type).
        $this->bookingPapers->loadMissing('images');

        return $paper->images->pluck('image')->filter()->values()->all();
    }
    
    
    
    public function delivery_policies()
    {
        return $this->belongsToMany(
            DeliveryPolicy::class,
            'delivery_policy_containers',
            'booking_container_id',
            'delivery_policy_id'
        )->withTimestamps();
    }

    public function followUps()
    {
        return $this->hasMany(ContainerFollowUp::class, 'booking_container_id');
    }

    /** Hi-Freight reefer sheet fields (type-4 bookings only). */
    public function reeferDetail()
    {
        return $this->hasOne(BookingContainerReeferDetail::class, 'booking_container_id');
    }


    public function expenses()
    {
        return $this->hasMany(AgentExpense::class);
    }

    public function payingCar()
    {
        return $this->hasOne(Payingcar::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * اسم المصنع المعروض: نفس منطق الداش بورد
     * (مصنع الطلب أولاً، ثم مصنع فرع الحاوية).
     */
    public function getFactoryNameAttribute(): string
    {
        return (string) (
            $this->booking?->factory?->name
            ?? $this->branch?->factory?->name
            ?? ''
        );
    }

    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    public function yard()
    {
        return $this->belongsTo(Yard::class);
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class, "booking_container_agents")
            ->withPivot(
                'booking_container_status',
                'stage_type',
                'superagent_specification_approved',
                'superagent_loading_approved',
                'superagent_unloading_approved',
                'is_in_loading'
            )
            ->withTimestamps();
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d', strtotime($value));
    }
    
    public function setCreatedAt($value)
    {
        $this->attributes['created_at'] = $value ? Carbon::parse($value) : Carbon::now();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, "attached_id")->where("attached_type", 'App\Models\BookingContainer');
    }

    /**
     * تاريخ الخروج المعروض على الفاتورة:
     * تاريخ بوليصة النقل أولاً، ثم تواريخ المراحل، وأخيراً موعد الوصول.
     */
    public function resolveInvoiceExitDate(): ?string
    {
        $this->loadMissing('delivery_policies');

        $policyDate = $this->delivery_policies->sortByDesc('id')->first()?->date;
        if (filled($policyDate)) {
            return date('Y-m-d', strtotime((string) $policyDate));
        }

        foreach (['specification_completed_at', 'specification_approved_at', 'moved_to_loading_at'] as $column) {
            $value = $this->getAttribute($column);
            if (filled($value)) {
                return date('Y-m-d', strtotime((string) $value));
            }
        }

        if (filled($this->arrival_date)) {
            return date('Y-m-d', strtotime((string) $this->arrival_date));
        }

        return null;
    }

    public function departure()
    {
        return $this->belongsTo(CitiesAndRegions::class);
    }

    public function aging()
    {
        return $this->belongsTo(CitiesAndRegions::class);
    }

    public function loading()
    {
        return $this->belongsTo(CitiesAndRegions::class);
    }

    public function getContainerTypeAttribute()
    {
        return $this->container?->type ?? '';
    }

    public function last_movement()
    {
        return $this->hasMany(BookingMovement::class, 'container_id');
    }
}
