<?php

namespace App\Models;

use App\Traits\FileAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentExpense extends Model
{
    use HasFactory, FileAttributes, \Illuminate\Database\Eloquent\SoftDeletes;

    public const DELETED_AT = 'voided_at';

    const generalExpenses = 1;
    const carExpenses = 2;
    protected $guarded = [];

    protected $attributes = ['version' => 1];

    protected $casts = [
        'version' => 'integer',
        'type_id' => 'integer',
        'reviewed_at' => 'datetime',
        'wallet_debited_at' => 'datetime',
    ];

    protected $imageFolder = 'agent_expenses';

    protected static function booted(): void
    {
        static::saving(function (AgentExpense $expense) {
            if ($expense->booking_container_id) {
                $bookingId = BookingContainer::query()
                    ->whereKey($expense->booking_container_id)
                    ->value('booking_id');
                if ($bookingId !== null) {
                    $expense->booking_id = $bookingId;
                }
            } elseif ($expense->delivery_policy_id) {
                $policy = DeliveryPolicy::query()
                    ->with(['booking_containers:id,booking_id'])
                    ->find($expense->delivery_policy_id);
                $container = $policy?->booking_containers->first();
                if ($container) {
                    $expense->booking_container_id = $expense->booking_container_id ?: $container->id;
                    $expense->booking_id = $container->booking_id;
                }
            }
        });
    }

    /**
     * Additional receipt images (the first/primary one still lives in image_agent_expenses).
     */
    public function images()
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    /**
     * Eager load the extra images for a batch of receipts without ever failing the request.
     *
     * @param \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection $expenses
     */
    public static function loadExtraImages($expenses): void
    {
        try {
            $expenses->loadMissing('images');
        } catch (\Throwable $e) {
            // optional data: receipts keep working without it
        }
    }

    /**
     * Primary receipt URL (legacy column) followed by every additional image URL.
     *
     * @return array<int, string>
     */
    public function allImageUrls(): array
    {
        $urls = [];
        $primary = $this->getRawOriginal('image_agent_expenses');
        if (! empty($primary)) {
            $urls[] = asset('Admin/images/expenses/' . $primary);
        }

        try {
            $extra = $this->relationLoaded('images') ? $this->images : $this->images()->get();
        } catch (\Throwable $e) {
            // Extra images must never break the receipt payload (e.g. legacy DB without the table).
            $extra = collect();
        }
        foreach ($extra as $image) {
            if (! empty($image->image)) {
                $urls[] = $image->image;
            }
        }

        return $urls;
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d', strtotime($value));
    }
    

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
    public function bookingContainer()
    {
        return $this->belongsTo(BookingContainer::class);
    }
    public function agent()
    {
        return $this->belongsTo(Agent::class);
    }

    public function getResponsibleNameAttribute(): ?string
    {
        return $this->agent?->name ?: $this->bookingService?->responsible_name;
    }
    
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function bookingService(): BelongsTo
    {
        return $this->belongsTo(\App\Models\BookingService::class);
    }
    public function getTitleAttribute()
    {
        $service = $this->service;
        if (! $service) {
            return '  -  ';
        }
        $categoryTitle = '';
        if ($service->relationLoaded('serviceCategory')) {
            $categoryTitle = $service->serviceCategory?->title ?? '';
        } elseif (array_key_exists('service_category_id', $service->getAttributes()) && $service->service_category_id) {
            $categoryTitle = $service->serviceCategory?->title ?? '';
        }

        return $categoryTitle . '  -  ' . ($service->name ?? '');
    }
    public function delivery_policy()
    {
        return $this->belongsTo(DeliveryPolicy::class);
    }

    public function scopeForBooking($query, int $bookingId)
    {
        return $query->where(function ($q) use ($bookingId) {
            $q->where('booking_id', $bookingId)
                ->orWhereHas('bookingContainer', function ($containerQuery) use ($bookingId) {
                    $containerQuery->where('booking_id', $bookingId);
                });
        });
    }

    /**
     * مصروفات التطبيق فقط — استبعاد ما أُنشئ من الداشبورد مربوطًا بـ BookingService
     * حتى لا يظهر نفس الإيصال مرتين في الطلب/الفاتورة.
     */
    public function scopeStandaloneFromBookingService($query)
    {
        return $query->whereNull('booking_service_id');
    }

    public function scopeVisibleToAgent($query)
    {
        return $query->whereDoesntHave('booking.invoice')
            ->whereDoesntHave('bookingContainer.booking.invoice')
            ->whereDoesntHave('delivery_policy.booking_containers.booking.invoice');
    }

    /**
     * إيصالات بانتظار اعتماد المحاسبة على الداشبورد (بما فيها حجوزات عليها فاتورة).
     * لا تستخدم شاشة المندوب — هناك تُخفى بعد الفاتورة عبر awaitingReview.
     */
    public function scopeAwaitingDashboardReview($query)
    {
        return $query->whereNull('booking_service_id')
            ->where(fn ($q) => $q->where('admin_approval', 0)->orWhereNull('admin_approval'))
            ->whereDoesntHave('delivery_policy', fn ($q) => $q->where('is_settled', 1));
    }

    /** Whether this receipt still needs dashboard custody review. */
    public function isAwaitingDashboardReview(): bool
    {
        if ($this->booking_service_id) {
            return false;
        }
        if ((int) ($this->admin_approval ?? 0) === 1 || $this->reviewed_at !== null) {
            return false;
        }
        if ($this->relationLoaded('delivery_policy')) {
            return ! ((int) ($this->delivery_policy?->is_settled ?? 0) === 1);
        }
        if ($this->delivery_policy_id) {
            return ! $this->delivery_policy()
                ->where('is_settled', 1)
                ->exists();
        }

        return true;
    }

    /**
     * إيصالات التطبيق الظاهرة للمندوب وبانتظار الاعتماد.
     * تبقى قابلة للتعديل حتى markReviewed — لا تختفي بعد منتصف الليل ولا بإقفال إيصالات المرحلة.
     * تُستبعد حجوزات عليها فاتورة (visibleToAgent).
     */
    public function scopeAwaitingReview($query)
    {
        return $query->visibleToAgent()->awaitingDashboardReview();
    }

    /**
     * شاشة مصروفات المندوب: إيصالاته تبقى حتى المراجعة، وخصومات الداشبورد تظهر يومها فقط كما كانت.
     */
    public function scopeOnAgentScreen($query)
    {
        return $query->where(fn ($q) => $q->where(fn ($open) => $open->awaitingReview())
            ->orWhere(fn ($dashboard) => $dashboard->whereNotNull('booking_service_id')->visibleToAgent()->whereDate('created_at', now())));
    }
}
