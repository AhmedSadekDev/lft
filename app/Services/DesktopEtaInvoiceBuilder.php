<?php

namespace App\Services;

use App\Mappers\InvoicePrintSectionMapper;
use App\Mappers\ServiceCategoryStatusMapper;
use App\Models\AgentExpense;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\CompanyFatoorah;
use App\Models\Invoice;
use App\Support\EtaInvoiceType;
use App\Support\EtaMoney;
use App\Support\InvoiceCurrency;

class DesktopEtaInvoiceBuilder
{
    private InvoicePrintOverrideService $overrides;

    public function __construct(?InvoicePrintOverrideService $overrides = null)
    {
        $this->overrides = $overrides ?? app(InvoicePrintOverrideService::class);
    }

    /**
     * @return array{invoiceData: array<string, mixed>, reference_id: int}
     */
    public function build(Booking $book, CompanyFatoorah $company, string $invoiceType, string $formattedDateTime): array
    {
        $with = [
            'company',
            'factory',
            'bookingContainers.branch.factory',
            'bookingContainers.delivery_policies.driver',
            'bookingContainers.delivery_policies.car',
            'bookingContainers.departure',
            'bookingContainers.loading',
            'bookingServices.service.serviceCategory',
            'invoice',
        ];
        if (ReeferOrderService::detailsTableReady()) {
            $with[] = 'bookingContainers.reeferDetail';
        }
        $book->loadMissing($with);

        $invoice = $book->relationLoaded('invoice')
            ? $book->invoice
            : Invoice::where('booking_id', $book->id)->first();

        $invoiceCurrency = InvoiceCurrency::normalize($invoice?->currency ?? InvoiceCurrency::EGP);
        $invoiceLines = [];
        $usdLinesMissingRate = 0;

        foreach ($book->bookingContainers as $container) {
            $money = $this->etaUnitMoney($container);
            if ($money === null) {
                if ($this->usdAmountWithoutRate($container)) {
                    $usdLinesMissingRate++;
                }
                continue;
            }

            $invoiceLines[] = $this->line(
                description: $this->containerDescription($book, $container),
                itemCode: $company->itemCodeForType($invoiceType),
                amount: $money['amountEGP'],
                hasVat: EtaInvoiceType::hasVat($invoiceType),
                internalCode: 'C' . $container->id,
                unitValue: $money['unitValue']
            );
        }

        foreach ($book->bookingServices as $bookingService) {
            if ($invoice && $this->overrides->isServiceHidden($invoice, (int) $bookingService->id)) {
                continue;
            }

            // ETA: tax block + clearance/other (e.g. فرق عبارة). Never receipts.
            $section = $this->resolveServiceSection($bookingService);
            if (! $this->shouldIncludeServiceOnEta($bookingService, $section)) {
                continue;
            }

            $override = $invoice ? $this->overrideAmount($invoice, 'service', (int) $bookingService->id) : null;
            $money = $this->etaUnitMoney($bookingService, $override);
            if ($money === null) {
                if ($this->usdAmountWithoutRate($bookingService, $override)) {
                    $usdLinesMissingRate++;
                }
                continue;
            }

            $taxed = $this->isTaxedSection($section, $bookingService->service?->serviceCategory?->service_status);
            [$itemCode, $hasVat] = $this->codeAndVatForLine($company, $invoiceType, $taxed);

            $invoiceLines[] = $this->line(
                description: $this->withUsdReference($this->serviceDescription($bookingService), $bookingService),
                itemCode: $itemCode,
                amount: $money['amountEGP'],
                hasVat: $hasVat,
                internalCode: 'S' . $bookingService->id,
                unitValue: $money['unitValue']
            );
        }

        $expenses = AgentExpense::forBooking($book->id)
            ->standaloneFromBookingService()
            ->with(['service.serviceCategory'])
            ->orderBy('id')
            ->get();

        foreach ($expenses as $expense) {
            if ($invoice && $this->overrides->isExpenseHidden($invoice, (int) $expense->id)) {
                continue;
            }

            $section = $expense->service?->serviceCategory?->invoice_print_section;
            if (! $this->shouldIncludeExpenseOnEta($expense, $section)) {
                continue;
            }

            $override = $invoice ? $this->overrideAmount($invoice, 'expense', (int) $expense->id) : null;
            $money = $this->etaUnitMoney($expense, $override);
            if ($money === null) {
                if ($this->usdAmountWithoutRate($expense, $override)) {
                    $usdLinesMissingRate++;
                }
                continue;
            }

            $taxed = $this->isTaxedSection($section, $expense->service?->serviceCategory?->service_status);
            [$itemCode, $hasVat] = $this->codeAndVatForLine($company, $invoiceType, $taxed);

            $invoiceLines[] = $this->line(
                description: $this->withUsdReference($this->expenseDescription($expense), $expense),
                itemCode: $itemCode,
                amount: $money['amountEGP'],
                hasVat: $hasVat,
                internalCode: 'E' . $expense->id,
                unitValue: $money['unitValue']
            );
        }

        if ($invoiceLines === [] && $usdLinesMissingRate > 0) {
            throw new \InvalidArgumentException(
                'بنود الدولار تحتاج سعر صرف قبل التوقيع الإلكتروني (مطلوب لحساب المقابل بالجنيه للمنظومة). حدّث سعر الصرف على النقل/الخدمات ثم أعد رفع الفاتورة.'
            );
        }

        $totalSales = $this->money(array_sum(array_map(
            static fn (array $line) => (float) $line['salesTotal'],
            $invoiceLines
        )));
        $totalVat = $this->money(array_sum(array_map(
            static fn (array $line) => (float) ($line['taxableItems'][0]['amount'] ?? 0),
            $invoiceLines
        )));
        $netAmount = $totalSales;
        $totalAmount = $this->money($netAmount + $totalVat);

        $invoiceData = [
            'issuer' => [
                'address' => [
                    'branchID' => '0',
                    'country' => 'EG',
                    'regionCity' => 'Cairo',
                    'postalCode' => '',
                    'buildingNumber' => '0',
                    'street' => '123rd Street',
                    'governate' => 'GOVERNATE',
                ],
                'type' => 'B',
                'id' => $company->issuer_id,
                'name' => $company->displayName(),
            ],
            'receiver' => [
                'address' => [
                    'country' => 'EG',
                    'regionCity' => 'CAIRO',
                    'postalCode' => '11435',
                    'buildingNumber' => '0',
                    'street' => 'Autostrad Road Abc',
                    'governate' => 'GOVERNATE',
                ],
                'type' => 'B',
                'id' => (string) ($book->company?->tax_no ?? ''),
                'name' => (string) ($book->company?->name ?? ''),
            ],
            'documentType' => 'I',
            'documentTypeVersion' => '1.0',
            'dateTimeIssued' => $formattedDateTime,
            'taxpayerActivityCode' => $company->taxpayerActivityCode,
            'internalID' => $invoice?->invoice_number ?? $book->booking_number,
            'purchaseOrderReference' => '',
            'salesOrderReference' => '',
            'payment' => [
                'bankName' => '',
                'bankAddress' => '',
                'bankAccountNo' => '',
                'bankAccountIBAN' => '',
                'swiftCode' => '',
                'terms' => '',
            ],
            'delivery' => [
                'approach' => '',
                'packaging' => '',
                'dateValidity' => '',
                'exportPort' => '',
                'countryOfOrigin' => 'EG',
                'grossWeight' => 0,
                'netWeight' => 0,
                'terms' => '',
            ],
            'invoiceLines' => $invoiceLines,
            'totalSalesAmount' => $totalSales,
            'totalDiscountAmount' => 0,
            'netAmount' => $netAmount,
            'taxTotals' => [
                [
                    'taxType' => 'T1',
                    'amount' => $totalVat,
                ],
            ],
            'extraDiscountAmount' => 0,
            'totalItemsDiscountAmount' => 0,
            'totalAmount' => $totalAmount,
        ];

        return [
            'invoiceData' => EtaMoney::normalizeDocument($invoiceData),
            'reference_id' => $book->id,
        ];
    }

