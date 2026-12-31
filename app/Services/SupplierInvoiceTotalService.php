<?php

namespace App\Services;

use App\Models\BookingService;
use App\Models\Receipt;
use App\Support\InvoiceCurrency;
use Illuminate\Support\Collection;

class SupplierInvoiceTotalService
{
    /**
     * Sum supplier-paid lines that share one supplier and one invoice number.
     * EGP and USD stay in separate totals so the figure can be matched to the supplier invoice.
     *
     * @return array{
     *     supplier_id: int,
     *     supplier_invoice_number: string,
     *     receipts_count: int,
     *     totals: array{EGP: float, USD: float},
     *     lines: list<array{label: string, booking_number: ?string, amount: float, currency: string}>
     * }
     */
    public function summarize(
        int $supplierId,
        string $invoiceNumber,
        ?int $excludeReceiptId = null,
        ?int $excludeBookingServiceId = null
    ): array {
        $invoiceNumber = trim($invoiceNumber);
        $excludedServiceIds = $this->excludedServiceIds($excludeReceiptId, $excludeBookingServiceId);

        $receipts = Receipt::query()
            ->with(['booking:id,booking_number', 'bookingService.service:id,name'])
            ->where('payment_source', Receipt::PAYMENT_SOURCE_SUPPLIER)
            ->where('supplier_id', $supplierId)
            ->whereRaw('TRIM(supplier_invoice_number) = ?', [$invoiceNumber])
            ->when($excludeReceiptId, fn ($query) => $query->where('id', '!=', $excludeReceiptId))
            ->when($excludedServiceIds !== [], function ($query) use ($excludedServiceIds) {
                $query->where(function ($inner) use ($excludedServiceIds) {
                    $inner->whereNull('booking_service_id')
                        ->orWhereNotIn('booking_service_id', $excludedServiceIds);
                });
            })
            ->orderBy('id')
            ->get();

        $linkedServiceIds = $receipts
            ->pluck('booking_service_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $orphanServices = BookingService::query()
            ->with(['booking:id,booking_number', 'service:id,name'])
            ->where('payment_type', 'supplier')
            ->where('supplier_id', $supplierId)
            ->whereRaw('TRIM(supplier_invoice_number) = ?', [$invoiceNumber])
            ->when($linkedServiceIds !== [], fn ($query) => $query->whereNotIn('id', $linkedServiceIds))
            ->when($excludedServiceIds !== [], fn ($query) => $query->whereNotIn('id', $excludedServiceIds))
            ->orderBy('id')
            ->get();

        $lines = $receipts
            ->map(fn (Receipt $receipt) => $this->receiptLine($receipt))
            ->concat($orphanServices->map(fn (BookingService $service) => $this->serviceLine($service)))
            ->values();

        return [
            'supplier_id' => $supplierId,
            'supplier_invoice_number' => $invoiceNumber,
            'receipts_count' => $lines->count(),
            'totals' => [
                'EGP' => $this->sumCurrency($lines, InvoiceCurrency::EGP),
                'USD' => $this->sumCurrency($lines, InvoiceCurrency::USD),
            ],
            'lines' => $lines->all(),
        ];
    }

    /**
     * @return list<int>
     */
    private function excludedServiceIds(?int $excludeReceiptId, ?int $excludeBookingServiceId): array
    {
        $ids = [];

        if ($excludeBookingServiceId) {
            $ids[] = $excludeBookingServiceId;
        }

        if ($excludeReceiptId) {
            $linkedId = Receipt::query()->whereKey($excludeReceiptId)->value('booking_service_id');
            if ($linkedId) {
                $ids[] = (int) $linkedId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return array{label: string, booking_number: ?string, amount: float, currency: string}
     */
    private function receiptLine(Receipt $receipt): array
    {
        $service = $receipt->bookingService;
        if ($service) {
            $line = $this->serviceLine($service);
            $line['booking_number'] = $receipt->booking?->booking_number ?: $line['booking_number'];

            return $line;
        }

        return [
            'label' => filled($receipt->notes) ? (string) $receipt->notes : ('إيصال #' . $receipt->id),
            'booking_number' => $receipt->booking?->booking_number,
            'amount' => round((float) $receipt->cost, 2),
            'currency' => InvoiceCurrency::EGP,
        ];
    }

    /**
     * @return array{label: string, booking_number: ?string, amount: float, currency: string}
     */
    private function serviceLine(BookingService $service): array
    {
        $currency = InvoiceCurrency::normalize($service->currency);
        $amount = $currency === InvoiceCurrency::USD
            ? round((float) ($service->foreign_amount ?? 0), 2)
            : round((float) ($service->price ?? 0), 2);

        return [
            'label' => $service->service?->name ?: ('بند #' . $service->id),
            'booking_number' => $service->booking?->booking_number,
            'amount' => $amount,
            'currency' => $currency,
        ];
    }

    /**
     * @param  Collection<int, array{amount: float, currency: string}>  $lines
     */
    private function sumCurrency(Collection $lines, string $currency): float
    {
        return round((float) $lines->where('currency', $currency)->sum('amount'), 2);
    }
}
