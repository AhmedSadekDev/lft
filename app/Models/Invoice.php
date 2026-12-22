<?php

namespace App\Models;

use App\Support\InvoiceCurrency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_number',
        'currency',
        'usd_amount',
        'booking_id',

        'booking_json',
        'transportation_json',
        'taxed_services_json',
        'untaxed_services_json',

        'transportation_total_before_vat',
        'taxed_services_total_before_vat',
        'untaxed_services_total_before_vat',

        'value_added_tax',
        'sales_tax',
        'discount',
        'adjustment_type',
        'adjustment_reason',
        'print_overrides',
    ];

    protected $attributes = [
        'currency' => InvoiceCurrency::EGP,
        'usd_amount' => 0,
        'adjustment_type' => 'discount',
    ];

    protected $casts = [
        'booking_json' => 'json',
        'transportation_json' => 'json',
        'taxed_services_json' => 'json',
        'untaxed_services_json' => 'json',
        'print_overrides' => 'array',
        'usd_amount' => 'float',
    ];

    public function isUsd(): bool
    {
        return InvoiceCurrency::isUsd($this->currency ?? InvoiceCurrency::EGP);
    }

    /**
     * USD receivable for hybrid EGP invoices.
     * Use the greater of live booking USD lines and stored invoices.usd_amount
     * so stale-zero lines don't wipe a correct snapshot (and vice versa).
     * Pure USD invoices return 0 — their primary total already lives in the USD bucket.
     */
    public function resolveUsdReceivableAmount(): float
    {
        if ($this->isUsd()) {
            return 0.0;
        }

        $stored = round((float) ($this->usd_amount ?? 0), 2);
        $booking = $this->resolveBookingForUsd();

        if (! $booking) {
            return $stored;
        }

        $live = round((float) $booking->foreignUsdTotal(), 2);

        return max($live, $stored);
    }

    /**
     * Primary USD ledger amount for a pure-USD invoice when stored totals are empty.
     */
    public function resolvePureUsdFallbackAmount(): float
    {
        if (! $this->isUsd()) {
            return 0.0;
        }

        $booking = $this->resolveBookingForUsd();

        return $booking ? round((float) $booking->foreignUsdTotal(), 2) : 0.0;
    }

    private function resolveBookingForUsd(): ?object
    {
        if ($this->relationLoaded('booking')) {
            $booking = $this->booking;
        } elseif ($this->booking_id) {
            $booking = $this->booking()
                ->with(['bookingContainers', 'bookingServices', 'expenses'])
                ->first();
        } else {
            $booking = null;
        }

        if ($booking && method_exists($booking, 'loadMissing')) {
            $booking->loadMissing(['bookingContainers', 'bookingServices', 'expenses']);
        }

        return $booking;
    }

    /**
     * Persist invoices.usd_amount from the booking's current USD lines.
     */
    public static function refreshUsdAmountForBooking(Booking $booking): void
    {
        $invoice = $booking->relationLoaded('invoice')
            ? $booking->invoice
            : $booking->invoice()->first();

        if (! $invoice || $invoice->isUsd()) {
            return;
        }

        $booking->loadMissing(['bookingContainers', 'bookingServices', 'expenses']);
        $usd = round((float) $booking->foreignUsdTotal(), 2);

        if (round((float) ($invoice->usd_amount ?? 0), 2) === $usd) {
            return;
        }

        $invoice->forceFill(['usd_amount' => $usd])->save();
    }

    public function currencySymbol(): string
    {
        return InvoiceCurrency::symbol($this->currency ?? InvoiceCurrency::EGP);
    }

    public function currencyLabel(string $locale = 'ar'): string
    {
        return InvoiceCurrency::label($this->currency ?? InvoiceCurrency::EGP, $locale);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function invoicePayments()
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function getSavedTransportationAttribute()
    {
        return BookingContainer::hydrate([$this->transportation_json])->first();
    }
    public function getSavedTaxedServicesAttribute()
    {
        return BookingService::hydrate([$this->taxed_services_json])->first();
    }
    public function getSavedUntaxedServicesAttribute()
    {
        return BookingService::hydrate([$this->untaxed_services_json])->first();
    }
    public function getSavedBookingAttribute()
    {
        return Booking::hydrate([$this->booking_json])->first();
    }

    /**
     * أعلى مسلسل فاتورة (الجزء الأخير) لهذه الشركة في هذه السنة.
     * كل شركة لها مسلسل مستقل، ويبدأ من جديد مع السنة الجديدة.
     */
    protected static function maxInvoiceSequenceForCompanyYear(int $companyId, string $year): int
    {
        $numbers = self::query()
            ->where('invoice_number', 'like', $year . '-%')
            ->whereHas('booking', function ($query) use ($companyId) {
                if ($companyId > 0) {
                    $query->where('company_id', $companyId);
                } else {
                    $query->whereNull('company_id');
                }
            })
            ->pluck('invoice_number');

        $max = 0;
        foreach ($numbers as $number) {
            if (preg_match('/-(\d+)$/', (string) $number, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max;
    }

    protected static function formatInvoiceNumber(string $year, string $publicCode, int $sequence): string
    {
        return $year . '-' . $publicCode . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * تنسيق رقم الفاتورة: YYYY-{public_code}-###
     * السنة + الكود الداخلي للحجز (5 أرقام) + مسلسل هذه الشركة فقط داخل السنة.
     * مثال: أول فاتورة للشركة 2026-48291-001، والتالية 2026-71002-002.
     */
    public static function getNextInvoiceNumberForBooking(Booking $booking): string
    {
        $year = date('Y');
        $publicCode = $booking->ensurePublicCode();
        $nextSequence = self::maxInvoiceSequenceForCompanyYear((int) $booking->company_id, $year) + 1;

        return self::formatInvoiceNumber($year, $publicCode, $nextSequence);
    }

    /**
     * @deprecated Use getNextInvoiceNumberForBooking()
     */
    public static function getNextInvoiceNumberForCompany(int $company_id): string
    {
        $booking = Booking::query()->where('company_id', $company_id)->latest('id')->first();
        if ($booking) {
            return self::getNextInvoiceNumberForBooking($booking);
        }

        $year = date('Y');
        $nextSequence = self::maxInvoiceSequenceForCompanyYear($company_id, $year) + 1;

        return self::formatInvoiceNumber($year, '00000', $nextSequence);
    }

    /**
     * يخصص رقم فاتورة فريد داخل المعاملة الحالية للحجز.
     * المسلسل يُحسب على فواتير نفس الشركة في نفس السنة.
     */
    public static function allocateUniqueInvoiceNumber(Booking|int $bookingOrCompanyId, ?string $preferred = null): string
    {
        $booking = $bookingOrCompanyId instanceof Booking
            ? $bookingOrCompanyId
            : Booking::query()->where('company_id', $bookingOrCompanyId)->latest('id')->first();

        abort_unless($booking, 422, 'الحجز مطلوب لتوليد رقم الفاتورة');

        $year = date('Y');
        $companyId = (int) $booking->company_id;
        $publicCode = $booking->ensurePublicCode();

        self::query()
            ->where('invoice_number', 'like', $year . '-%')
            ->whereHas('booking', function ($query) use ($companyId) {
                if ($companyId > 0) {
                    $query->where('company_id', $companyId);
                } else {
                    $query->whereNull('company_id');
                }
            })
            ->lockForUpdate()
            ->get(['id']);

        $preferred = is_string($preferred) ? trim($preferred) : '';
        if ($preferred !== '' && ! self::where('invoice_number', $preferred)->exists()) {
            return $preferred;
        }

        $sequence = self::maxInvoiceSequenceForCompanyYear($companyId, $year) + 1;
        for ($i = 0; $i < 1000; $i++, $sequence++) {
            $candidate = self::formatInvoiceNumber($year, $publicCode, $sequence);
            if (! self::where('invoice_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new \RuntimeException('تعذر توليد رقم فاتورة جديد');
    }

    public function getInvoiceTotalBeforeTaxAttribute()
    {
        $invoiceCurrency = InvoiceCurrency::normalize($this->currency ?? InvoiceCurrency::EGP);

        // حساب مجموع الخدمات الخاضعة للضريبة غير الإيصالات
        $nonReceiptTaxedServicesTotal = 0;
        if ($this->booking) {
            $taxedServices = $this->booking->getTaxedServices()->get();
            foreach ($taxedServices as $service) {
                $fullName = $service->full_name ?? '';
                // استبعاد الإيصالات من الحساب
                if (stripos($fullName, 'ايصالات') === false && stripos($fullName, 'receipt') === false) {
                    $nonReceiptTaxedServicesTotal += InvoiceCurrency::invoiceLineAmount($service, $invoiceCurrency);
                }
            }
        }

        $transportation = (float) $this->transportation_total_before_vat;
        // Pure USD invoices: transportation snapshot is already in USD (entered on containers).

        return round($transportation + (float) $nonReceiptTaxedServicesTotal, 2);
    }

    public function getValueAddedTaxAmountAttribute()
    {
        // round أولاً لتجنب خطأ الفاصلة العائمة مع ceil (مثال: 191000*0.14 => 26740.000000000004)
        return round(
            (float) $this->invoice_total_before_tax * ((float) $this->value_added_tax / 100),
            2
        );
    }

    public function getSalesTaxAmountAttribute()
    {
        return round(
            (float) $this->invoice_total_before_tax * ((float) $this->sales_tax / 100),
            2
        );
    }

    public function getInvoiceTotalAfterTaxAttribute()
    {
        return round(
            (float) $this->invoice_total_before_tax + (float) $this->value_added_tax_amount,
            2
        );
    }

    public function getDiscountAmountAttribute()
    {
        // Discount amount is fixed cost, so it's directly the discount value
        return $this->discount;
    }

    /**
     * Tax-paper total after VAT (commercial discount is NOT applied here).
     * Kept as alias of after-tax for ETA / tax documents.
     */
    public function getInvoiceTotalAfterDiscountAttribute()
    {
        return round((float) $this->invoice_total_after_tax, 2);
    }

    /**
     * Commercial discount amount (fixed), shown on the annex only.
     */
    public function getCommercialDiscountAmountAttribute()
    {
        return $this->isAdditionAdjustment()
            ? 0.0
            : round(abs((float) ($this->discount ?? 0)), 2);
    }

    public function isAdditionAdjustment(): bool
    {
        return ($this->adjustment_type ?? 'discount') === 'addition';
    }

    /** Absolute commercial adjustment amount (discount or addition). */
    public function commercialAdjustmentAmount(): float
    {
        return round(abs((float) ($this->discount ?? 0)), 2);
    }

    /** Signed: addition positive, discount negative — applied to grand total after the three groups. */
    public function commercialAdjustmentSigned(): float
    {
        $amount = $this->commercialAdjustmentAmount();

        return $this->isAdditionAdjustment() ? $amount : -$amount;
    }

    public function adjustmentTypeLabel(): string
    {
        return $this->isAdditionAdjustment() ? 'إضافة' : 'خصم';
    }

    /**
     * Grand receivable matching the printed invoice (I + R + S ± commercial adjustment).
     * Stored taxed-service snapshots must not be added on top of invoice_total_before_tax,
     * because that accessor already includes non-receipt taxed services.
     */
    public function receivableTotal(): float
    {
        try {
            if (! $this->relationLoaded('booking') && $this->booking_id) {
                $this->load('booking');
            }
            if ($this->booking) {
                $print = app(\App\Services\InvoicePrintBuilder::class)->build($this);

                return round((float) ($print['combined_total'] ?? 0), 2);
            }
        } catch (\Throwable $e) {
            // Fall back to stored fields when print lines cannot be rebuilt.
        }

        return $this->receivableTotalFromStoredFields();
    }

    /**
     * Stored-field fallback without double-counting taxed services already inside
     * the live invoice_total_before_tax accessor.
     */
    public function receivableTotalFromStoredFields(): float
    {
        $transport = (float) ($this->transportation_total_before_vat ?? 0);
        $beforeTax = (float) ($this->invoice_total_before_tax ?? 0);
        $taxedStored = (float) ($this->taxed_services_total_before_vat ?? 0);
        $untaxedStored = (float) ($this->untaxed_services_total_before_vat ?? 0);
        $alreadyIncludedTaxed = max(0.0, round($beforeTax - $transport, 2));
        $taxedStillToAdd = max(0.0, round($taxedStored - $alreadyIncludedTaxed, 2));

        return round(
            $beforeTax
            + $taxedStillToAdd
            + $untaxedStored
            + (float) ($this->value_added_tax_amount ?? 0)
            - (float) ($this->sales_tax_amount ?? 0)
            + (float) $this->commercialAdjustmentSigned(),
            2
        );
    }

    /** Subtotal before VAT of tax paper + attached service lines (for list "قبل الضريبة"). */
    public function receivableBeforeTax(): float
    {
        return round(
            (float) ($this->invoice_total_before_tax ?? 0)
            + (float) ($this->taxed_services_total_before_vat ?? 0)
            + (float) ($this->untaxed_services_total_before_vat ?? 0),
            2
        );
    }

}