    /**
     * Containers follow the selected invoice type.
     * Taxed service/expense lines use the local VAT code + 14%.
     * Untaxed service/expense lines use a non-VAT code (selected type, or export fallback).
     *
     * @return array{0:string,1:bool}
     */
    private function codeAndVatForLine(CompanyFatoorah $company, string $invoiceType, bool $taxed): array
    {
        if ($taxed) {
            return [
                $company->itemCodeForType(EtaInvoiceType::LOCAL_VAT),
                true,
            ];
        }

        $nonVatType = EtaInvoiceType::hasVat($invoiceType)
            ? EtaInvoiceType::EXPORT_NO_VAT
            : $invoiceType;

        return [
            $company->itemCodeForType($nonVatType),
            false,
        ];
    }

    private function isTaxedSection(?string $section, mixed $serviceStatus): bool
    {
        if ($section === InvoicePrintSectionMapper::TAX) {
            return true;
        }

        if ($section === InvoicePrintSectionMapper::RECEIPT
            || $section === InvoicePrintSectionMapper::ADDITIONAL
            || $section === InvoicePrintSectionMapper::HIDDEN
        ) {
            return false;
        }

        return (int) $serviceStatus === ServiceCategoryStatusMapper::TAXED;
    }

    private function containerDescription(Booking $book, $container): string
    {
        $factory = trim((string) (
            $container->branch?->factory?->name
            ?? $book->factory?->name
            ?? 'نقل'
        ));
        if ($factory === '') {
            $factory = 'نقل';
        }

        $certificate = trim((string) ($book->certificate_number ?? ''));
        $parts = [
            $certificate === ''
                ? $factory
                : $factory . ' - رقم الشهادة: ' . $certificate,
        ];

        // USD is the commercial baseline — always keep original $ + rate on the line text.
        $usdRef = $this->usdReferenceSuffix($container);
        if ($usdRef !== '') {
            $parts[] = $usdRef;
        }

        $trip = $this->reeferTripSuffix($container);
        if ($trip !== '') {
            $parts[] = $trip;
        }

        return implode(' // ', $parts);
    }

