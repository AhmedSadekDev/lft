<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use App\Mappers\ServiceCategoryStatusMapper;
use App\Services\ShipmentWorkflow;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Booking extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    // protected $appends = ['taxedInvoice'];

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */




    public function expenses()
    {
        // مصروفات مرتبطة بالحجز عبر booking_id (يُعبَّأ من التطبيق/الداش من الحاوية أو من بوليصة التوصيل)
        return $this->hasMany(AgentExpense::class, 'booking_id', 'id');
    }

    public function loadExpensesForDisplay(): self
    {
        $this->setRelation(
            'expenses',
            AgentExpense::forBooking($this->id)
                ->standaloneFromBookingService()
                ->with([
                    'service.serviceCategory',
                    'agent',
                    'bookingService.agent',
                    'bookingService.creator',
                    'delivery_policy:id,is_settled',
                    'images',
                ])
                ->orderBy('id')
                ->get()
        );

        return $this;
    }



    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function receipts()
    {
        return $this->hasMany(Receipt::class);
    }

    public function factory()
    {
        return $this->belongsTo(Factory::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function bookingPapers()
    {
        return $this->hasMany(BookingPaper::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * Exclude bookings that already have an invoice (hidden from agent/superagent ops lists).
     */
    public function scopeWithoutInvoice($query)
    {
        return $query->whereDoesntHave('invoice');
    }

    public function last_movements()
    {
        return $this->hasMany(BookingMovement::class);
    }

    public function bookingContainers()
    {
        return $this->hasMany(BookingContainer::class);
    }

    public function bookingServices()
    {
        return $this->hasMany(BookingService::class, 'booking_id');
    }

    public function shippingAgent()
    {
        return $this->belongsTo(shippingAgent::class);
    }

    public function containers()
    {
        return $this->belongsToMany(
            Container::class,
            'booking_containers',
            'booking_id',
            'container_id'
        )
            ->withPivot(
                'booking_id',
                'container_id'
            )->withTimestamps();
    }


    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */
    public function getBookingContainers()
    {
        return $this->bookingContainers()->with('container')->get();
    }

    public function getTaxedInvoiceAttribute($value)
    {
        return (($this->company?->taxed ?? 0) == 0 ? __('admin.no') : __('admin.yes'));
    }


    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** DEPRECATED: use call "transportation_total_price" instead */
    public function getFullPriceBeforeTaxAttribute()
    {
        return $this
            ->bookingContainers()
            ->select(DB::raw('SUM(price) as full_price_before_tax'))
            ->first()
            ->full_price_before_tax
            ?? 0;
    }

    public function getArrivalDateAttribute()
    {
        $arrival_date = $this
            ->bookingContainers()
            ->orderBy('arrival_date', 'desc')
            ->first()
            ?->arrival_date;
        return $arrival_date;
    }

    private function filterServicesUponServiceCategoryStatus(
        int $service_status = ServiceCategoryStatusMapper::TAXED
    ) {
        return $this
            ->bookingServices()
            ->with(['agent', 'creator'])
            ->whereHas('service.serviceCategory', function (Builder $query) use ($service_status) {
                return $query
                    ->where(
                        'service_categories.service_status',
                        $service_status
                    );
            });
    }

    ////////////// GET SERVICES FILTERED //////////////

    public function taxed_services()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::TAXED
            );
    }

    public function untaxed_services()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::UNTAXED
            );
    }

    public function not_invoiced_services()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::NOT_INVOICED
            );
    }

    public function getTaxedServices()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::TAXED
            );
    }

    public function getUntaxedServices()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::UNTAXED
            );
    }

    public function getNonInvoicedServices()
    {
        return $this
            ->filterServicesUponServiceCategoryStatus(
                ServiceCategoryStatusMapper::NOT_INVOICED
            );
    }

    ///////////// GET TOTALS ////////////////

    private function getObjectsTotalPrice($query): float
    {
        return $query
            ->select(DB::raw('SUM(price) as total'))
            ->first()
            ->total
            ?? 0;
    }

    /**
     * Sum booking services for invoice creation in the chosen invoice currency.
     * EGP AR = native EGP lines only. USD AR = foreign_amount on USD lines.
     */
    public function servicesTotalForCurrency($query, ?string $currency = \App\Support\InvoiceCurrency::EGP): float
    {
        return round(
            (float) $query->get()->sum(
                fn ($service) => \App\Support\InvoiceCurrency::invoiceLineAmount($service, $currency)
            ),
            2
        );
    }

    public function untaxedServicesTotalForCurrency(?string $currency = \App\Support\InvoiceCurrency::EGP): float
    {
        $servicesTotal = $this->servicesTotalForCurrency($this->untaxed_services(), $currency);

        $expenses = $this->expenses()
            ->standaloneFromBookingService()
            ->whereHas('service', function ($query) {
                $query->whereHas('serviceCategory', function ($query) {
                    $query->where('service_status', 1);
                });
            })
            ->get();

        $expensesTotal = $expenses->sum(
            fn ($expense) => \App\Support\InvoiceCurrency::invoiceLineAmount($expense, $currency)
        );

        return round($servicesTotal + (float) $expensesTotal, 2);
    }

    /**
     * Company USD receivable from this booking's USD lines
     * (services + standalone expenses + USD transport containers).
     */
    public function foreignUsdTotal(): float
    {
        $servicesTotal = (float) \App\Models\BookingService::query()
            ->where('booking_id', $this->id)
            ->get()
            ->sum(fn ($service) => \App\Support\InvoiceCurrency::foreignUsdAmount($service));

        $expensesTotal = (float) $this->expenses()
            ->standaloneFromBookingService()
            ->get()
            ->sum(fn ($expense) => \App\Support\InvoiceCurrency::foreignUsdAmount($expense));

        $containers = $this->relationLoaded('bookingContainers')
            ? $this->bookingContainers
            : $this->bookingContainers()->get();

        $transportUsd = (float) $containers->sum(
            fn ($container) => \App\Support\InvoiceCurrency::foreignUsdAmount($container)
        );

        return round($servicesTotal + $expensesTotal + $transportUsd, 2);
    }

    /**
     * Transport total in the invoice's primary currency.
     * EGP invoice: EGP containers only. USD invoice: USD foreign_amount (or EGP price if rare).
     */
    public function transportationTotalForCurrency(?string $currency = \App\Support\InvoiceCurrency::EGP): float
    {
        $containers = $this->relationLoaded('bookingContainers')
            ? $this->bookingContainers
            : $this->bookingContainers()->get();

        return round(
            (float) $containers->sum(
                fn ($container) => \App\Support\InvoiceCurrency::invoiceLineAmount($container, $currency)
            ),
            2
        );
    }

    public function getTransportationTotalPriceAttribute()
    {
        // Default EGP AR view: native EGP container prices only (USD trips sit in foreignUsdTotal).
        return $this->transportationTotalForCurrency(\App\Support\InvoiceCurrency::EGP);
    }

    public function getTaxedServicesTotalPriceAttribute()
    {
        return $this->calculateTotalPrice($this->taxed_services(), 0);
    }

    public function getUntaxedServicesTotalPriceAttribute()
    {
        $x = $this->calculateTotalPrice($this->untaxed_services(), 1);

        // مصروفات التطبيق فقط — المربوطة بـ booking_service_id محسوبة أصلًا ضمن خدمات الطلب
        $y = $this->expenses()
            ->standaloneFromBookingService()
            ->whereHas('service', function ($query) {
                $query->whereHas('serviceCategory', function ($query) {
                    $query->where('service_status', 1);
                });
            })->sum('value');

        return $x + $y;
    }

    private function calculateTotalPrice($services, $type)
    {
        $x = $this->getObjectsTotalPrice($services);

        return $x;
    }

    public function getNotInvoicedServicesTotalPriceAttribute()
    {
        return $this
            ->getObjectsTotalPrice(
                $this->not_invoiced_services()
            );
    }
    public function yard()
    {
        return $this->belongsTo(Yard::class);
    }
    public function scopeFilterListing(Builder $query, \Illuminate\Http\Request $request)
    {
        // Search filter
        if ($request->filled('search')) {
            // Normalize copy/paste noise: ZWSP, NBSP, collapsed whitespace.
            $search = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', (string) $request->search);
            $search = preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', $search ?? ''));
            $search = trim((string) $search);
            $like = static fn (string $value): string => '%'.addcslashes($value, '%_\\').'%';
            $searchCompact = str_replace(' ', '', $search);
            $tokens = array_values(array_filter(
                preg_split('/\s+/u', $search) ?: [],
                static fn ($t) => mb_strlen((string) $t) >= 2
            ));

            $query->where(function ($q) use ($search, $searchCompact, $tokens, $like) {
                $q->where('booking_number', 'like', $like($search))
                    ->orWhere('public_code', 'like', $like($search))
                    ->orWhere('employee_name', 'like', $like($search))
                    ->orWhere('certificate_number', 'like', $like($search))
                    ->orWhereHas('bookingContainers', function ($container) use ($search, $like) {
                        $container->where('container_no', 'like', $like($search));
                    })
                    ->orWhereHas('factory', function ($factory) use ($search, $like) {
                        $factory->where('name', 'like', $like($search));
                    })
                    ->orWhereHas('invoice', function ($invoice) use ($search, $like) {
                        $invoice->where('invoice_number', 'like', $like($search));
                    })
                    ->orWhereHas('company', function ($company) use ($search, $searchCompact, $tokens, $like) {
                        $company->where(function ($cq) use ($search, $searchCompact, $tokens, $like) {
                            $cq->where('name', 'like', $like($search))
                                ->orWhere('tax_no', 'like', $like($search))
                                ->orWhere('email', 'like', $like($search))
                                ->orWhere('phone', 'like', $like($search));

                            if ($searchCompact !== '' && $searchCompact !== $search) {
                                $cq->orWhereRaw("REPLACE(REPLACE(`name`, ' ', ''), '\t', '') LIKE ?", [$like($searchCompact)]);
                            }

                            // Soft match: all meaningful tokens appear in the company name (order-independent).
                            if (count($tokens) >= 2) {
                                $cq->orWhere(function ($tokenQuery) use ($tokens, $like) {
                                    foreach ($tokens as $token) {
                                        $tokenQuery->where('name', 'like', $like((string) $token));
                                    }
                                });
                            }
                        });
                    });
            });
        }

        // Date range filter
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $query->filterDateRange($request->input('date_from'), $request->input('date_to'));
        }

        // Company filter
        if ($request->filled("company")) {
            $query->filterCompany($request->input('company'));
        }

        // Tax status filter
        if ($request->filled("tax_status")) {
            $query->filterTaxStatus($request->input('tax_status'));
        }

        // Invoice status filter
        if ($request->filled("invoice_status")) {
            if ($request->invoice_status == '1') {
                $query->whereHas('invoice');
            } else {
                $query->whereDoesntHave('invoice');
            }
        }

        return $query;
    }

    public function scopeFilterDate(Builder $query, ?string $date)
    {
        $query->when($date, function (Builder $query) use ($date) {
            $query->whereDate('created_at', $date);
        });
    }

    public function scopeFilterDateRange(Builder $query, ?string $dateFrom, ?string $dateTo)
    {
        $query->when($dateFrom || $dateTo, function (Builder $query) use ($dateFrom, $dateTo) {
            if ($dateFrom && $dateTo) {
                $query->whereBetween('created_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59']);
            } elseif ($dateFrom) {
                if ($this->isListingDate($dateFrom)) {
                    $query->where('created_at', '>=', $dateFrom . ' 00:00:00');
                } else {
                    $query->whereDate('created_at', '>=', $dateFrom);
                }
            } elseif ($dateTo) {
                if ($this->isListingDate($dateTo) && $dateTo !== '9999-12-31') {
                    $nextDay = (new \DateTimeImmutable($dateTo))->modify('+1 day')->format('Y-m-d');
                    $query->where('created_at', '<', $nextDay . ' 00:00:00');
                } else {
                    $query->whereDate('created_at', '<=', $dateTo);
                }
            }
        });
    }

    /** Only normalize real ISO calendar dates; preserve legacy coercion otherwise. */
    private function isListingDate(string $date): bool
    {
        if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $date)) {
            return false;
        }

        return checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    public function scopeFilterSearch(Builder $query, ?string $search)
    {
        $query->when($search, function (Builder $query) use ($search) {
            $query->whereHas('bookingContainers', function (Builder $q) use ($search) {
                $q->where('container_number', 'like', "%$search%");
            });
        });
    }
    public function scopeFilterCompany(Builder $query, ?string $company)
    {
        $query->when($company, function (Builder $query) use ($company) {
            $query->where('company_id', $company);
        });
    }
    public function scopeFilterTaxStatus(Builder $query, ?int $tax_status = null)
    {
        $query->when($tax_status, function (Builder $query) use ($tax_status) {
            $query->where('taxed', $tax_status);
        });
    }

    public function scopeFilterStage(Builder $query, ?string $stage)
    {
        $query->when($stage && $stage !== 'all', function (Builder $query) use ($stage) {
            switch ($stage) {
                case 'assigned':
                case 'specification':
                case '0':
                    $query->whereDoesntHave('invoice');
                    [$clearanceSql, $clearanceBindings] = ShipmentWorkflow::bookingSql(ShipmentWorkflow::DASHBOARD_ONLY, $query->getModel()->getTable());
                    $query->whereRaw("COALESCE({$clearanceSql}, 0) = 0", $clearanceBindings);
                    $query->whereHas('bookingContainers', function ($q) {
                        $q->where(function ($sub) {
                            $sub->where('status', 0)
                                ->orWhere(function ($q2) {
                                    $q2->where('status', 1)->where('superagent_specification_approved', 0);
                                });
                        });
                    });
                    break;

                case 'waiting':
                case 'waiting_loading':
                    $query->whereDoesntHave('invoice');
                    ShipmentWorkflow::constrainBookings($query, ShipmentWorkflow::WITH_WAITING);
                    $query->whereHas('bookingContainers', function ($q) {
                        $q->where('superagent_specification_approved', 1)
                          ->where('is_in_loading', 0)
                          ->where('superagent_loading_approved', 0);
                    });
                    break;

                case 'loading':
                case '1':
                    $this->filterPathStage($query, [ShipmentWorkflow::EXPORT], 1);
                    break;

                case 'unloading':
                case 'discharge':
                case '2':
                    $this->filterPathStage($query, [ShipmentWorkflow::EXPORT], 2);
                    break;

                case 'clearance':
                    // Clearance is dashboard-only now: treat old tab links as «بانتظار الفاتورة».
                    ShipmentWorkflow::constrainBookings($query, [ShipmentWorkflow::CLEARANCE]);
                    $query->whereDoesntHave('invoice');
                    break;

                case 'stuffing':
                case 'inbound_release':
                case 'inbound_empty_return':
                case 'reefer_loading':
                case 'reefer_unloading':
                    [$workflows, $slot] = ShipmentWorkflow::tab($stage);
                    $this->filterPathStage($query, $workflows, $slot);
                    break;

                case 'invoiced':
                case 'closed':
                case 'finished':
                case '3':
                    [$clearanceSql, $clearanceBindings] = ShipmentWorkflow::bookingSql(ShipmentWorkflow::DASHBOARD_ONLY, $query->getModel()->getTable());
                    $query->where(function ($sub) use ($clearanceSql, $clearanceBindings) {
                        $sub->whereHas('invoice')
                            ->orWhereHas('bookingContainers', function ($qc) {
                                $qc->where('superagent_unloading_approved', 1);
                            })
                            ->orWhereRaw($clearanceSql, $clearanceBindings);
                    });
                    break;
            }
        });
    }

    private function filterPathStage(Builder $query, array $workflows, int $slot): void
    {
        $query->whereDoesntHave('invoice');
        ShipmentWorkflow::constrainBookings($query, $workflows);
        $query->whereHas('bookingContainers', function ($q) use ($slot) {
            if ($slot === 1) {
                $q->where('superagent_specification_approved', 1)
                  ->where('is_in_loading', 1)
                  ->where('superagent_loading_approved', 0);
            } else {
                $q->where('superagent_loading_approved', 1)
                  ->where('superagent_unloading_approved', 0);
            }
        });
    }

    public function getStageInfoAttribute(): array
    {
        $containers = $this->relationLoaded('bookingContainers') ? $this->bookingContainers : $this->bookingContainers()->get();

        if ($this->relationLoaded('invoice') ? $this->invoice : $this->invoice()->exists()) {
            return [
                'key'   => 'invoiced',
                'label' => 'فواتير منتهية',
                'badge' => 'badge-dark',
                'icon'  => 'fas fa-check-double',
            ];
        }

        $workflow = ShipmentWorkflow::of($this);

        // Clearance is dashboard-only: after create it waits for invoice (no app stages).
        if (ShipmentWorkflow::isDashboardOnly($workflow)) {
            return [
                'key'   => 'invoiced',
                'label' => 'بانتظار الفاتورة',
                'badge' => 'badge-warning text-dark',
                'icon'  => 'fas fa-file-invoice',
            ];
        }

        if ($containers->isEmpty()) {
            return [
                'key'   => 'assigned',
                'label' => 'التخصيص',
                'badge' => 'badge-secondary',
                'icon'  => 'fas fa-tasks',
            ];
        }

        // Ops finished (incl. short paths that auto-close unused slots)
        // but no invoice yet — do not label as "فواتير منتهية".
        if ($containers->every(fn ($c) => (int) $c->superagent_unloading_approved === 1)) {
            return [
                'key'   => 'invoiced',
                'label' => 'بانتظار الفاتورة',
                'badge' => 'badge-warning text-dark',
                'icon'  => 'fas fa-file-invoice',
            ];
        }

        if ($containers->contains(fn($c) => $c->superagent_loading_approved == 1 && $c->superagent_unloading_approved == 0)) {
            return [
                'key'   => ShipmentWorkflow::hasStage($workflow, 2) ? ShipmentWorkflow::stageKey($workflow, 2) : 'unloading',
                'label' => ShipmentWorkflow::hasStage($workflow, 2) ? ShipmentWorkflow::label($workflow, 2) : 'التعتيق',
                'badge' => 'badge-info',
                'icon'  => 'fas fa-dolly',
            ];
        }

        if ($containers->contains(fn($c) => $c->superagent_specification_approved == 1 && $c->is_in_loading == 1 && $c->superagent_loading_approved == 0)) {
            return [
                'key'   => ShipmentWorkflow::stageKey($workflow, 1),
                'label' => ShipmentWorkflow::label($workflow, 1),
                'badge' => 'badge-primary',
                'icon'  => 'fas fa-truck-loading',
            ];
        }

        if ($containers->contains(fn($c) => $c->superagent_specification_approved == 1 && $c->is_in_loading == 0 && $c->superagent_loading_approved == 0)) {
            return [
                'key'   => 'waiting',
                'label' => 'الانتظار',
                'badge' => 'badge-warning text-dark',
                'icon'  => 'fas fa-hourglass-half',
            ];
        }

        return [
            'key'   => 'assigned',
            'label' => 'التخصيص',
            'badge' => 'badge-secondary',
            'icon'  => 'fas fa-tasks',
        ];
    }

    /**
     * Random 5-digit code for customer tracking links / invoice middle segment (not sequential).
     */
    public static function generateUniquePublicCode(): string
    {
        for ($i = 0; $i < 80; $i++) {
            $code = (string) random_int(10000, 99999);
            if (! static::where('public_code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('تعذر توليد الرقم الداخلي');
    }

    public function ensurePublicCode(): string
    {
        if (filled($this->public_code) && preg_match('/^\d{5}$/', (string) $this->public_code)) {
            return (string) $this->public_code;
        }

        $code = static::generateUniquePublicCode();
        $this->forceFill(['public_code' => $code])->saveQuietly();

        return $code;
    }

    /** Code used in WhatsApp/email track URLs and customer-facing copy. */
    public function trackCode(): string
    {
        return $this->ensurePublicCode();
    }

    protected static function booted()
    {
        static::creating(function ($booking) {
            if (Auth::check()) {
                $booking->user_id = Auth::id();
            }
            if (empty($booking->public_code)) {
                $booking->public_code = static::generateUniquePublicCode();
            }
        });
    }
}
