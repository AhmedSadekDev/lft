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
        $book->loadMissing([
            'company',
            'factory',
            'bookingContainers.branch.factory',
            'bookingServices.service.serviceCategory',
            'invoice',
        ]);

        $invoice = $book->relationLoaded('invoice')
            ? $book->invoice
            : Invoice::where('booking_id', $book->id)->first();

        $invoiceCurrency = InvoiceCurrency::normalize($invoice?->currency ?? InvoiceCurrency::EGP);
        $invoiceLines = [];

        foreach ($book->bookingContainers as $container) {
            $amount = $this->money($container->price ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $invoiceLines[] = $this->line(
                description: $this->containerDescription($book, $container),
                itemCode: $company->itemCodeForType($invoiceType),
                amount: $amount,
                hasVat: EtaInvoiceType::hasVat($invoiceType),
                internalCode: 'C' . $container->id
            );
        }

        foreach ($book->bookingServices as $bookingService) {
            if ($invoice && $this->overrides->isServiceHidden($invoice, (int) $bookingService->id)) {
                continue;
            }

            $section = $this->resolveServiceSection($bookingService);
            $forceInclude = $this->looksLikeClearanceOrOtherExpense($this->serviceDescription($bookingService));
            if ($section === InvoicePrintSectionMapper::HIDDEN && ! $forceInclude) {
                continue;
            }

            if (! $forceInclude && ! $this->shouldIncludeServiceOnEta($bookingService, $section)) {
                continue;
            }

            $amount = $invoice
                ? $this->money($this->overrides->effectiveServiceAmount($invoice, $bookingService))
                : $this->money($bookingService->invoiceAmount($invoiceCurrency));
            if ($amount <= 0) {
                continue;
            }

            $taxed = $this->isTaxedSection($section, $bookingService->service?->serviceCategory?->service_status);
            [$itemCode, $hasVat] = $this->codeAndVatForLine($company, $invoiceType, $taxed);

            $invoiceLines[] = $this->line(
                description: $this->serviceDescription($bookingService),
                itemCode: $itemCode,
                amount: $amount,
                hasVat: $hasVat,
                internalCode: 'S' . $bookingService->id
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
            if ($section === InvoicePrintSectionMapper::HIDDEN || $section === null || $section === '') {
                if (! $this->looksLikeClearanceOrOtherExpense($this->expenseDescription($expense))) {
                    continue;
                }
            }

            if (! $this->shouldIncludeExpenseOnEta($expense, $section)) {
                continue;
            }

            $amount = $invoice
                ? $this->money($this->overrides->effectiveExpenseAmount($invoice, $expense))
                : $this->money(InvoiceCurrency::invoiceLineAmount($expense, $invoiceCurrency));
            if ($amount <= 0) {
                continue;
            }

            $taxed = $this->isTaxedSection($section, $expense->service?->serviceCategory?->service_status);
            [$itemCode, $hasVat] = $this->codeAndVatForLine($company, $invoiceType, $taxed);

            $invoiceLines[] = $this->line(
                description: $this->expenseDescription($expense),
                itemCode: $itemCode,
                amount: $amount,
                hasVat: $hasVat,
                internalCode: 'E' . $expense->id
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
        if ($certificate === '') {
            return $factory;
        }

        // Keep factory name first, then an explicit certificate label (clear in RTL/LTR).
        return $factory . ' - رقم الشهادة: ' . $certificate;
    }

    private function money(float|int|string|null $amount): int|float
    {
        return EtaMoney::round($amount);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $description, string $itemCode, float $amount, bool $hasVat, string $internalCode): array
    {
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
            'unitValue' => [
                'currencySold' => 'EGP',
                'amountEGP' => $amount,
            ],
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

    private function shouldIncludeServiceOnEta(BookingService $bookingService, string $section): bool
    {
        if (in_array($section, [
            InvoicePrintSectionMapper::TAX,
            InvoicePrintSectionMapper::RECEIPT,
            InvoicePrintSectionMapper::ADDITIONAL,
        ], true)) {
            return true;
        }

        return $this->looksLikeClearanceOrOtherExpense($this->serviceDescription($bookingService));
    }

    private function shouldIncludeExpenseOnEta(AgentExpense $expense, ?string $section): bool
    {
        if (in_array($section, [
            InvoicePrintSectionMapper::TAX,
            InvoicePrintSectionMapper::RECEIPT,
            InvoicePrintSectionMapper::ADDITIONAL,
        ], true)) {
            return true;
        }

        return $this->looksLikeClearanceOrOtherExpense($this->expenseDescription($expense));
    }

    private function looksLikeClearanceOrOtherExpense(string $name): bool
    {
        $normalized = mb_strtolower($name, 'UTF-8');

        return str_contains($normalized, 'تخليص')
            || str_contains($normalized, 'مصاريف أخرى')
            || str_contains($normalized, 'مصاريف اخري')
            || str_contains($normalized, 'مصروفات أخرى')
            || str_contains($normalized, 'مصروفات اخري');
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