    private function withUsdReference(string $description, object $line): string
    {
        $ref = $this->usdReferenceSuffix($line);
        if ($ref === '') {
            return $description !== '' ? $description : 'بند';
        }

        $description = $description !== '' ? $description : 'بند';

        return $description . ' // ' . $ref;
    }

    /**
     * e.g. "$ 9,500.00 (مرجع × 54.5)" — commercial USD baseline on the e-invoice line text.
     */
    private function usdReferenceSuffix(object $line): string
    {
        if (! InvoiceCurrency::isUsd($line->currency ?? null)) {
            return '';
        }

        $usd = round((float) ($line->foreign_amount ?? 0), 2);
        if ($usd <= 0) {
            return '';
        }

        $text = '$ ' . number_format($usd, 2, '.', ',');
        $rate = $this->resolveUsdRate($line);
        if ($rate === null || $rate <= 0) {
            return $text . ' (مرجع)';
        }

        $rateText = rtrim(rtrim(number_format($rate, 6, '.', ''), '0'), '.');

        return $text . ' (مرجع × ' . $rateText . ')';
    }

    /**
     * Append driver/truck sheet fields to ETA line text (same info shown on desktop reefer_details).
     */
    private function reeferTripSuffix($container): string
    {
        $parts = [];

        $policy = null;
        if ($container->relationLoaded('delivery_policies') && $container->delivery_policies) {
            $policy = $container->delivery_policies->sortByDesc('id')->first();
        }

        $driverName = trim((string) ($policy?->driver?->name ?? ''));
        if ($driverName !== '') {
            $parts[] = 'سائق: ' . $driverName;
        }

        $carNumber = trim((string) ($policy?->car?->car_number ?? ''));
        if ($carNumber !== '') {
            $parts[] = 'سيارة: ' . $carNumber;
        }

        $detail = $container->relationLoaded('reeferDetail') ? $container->reeferDetail : null;

        $trailer = trim((string) ($detail?->trailer_number ?? ''));
        if ($trailer !== '') {
            $parts[] = 'مقطورة: ' . $trailer;
        }

        $foreignTrailer = trim((string) ($detail?->foreign_trailer ?? ''));
        if ($foreignTrailer !== '') {
            $parts[] = 'دبل أجنبي: ' . $foreignTrailer;
        }

        $loading = '';
        if ($container->relationLoaded('departure') && $container->departure) {
            $loading = trim((string) ($container->departure->title ?? $container->departure->name ?? ''));
        }
        if ($loading !== '') {
            $parts[] = 'تحميل: ' . $loading;
        }

        $destination = '';
        if ($container->relationLoaded('loading') && $container->loading) {
            $destination = trim((string) ($container->loading->title ?? $container->loading->name ?? ''));
        }
        if ($destination === '' && $detail) {
            $destination = trim((string) ($detail->destination_country ?? ''));
        }
        if ($destination !== '') {
            $parts[] = 'وجهة: ' . $destination;
        }

        return implode(' // ', $parts);
    }

    private function money(float|int|string|null $amount): int|float
    {
        return EtaMoney::round($amount);
    }

