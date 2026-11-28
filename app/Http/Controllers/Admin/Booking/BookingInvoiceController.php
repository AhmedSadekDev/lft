<?php

namespace App\Http\Controllers\Admin\Booking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InvoiceRequest;
use App\Models\Booking;
use App\Models\Invoice;
use App\Services\InvoicePrintBuilder;
use App\Support\InvoiceCurrency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingInvoiceController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request, Booking $booking)
    {
        $booking->loadExpensesForDisplay();
        $invoice_number = Invoice::getNextInvoiceNumberForBooking($booking);
        $currency = InvoiceCurrency::normalize($request->get('currency', InvoiceCurrency::EGP));

        $booking->loadMissing('bookingContainers');
        // Fill empty trip prices from بيان الأسعار only — keep special/manual prices.
        app(\App\Services\CompanyTransportationPriceResolver::class)->fillMissingPricesOnBooking($booking);
        $transportation_total = $booking->transportationTotalForCurrency($currency);
        $taxed_services_total = $booking->servicesTotalForCurrency($booking->taxed_services(), $currency);
        $untaxed_services_total = $booking->untaxedServicesTotalForCurrency($currency);
        $usd_services_total = InvoiceCurrency::isUsd($currency) ? 0 : $booking->foreignUsdTotal();
        $input = [
            'method'            => 'POST',
            'action'            => route('booking-invoices.store', ['booking' => $booking->id]),

            'booking'           => $booking,
            'invoice_number'    => $invoice_number,
            'invoice_currency'  => $currency,

            'transportation_total' => $transportation_total,
            'taxed_services_total' => $taxed_services_total,
            'untaxed_services_total' => $untaxed_services_total,
            'usd_services_total' => $usd_services_total,
        ];



        return view('admin.bookings.booking-invoices.create', $input);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(InvoiceRequest $request, Booking $booking)
    {
        DB::beginTransaction();
        try {
            if ($booking->invoice()->lockForUpdate()->exists()) {
                DB::rollBack();

                return redirect()
                    ->route('bookings.show', $booking)
                    ->with('error', 'هذا الحجز لديه فاتورة بالفعل');
            }

            $invoice_number = Invoice::allocateUniqueInvoiceNumber(
                $booking,
                $request->invoice_number
            );

            $currency = InvoiceCurrency::normalize($request->input('currency', InvoiceCurrency::EGP));
            $booking->loadMissing('bookingContainers');
            app(\App\Services\CompanyTransportationPriceResolver::class)->fillMissingPricesOnBooking($booking);
            $invoice_data = array_merge(
                [
                    'invoice_number' => $invoice_number,
                    'currency' => $currency,
                    // Pure USD invoices store totals in the primary columns; EGP invoices keep USD aside.
                    'usd_amount' => InvoiceCurrency::isUsd($currency) ? 0 : $booking->foreignUsdTotal(),
                    'booking_id' => $booking->id,

                    'transportation_json' => $booking->bookingContainers,
                    'taxed_services_json' => $booking->taxed_services,
                    'untaxed_services_json' => $booking->untaxed_services,

                    'transportation_total_before_vat' => $booking->transportationTotalForCurrency($currency),
                    'taxed_services_total_before_vat' => $booking->servicesTotalForCurrency($booking->taxed_services(), $currency),
                    'untaxed_services_total_before_vat' => $booking->untaxedServicesTotalForCurrency($currency),
                ],
                $request->only([
                    'value_added_tax',
                    'discount',
                    'sales_tax',
                    'adjustment_type',
                    'adjustment_reason',
                ])
            );
            $invoice_data = $this->normalizeInvoiceAdjustment($invoice_data, $request);
            Invoice::create($invoice_data);
            DB::commit();

            return redirect()->route('bookings.show', $booking)->with('success', __('alerts.added_successfully'));
        } catch (\Throwable $th) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error($th);

            return redirect()
                ->route('bookings.show', $booking)
                ->with('error', $th->getMessage() ?: __('alerts.error_occurred'));
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function show(Invoice $booking_invoice)
    {
        $booking = $booking_invoice->booking;
        if (!$booking) {
            return redirect()->back()->with('error', 'هذه الفاتورة لا يمكن عرضها لأن الحجز غير موجود');
        }

        $booking->loadExpensesForDisplay();

        $printData = (new InvoicePrintBuilder())->build($booking_invoice);

        // Backward-compatible aliases used by older partials
        $attachment_rows = $printData['receipt']['items']
            ->concat($printData['additional']['items'])
            ->values();

        return view('admin.bookings.booking-invoices.show', [
            'invoice' => $booking_invoice,
            'booking' => $booking,
            'printData' => $printData,
            'taxGroup' => $printData['tax'],
            'receiptGroup' => $printData['receipt'],
            'additionalGroup' => $printData['additional'],
            'combinedItems' => $printData['combined_items'],
            'combinedTotal' => $printData['combined_total'],
            'attachment_rows' => $attachment_rows,
            'agent_expenses_attachment_total' => $printData['additional']['items']
                ->filter(fn ($item) => is_object($item) && ($item->type ?? null) === 'agent_expense_attachment')
                ->sum(fn ($item) => (float) ($item->expense->value ?? $item->price ?? 0)),
        ]);
    }

    /**
     * Download the invoice (printed pages + all attached images) as one PDF.
     * File name: "{company} - {invoice number} - {booking number}.pdf"
     */
    public function downloadPdf(Invoice $booking_invoice)
    {
        $booking = $booking_invoice->booking;
        if (! $booking) {
            return redirect()->back()->with('error', 'هذه الفاتورة لا يمكن تحميلها لأن الحجز غير موجود');
        }

        try {
            $booking->loadExpensesForDisplay();
            $printData = (new InvoicePrintBuilder())->build($booking_invoice);
            $result = app(\App\Services\InvoicePdfBuilder::class)->build($booking_invoice, $printData);
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::error($th);

            return redirect()->back()->with('error', 'تعذر إنشاء ملف PDF: ' . $th->getMessage());
        }

        $filename = $result['filename'];
        $asciiFallback = 'invoice-' . $booking_invoice->id . '.pdf';

        return response($result['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $asciiFallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename),
            'Content-Length' => (string) strlen($result['content']),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function edit(Invoice $booking_invoice)
    {
        $booking = $booking_invoice->booking;
        if (!$booking)
            return redirect()->back()->with('error', 'هذه الفاتورة لا يمكن تعديلها لأن الحجز غير موجود');

        $booking->loadExpensesForDisplay();

        $currency = InvoiceCurrency::normalize(
            request()->get('currency', $booking_invoice->currency ?? InvoiceCurrency::EGP)
        );
        $booking->loadMissing('bookingContainers');
        app(\App\Services\CompanyTransportationPriceResolver::class)->fillMissingPricesOnBooking($booking);
        $transportation_total = $booking->transportationTotalForCurrency($currency);
        $taxed_services_total = $booking->servicesTotalForCurrency($booking->taxed_services(), $currency);
        $untaxed_services_total = $booking->untaxedServicesTotalForCurrency($currency);
        $usd_services_total = InvoiceCurrency::isUsd($currency) ? 0 : $booking->foreignUsdTotal();

        $input = [
            'method'            => 'PUT',
            'action'            => route('booking-invoices.update', ['booking_invoice' => $booking_invoice->id]),

            'invoice'           => $booking_invoice,
            'booking'           => $booking,
            'invoice_number'    => $booking->invoice->invoice_number,
            'invoice_currency'  => $currency,

            'transportation_total' => $transportation_total,
            'taxed_services_total' => $taxed_services_total,
            'untaxed_services_total' => $untaxed_services_total,
            'usd_services_total' => $usd_services_total,
        ];

        return view('admin.bookings.booking-invoices.edit', $input);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function update(InvoiceRequest $request, Invoice $booking_invoice)
    {
        DB::beginTransaction();
        try {
            $booking = $booking_invoice->booking;
            $invoice_number = trim((string) $request->invoice_number);
            if (
                $invoice_number !== ''
                && $invoice_number !== $booking_invoice->invoice_number
                && Invoice::where('invoice_number', $invoice_number)->exists()
            ) {
                DB::rollBack();

                return redirect()->back()->with('error', 'رقم الفاتورة مستخدم بالفعل');
            }

            $currency = InvoiceCurrency::normalize($request->input('currency', $booking_invoice->currency ?? InvoiceCurrency::EGP));
            $booking->loadMissing('bookingContainers');
            app(\App\Services\CompanyTransportationPriceResolver::class)->fillMissingPricesOnBooking($booking);
            $invoice_data = array_merge(
                [
                    'booking_id' => $booking->id,
                    'currency' => $currency,
                    'usd_amount' => InvoiceCurrency::isUsd($currency) ? 0 : $booking->foreignUsdTotal(),

                    'transportation_json' => $booking->bookingContainers,
                    'taxed_services_json' => $booking->taxed_services,
                    'untaxed_services_json' => $booking->untaxed_services,

                    'transportation_total_before_vat' => $booking->transportationTotalForCurrency($currency),
                    'taxed_services_total_before_vat' => $booking->servicesTotalForCurrency($booking->taxed_services(), $currency),
                    'untaxed_services_total_before_vat' => $booking->untaxedServicesTotalForCurrency($currency),
                    'invoice_number' => $invoice_number !== '' ? $invoice_number : $booking_invoice->invoice_number,
                ],
                $request->only([
                    'value_added_tax',
                    'discount',
                    'sales_tax',
                    'adjustment_type',
                    'adjustment_reason',
                ])
            );
            $invoice_data = $this->normalizeInvoiceAdjustment($invoice_data, $request);
            $booking_invoice->update($invoice_data);
            DB::commit();
            return back()
                ->with('success', __('alerts.added_successfully'));
        } catch (\Throwable $th) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error($th);
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Invoice  $invoice
     * @return \Illuminate\Http\Response
     */
    public function destroy(Invoice $booking_invoice)
    {
        DB::beginTransaction();
        try {
            if ($booking_invoice->invoicePayments()->exists()) {
                DB::rollBack();
                return redirect()
                    ->back()
                    ->with('error', 'لا يمكن حذف الفاتورة بعد تسجيل أي عملية سداد عليها');
            }

            $booking = $booking_invoice->booking;
            $booking_invoice->delete();
            DB::commit();

            if ($booking) {
                return redirect()
                    ->route('bookings.show', $booking->id)
                    ->with('success', __('alerts.deleted_successfully'));
            }

            return redirect()
                ->route('bookings.index')
                ->with('success', __('alerts.deleted_successfully'));
        } catch (\Throwable $th) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error($th);
            return redirect()->back()->with('error', $th->getMessage());
        }
    }

    /**
     * Print standalone commercial discount/addition notice for an invoice.
     */
    public function printAdjustmentNotice(Invoice $booking_invoice)
    {
        $amount = $booking_invoice->commercialAdjustmentAmount();
        if ($amount <= 0) {
            return redirect()
                ->route('booking-invoices.show', $booking_invoice)
                ->with('error', 'لا يوجد خصم أو إضافة على هذه الفاتورة');
        }

        $booking_invoice->loadMissing('booking.company');

        return view('admin.bookings.booking-invoices.adjustment-notice', [
            'invoice' => $booking_invoice,
            'company' => $booking_invoice->booking?->company,
            'amount' => $amount,
            'type' => $booking_invoice->isAdditionAdjustment() ? 'addition' : 'discount',
            'typeLabel' => $booking_invoice->isAdditionAdjustment() ? 'إشعار إضافة' : 'إشعار خصم',
            'reason' => $booking_invoice->adjustment_reason,
        ]);
    }

    private function normalizeInvoiceAdjustment(array $data, \Illuminate\Http\Request $request): array
    {
        $type = in_array($request->input('adjustment_type'), ['discount', 'addition'], true)
            ? $request->input('adjustment_type')
            : 'discount';
        $amount = round(abs((float) ($data['discount'] ?? 0)), 2);
        $reason = trim((string) $request->input('adjustment_reason', ''));

        if ($amount > 0 && $reason === '') {
            throw new \InvalidArgumentException('سبب الخصم / الإضافة مطلوب عند وجود مبلغ');
        }

        $data['adjustment_type'] = $type;
        $data['discount'] = $amount;
        $data['adjustment_reason'] = $amount > 0 ? $reason : null;

        return $data;
    }
}
