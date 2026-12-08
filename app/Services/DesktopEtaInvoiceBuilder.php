<?php

namespace App\Services;

use App\Mappers\InvoicePrintSectionMapper;
use App\Models\AgentExpense;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\CompanyFatoorah;
use App\Models\Invoice;
use App\Support\EtaInvoiceType;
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
            'bookingContainers.branch.factory',
            'bookingServices.service.serviceCategory',
            'invoice',
        ]);

        $invoice = $book->relationLoaded('invoice')
            ? $book->invoice
            : Invoice::where('booking_id', $book->id)->first();

        $itemCode = $company->itemCodeForType($invoiceType);
        $hasVat = EtaInvoiceType::hasVat($invoiceType);
        $invoiceCurrency = InvoiceCurrency::normalize($invoice?->currency ?? InvoiceCurrency::EGP);

        $invoiceLines = [];

        foreach ($book->bookingContainers as $container) {
            $amount = round((float) ($container->price ?? 0), 5);
            if ($amount <= 0) {
                continue;
            }

            $invoiceLines[] = $this->line(
                description: (string) ($container->branch?->factory?->name ?? $book->factory?->name ?? 'نقل'),
                itemCode: $itemCode,
                amount: $amount,
                hasVat: $hasVat,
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
                ? round((float) $this->overrides->effectiveServiceAmount($invoice, $bookingService), 5)
                : round((float) $bookingService->invoiceAmount($invoiceCurrency), 5);
            if ($amount <= 0) {
                continue;
            }

            $invoiceLines[] = $this->line(
                description: $this->serviceDescription($bookingService),
                itemCode: $itemCode,
                amount: $amount,
                hasVat: $hasVat && $section === InvoicePrintSectionMapper::TAX,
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
                // Still include clearance / other-expense named lines even if section empty.
                if (! $this->looksLikeClearanceOrOtherExpense($this->expenseDescription($expense))) {
                    continue;
                }
            }

            if (! $this->shouldIncludeExpenseOnEta($expense, $section)) {
                continue;
            }

            if ($invoice) {
                $amount = round((float) $this->overrides->effectiveExpenseAmount($invoice, $expense), 5);
            } else {
                $amount = round((float) InvoiceCurrency::invoiceLineAmount($expense, $invoiceCurrency), 5);
            }
            if ($amount <= 0) {
                continue;
            }

            $invoiceLines[] = $this->line(
                description: $this->expenseDescription($expense),
                itemCode: $itemCode,
                amount: $amount,
                hasVat: $hasVat && $section === InvoicePrintSectionMapper::TAX,
                internalCode: 'E' . $expense->id
            );
        }

        $totalSales = round(array_sum(array_column($invoiceLines, 'salesTotal')), 5);
        $totalVat = round(array_sum(array_map(
            static fn (array $line) => (float) ($line['taxableItems'][0]['amount'] ?? 0),
            $invoiceLines
        )), 5);
        $netAmount = $totalSales;
        $totalAmount = round($netAmount + $totalVat, 5);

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
                    'amount' => $hasVat ? $totalVat : 0,
                ],
            ],
            'extraDiscountAmount' => 0,
            'totalItemsDiscountAmount' => 0,
            'totalAmount' => $totalAmount,
        ];

        return [
            'invoiceData' => $invoiceData,
            'reference_id' => $book->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $description, string $itemCode, float $amount, bool $hasVat, string $internalCode): array
    {
        $amount = round($amount, 5);
        $vatAmount = $hasVat ? round($amount * (EtaInvoiceType::VAT_RATE / 100), 5) : 0.0;
        $taxableItems = $hasVat
            ? [[
                'taxType' => 'T1',
                'amount' => $vatAmount,
                'subType' => 'V009',
                'rate' => EtaInvoiceType::VAT_RATE,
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
            'total' => round($amount + $vatAmount, 5),
            'valueDifference' => 0.0,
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