    /**
     * Print-override value when present (invoice currency), otherwise null.
     */
    private function overrideAmount(Invoice $invoice, string $kind, int $id): ?float
    {
        $override = $kind === 'expense'
            ? $this->overrides->expenseOverride($invoice, $id)
            : $this->overrides->serviceOverride($invoice, $id);

        if (! array_key_exists('value', $override) || $override['value'] === null || $override['value'] === '') {
            return null;
        }

        return round((float) $override['value'], 2);
    }

    /**
     * ETA line totals are always EGP. USD sources need exchange_rate (or stored price = foreign×rate).
     *
     * @return array{amountEGP: float, unitValue: array<string, mixed>}|null
     */
    private function etaUnitMoney(object $line, ?float $overrideInInvoiceCurrency = null): ?array
    {
        $isUsd = InvoiceCurrency::isUsd($line->currency ?? null);

        if ($overrideInInvoiceCurrency !== null) {
            if (! $isUsd) {
                if ($overrideInInvoiceCurrency <= 0) {
                    return null;
                }

                return $this->egpUnit($overrideInInvoiceCurrency);
            }

            $rate = $this->resolveUsdRate($line);
            if ($rate === null) {
                return null;
            }

            $amountSold = round($overrideInInvoiceCurrency, 2);
            $amountEGP = round($amountSold * $rate, 2);
            if ($amountEGP <= 0) {
                return null;
            }

            return $this->usdUnit($amountSold, $rate, $amountEGP);
        }

        if (! $isUsd) {
            $amountEGP = round((float) ($line->price ?? $line->value ?? 0), 2);

            return $amountEGP > 0 ? $this->egpUnit($amountEGP) : null;
        }

        $amountSold = round((float) ($line->foreign_amount ?? 0), 2);
        $bookEgp = round((float) ($line->price ?? $line->value ?? 0), 2);
        $rate = $this->resolveUsdRate($line);

        if ($amountSold <= 0 && $bookEgp <= 0) {
            return null;
        }

        if ($rate === null) {
            // USD AR without a rate cannot be expressed as ETA amountEGP.
            return null;
        }

        if ($amountSold <= 0) {
            return $this->egpUnit($bookEgp);
        }

        $amountEGP = $bookEgp > 0 ? $bookEgp : round($amountSold * $rate, 2);
        if ($amountEGP <= 0) {
            return null;
        }

        return $this->usdUnit($amountSold, $rate, $amountEGP);
    }

    private function resolveUsdRate(object $line): ?float
    {
        $rate = round((float) ($line->exchange_rate ?? 0), 6);
        if ($rate > 0) {
            return $rate;
        }

        $amountSold = round((float) ($line->foreign_amount ?? 0), 2);
        $bookEgp = round((float) ($line->price ?? $line->value ?? 0), 2);
        if ($amountSold > 0 && $bookEgp > 0) {
            return round($bookEgp / $amountSold, 6);
        }

        return null;
    }

    private function usdAmountWithoutRate(object $line, ?float $overrideInInvoiceCurrency = null): bool
    {
        if (! InvoiceCurrency::isUsd($line->currency ?? null)) {
            return false;
        }

        if ($this->resolveUsdRate($line) !== null) {
            return false;
        }

        $usd = $overrideInInvoiceCurrency !== null
            ? round($overrideInInvoiceCurrency, 2)
            : round((float) ($line->foreign_amount ?? 0), 2);

        return $usd > 0;
    }

    /**
     * @return array{amountEGP: float, unitValue: array<string, mixed>}
     */
    private function egpUnit(float $amountEGP): array
    {
        $amountEGP = round($amountEGP, 2);

        return [
            'amountEGP' => $amountEGP,
            'unitValue' => [
                'currencySold' => 'EGP',
                'amountEGP' => $this->money($amountEGP),
            ],
        ];
    }

    /**
     * @return array{amountEGP: float, unitValue: array<string, mixed>}
     */
    private function usdUnit(float $amountSold, float $rate, float $amountEGP): array
    {
        return [
            'amountEGP' => round($amountEGP, 2),
            'unitValue' => [
                'currencySold' => 'USD',
                'amountSold' => $this->money($amountSold),
                'currencyExchangeRate' => $this->money($rate),
                'amountEGP' => $this->money($amountEGP),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $unitValue
     * @return array<string, mixed>
     */
    private function line(
        string $description,
        string $itemCode,
        float $amount,
        bool $hasVat,
        string $internalCode,
        ?array $unitValue = null
    ): array {
        $amount = $this->money($amount);
        // Prefer amount * rate / 100 over * 0.14 to reduce float drift before EtaMoney round.
        $vatAmount = $hasVat
            ? $this->money(((float) $amount * EtaInvoiceType::VAT_RATE) / 100)
            : 0;
        $taxableItems = $hasVat
            ? [[
                'taxType' => 'T1',
                'amount' => $vatAmount,
                'subType' => 'V009',
                'rate' => 14,
            ]]
            : [[
                'taxType' => 'T4',
                'amount' => 0,
                'subType' => 'W014',
                'rate' => 0,
            ]];

        $unitValue ??= [
            'currencySold' => 'EGP',
            'amountEGP' => $amount,
        ];

        return [
            'description' => $description !== '' ? $description : 'بند',
            'itemType' => 'EGS',
            'itemCode' => $itemCode,
            'unitType' => 'KGM',
            'quantity' => 1,
            'internalCode' => $internalCode,
            'salesTotal' => $amount,
            'total' => $this->money($amount + $vatAmount),
            'valueDifference' => 0,
            'totalTaxableFees' => 0,
            'netTotal' => $amount,
            'itemsDiscount' => 0,
            'unitValue' => $unitValue,
            'discount' => [
                'rate' => 0,
                'amount' => 0,
            ],
            'taxableItems' => $taxableItems,
        ];
    }

    private function resolveServiceSection(BookingService $bookingService): string
    {
        $category = $bookingService->service?->serviceCategory;
        if ($category && filled($category->invoice_print_section)
            && in_array($category->invoice_print_section, InvoicePrintSectionMapper::getValidValues(), true)
        ) {
            return $category->invoice_print_section;
        }

        if ($category && $category->service_status !== null) {
            return InvoicePrintSectionMapper::fromServiceStatus($category->service_status);
        }

        return InvoicePrintSectionMapper::HIDDEN;
    }

    /**
     * Electronic invoice: tax block + clearance/other expenses (Valid ETA sample: مصاريف أخرى فرق عبارة).
     * Receipts (ايصال) stay off the payload.
     */
    private function shouldIncludeServiceOnEta(BookingService $bookingService, string $section): bool
    {
        if ($section === InvoicePrintSectionMapper::TAX) {
            return true;
        }

        if ($section === InvoicePrintSectionMapper::RECEIPT || $section === InvoicePrintSectionMapper::HIDDEN) {
            return false;
        }

        // ADDITIONAL (and unknown) only when the line is clearance / other expenses.
        return $this->looksLikeClearanceOrOtherExpense($this->serviceDescription($bookingService));
    }

    private function shouldIncludeExpenseOnEta(AgentExpense $expense, ?string $section): bool
    {
        if ($section === InvoicePrintSectionMapper::TAX) {
            return true;
        }

        if ($section === InvoicePrintSectionMapper::RECEIPT || $section === InvoicePrintSectionMapper::HIDDEN) {
            return false;
        }

        return $this->looksLikeClearanceOrOtherExpense($this->expenseDescription($expense));
    }

    /**
     * Matches Valid USD ETA lines like "مصاريف أخرى فرق عبارة" — not worker receipts.
     */
    private function looksLikeClearanceOrOtherExpense(string $name): bool
    {
        $normalized = mb_strtolower($name, 'UTF-8');

        return str_contains($normalized, 'تخليص')
            || str_contains($normalized, 'مصاريف أخرى')
            || str_contains($normalized, 'مصاريف اخري')
            || str_contains($normalized, 'مصروفات أخرى')
            || str_contains($normalized, 'مصروفات اخري')
            || str_contains($normalized, 'عبارة')
            || str_contains($normalized, 'عباره');
    }

    private function serviceDescription(BookingService $bookingService): string
    {
        try {
            $full = trim((string) ($bookingService->full_name ?? ''));
            if ($full !== '') {
                return $full;
            }
        } catch (\Throwable) {
            // fall through
        }

        $serviceName = (string) ($bookingService->service?->name ?? '');
        $categoryTitle = (string) ($bookingService->service?->serviceCategory?->title ?? '');

        return trim($serviceName . ' ' . $categoryTitle) ?: 'خدمة';
    }

    private function expenseDescription(AgentExpense $expense): string
    {
        $serviceName = (string) ($expense->service?->name ?? '');
        $categoryTitle = (string) ($expense->service?->serviceCategory?->title ?? '');
        $combined = trim($serviceName . ' ' . $categoryTitle);

        if ($combined !== '') {
            return $combined;
        }

        foreach (['notes', 'note', 'description', 'title'] as $field) {
            $value = trim((string) ($expense->{$field} ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return 'مصروف';
    }
}
