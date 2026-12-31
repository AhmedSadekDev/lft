<?php

namespace App\Services;

use App\Mappers\InvoicePrintSectionMapper;
use App\Models\AgentExpense;
use App\Models\BookingService;
use App\Models\Invoice;
use App\Support\InvoiceCurrency;
use Illuminate\Support\Collection;

class InvoicePrintBuilder
{
    /** @var array<int, array> request-scoped cache — avoid rebuilding the same invoice repeatedly */
    private static array $buildCache = [];

    public function __construct(
        private ?InvoicePrintOverrideService $overrides = null
    ) {
        $this->overrides ??= app(InvoicePrintOverrideService::class);
    }

    /**
     * Build printable invoice groups for a booking invoice.
     *
     * @return array{
     *   invoice_number: string,
     *   tax: array,
     *   receipt: array,
     *   additional: array,
     *   combined_items: Collection,
     *   combined_total: float,
     *   commercial_discount: float
     * }
     */
    public function build(Invoice $invoice): array
    {
        $cacheId = (int) ($invoice->id ?? 0);
        if ($cacheId > 0 && isset(self::$buildCache[$cacheId])) {
            return self::$buildCache[$cacheId];
        }

        $booking = $invoice->booking;
        $booking->loadMissing([
            'bookingContainers.container',
            'bookingContainers.branch.factory',
            'bookingContainers.delivery_policies.money_transfer',
            'bookingServices.service.serviceCategory',
            'bookingServices.agent',
            'bookingServices.creator',
            'bookingServices.images',
            'expenses.service.serviceCategory',
            'expenses.images',
        ]);

        $baseNumber = (string) ($invoice->invoice_number ?? '');
        $invoiceCurrency = InvoiceCurrency::normalize($invoice->currency ?? InvoiceCurrency::EGP);

        $taxItems = collect($booking->bookingContainers ?? []);
        $receiptItems = collect();
        $additionalItems = collect();

        foreach ($booking->bookingServices as $bookingService) {
            if ($this->overrides->isServiceHidden($invoice, (int) $bookingService->id)) {
                continue;
            }

            $section = $this->resolveServiceSection($bookingService);
            if ($section === InvoicePrintSectionMapper::HIDDEN) {
                continue;
            }

            $bookingService->setAttribute(
                '_invoice_print_amount',
                $this->overrides->effectiveServiceAmount($invoice, $bookingService)
            );

            match ($section) {
                InvoicePrintSectionMapper::TAX => $taxItems->push($bookingService),
                InvoicePrintSectionMapper::RECEIPT => $receiptItems->push($bookingService),
                default => $additionalItems->push($bookingService),
            };
        }

        $taxItems = $this->sortPrintServices($taxItems);
        $receiptItems = $this->sortPrintServices($receiptItems);
        $additionalItems = $this->sortPrintServices($additionalItems);

        $agentExpenseRows = AgentExpense::forBooking($booking->id)
            ->standaloneFromBookingService()
            ->with(['service.serviceCategory', 'agent', 'bookingService.agent', 'bookingService.creator', 'images'])
            ->whereHas('service.serviceCategory', function ($q) {
                $q->whereIn('invoice_print_section', [
                    InvoicePrintSectionMapper::ADDITIONAL,
                    InvoicePrintSectionMapper::RECEIPT,
                ]);
            })
            ->orderBy('id')
            ->get()
            ->reject(fn ($expense) => $this->overrides->isExpenseHidden($invoice, (int) $expense->id))
            ->map(function ($expense) use ($invoice, $invoiceCurrency) {
                $amount = $this->overrides->effectiveExpenseAmount($invoice, $expense);
                $proxy = clone $expense;
                $proxy->setAttribute('value', $amount);
                $proxy->setAttribute('price', $amount);

                return (object) [
                    'type' => 'agent_expense_attachment',
                    'expense' => $proxy,
                    'price' => InvoiceCurrency::invoiceLineAmount($proxy, $invoiceCurrency),
                    'currency' => $expense->currency ?? InvoiceCurrency::EGP,
                    'foreign_amount' => $expense->foreign_amount ?? null,
                    'exchange_rate' => $expense->exchange_rate ?? null,
                ];
            });

        [$receiptAgentExpenses, $additionalAgentExpenses] = $agentExpenseRows
            ->partition(function ($row) {
                $expense = $row->expense;
                $section = $expense->service?->serviceCategory?->invoice_print_section;

                if ($section === InvoicePrintSectionMapper::RECEIPT) {
                    return true;
                }

                return $this->looksLikeReceipt($this->expenseDisplayName($expense));
            });

        $receiptItems = $receiptItems->concat($receiptAgentExpenses->values());
        $additionalItems = $additionalItems->concat($additionalAgentExpenses->values());

        $receiptItems = $this->groupReceiptServices($receiptItems, $invoiceCurrency);

        $usdInvoiceItems = collect();
        if ($invoiceCurrency === InvoiceCurrency::EGP) {
            [$taxItems, $taxUsdItems] = $this->splitUsdPrintItems($taxItems);
            [$receiptItems, $receiptUsdItems] = $this->splitUsdPrintItems($receiptItems);
            [$additionalItems, $additionalUsdItems] = $this->splitUsdPrintItems($additionalItems);
            $usdInvoiceItems = $taxUsdItems
                ->concat($receiptUsdItems)
                ->concat($additionalUsdItems)
                ->values();
        }

        $taxSubtotal = $this->sumItems($taxItems, $invoiceCurrency);
        $taxUsdSubtotal = $this->sumUsdItems($taxItems);
        $vat = (float) ($invoice->value_added_tax_amount ?? 0);
        // Commercial discount must NOT reduce the tax paper
        $taxTotal = round($taxSubtotal + $vat, 2);

        $receiptSubtotal = $this->sumItems($receiptItems, $invoiceCurrency);
        $receiptUsdSubtotal = $this->sumUsdItems($receiptItems);
        $additionalSubtotal = $this->sumItems($additionalItems, $invoiceCurrency);
        $additionalUsdSubtotal = $this->sumUsdItems($additionalItems);

        // Absolute amount; type decides sign. Not attached to any of the three groups.
        $adjustmentAmount = $invoice->commercialAdjustmentAmount();
        $isAddition = $invoice->isAdditionAdjustment();
        $commercialDiscount = $isAddition ? 0.0 : $adjustmentAmount;
        $commercialAddition = $isAddition ? $adjustmentAmount : 0.0;
        $signedAdjustment = $invoice->commercialAdjustmentSigned();

        $taxGroup = $this->makeGroup(
            InvoicePrintSectionMapper::TAX,
            $baseNumber,
            $taxItems,
            $taxSubtotal,
            $vat,
            0,
            $taxTotal,
            $taxUsdSubtotal
        );

        $receiptGroup = $this->makeGroup(
            InvoicePrintSectionMapper::RECEIPT,
            $baseNumber,
            $receiptItems,
            $receiptSubtotal,
            0,
            0,
            null,
            $receiptUsdSubtotal
        );

        $additionalGroup = $this->makeGroup(
            InvoicePrintSectionMapper::ADDITIONAL,
            $baseNumber,
            $additionalItems,
            $additionalSubtotal,
            0,
            0,
            $additionalSubtotal,
            $additionalUsdSubtotal
        );

        $combinedItems = $taxItems
            ->concat($receiptItems)
            ->concat($additionalItems)
            ->concat($usdInvoiceItems)
            ->values();

        $usdInvoiceTotal = $this->sumUsdItems($usdInvoiceItems);
        $usdCombined = $usdInvoiceTotal > 0
            ? $usdInvoiceTotal
            : round($taxUsdSubtotal + $receiptUsdSubtotal + $additionalUsdSubtotal, 2);
        $combinedTotal = max(0, round($taxTotal + $receiptSubtotal + $additionalSubtotal + $signedAdjustment, 2));

        $result = [
            'invoice_number' => $baseNumber,
            'currency' => $invoiceCurrency,
            'currency_symbol' => InvoiceCurrency::symbol($invoiceCurrency),
            'usd_total' => $invoiceCurrency === InvoiceCurrency::EGP
                ? round((float) ($invoice->resolveUsdReceivableAmount() ?: $usdCombined), 2)
                : 0.0,
            'tax' => $taxGroup,
            'receipt' => $receiptGroup,
            'additional' => $additionalGroup,
            'usd_invoice' => [
                'number' => $baseNumber !== '' ? $baseNumber . '-USD' : 'USD',
                'items' => $usdInvoiceItems,
                'total' => $usdInvoiceTotal,
            ],
            'combined_items' => $combinedItems,
            'combined_total' => $combinedTotal,
            'commercial_discount' => $commercialDiscount,
            'commercial_addition' => $commercialAddition,
            'adjustment_type' => $isAddition ? 'addition' : 'discount',
            'adjustment_reason' => $invoice->adjustment_reason,
        ];

        if ($cacheId > 0) {
            self::$buildCache[$cacheId] = $result;
        }

        return $result;
    }

    /**
     * @return array{tax: float, receipt: float, additional: float, usd: float, commercial_discount: float, commercial_addition: float}
     */
    public function getInvoiceSectionTotals(Invoice $invoice): array
    {
        $print = $this->build($invoice);
        $tax = round((float) ($print['tax']['total'] ?? 0), 2);
        $receipt = round((float) ($print['receipt']['total'] ?? 0), 2);
        $additional = round((float) ($print['additional']['total'] ?? 0), 2);
        $discount = round((float) ($print['commercial_discount'] ?? 0), 2);
        $addition = round((float) ($print['commercial_addition'] ?? 0), 2);

        $usd = 0.0;
        if (! InvoiceCurrency::isUsd($invoice->currency ?? null)) {
            $usd = round((float) ($invoice->resolveUsdReceivableAmount() ?: ($print['usd_total'] ?? 0)), 2);
        }

        return [
            'tax' => $tax,
            'receipt' => $receipt,
            'additional' => $additional,
            'usd' => $usd,
            'commercial_discount' => $discount,
            'commercial_addition' => $addition,
        ];
    }

    public function resolveServiceSection(BookingService $bookingService): string
    {
        $category = $bookingService->service?->serviceCategory;
        if ($category && filled($category->invoice_print_section)
            && in_array($category->invoice_print_section, InvoicePrintSectionMapper::getValidValues(), true)
        ) {
            return $category->invoice_print_section;
        }

        return InvoicePrintSectionMapper::HIDDEN;
    }

    private function looksLikeReceipt(string $fullName): bool
    {
        $normalized = $this->normalizeArabic($fullName);

        return str_contains($normalized, 'ايصالات')
            || str_contains($normalized, 'ايصال')
            || str_contains($normalized, 'receipt');
    }

    private function expenseDisplayName($expense): string
    {
        $fullName = trim(($expense->service->name ?? '') . ' ' . ($expense->service->serviceCategory?->title ?? ''));
        if ($fullName === '') {
            $fullName = (string) ($expense->title ?? '');
        }

        return $fullName;
    }

    private function normalizeArabic(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $text);
        $text = str_replace(['ى', 'ی', 'ي'], 'ي', $text);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        return $text;
    }

    private function sortPrintServices(Collection $items): Collection
    {
        $containers = $items->filter(fn ($item) => $item instanceof \App\Models\BookingContainer)->values();
        $rest = $items->reject(fn ($item) => $item instanceof \App\Models\BookingContainer)->values();

        $rest = $rest->sortBy(function ($item) {
            if (! ($item instanceof BookingService)) {
                return 9;
            }
            $fullName = (string) ($item->full_name ?? '');
            if (stripos($fullName, 'مصاريف أخرى') !== false || stripos($fullName, 'مصاريف اخري') !== false) {
                return 1;
            }
            if (stripos($fullName, 'بيانه') !== false || stripos($fullName, 'بيان') !== false) {
                return 2;
            }

            return 3;
        })->values();

        return $containers->concat($rest)->values();
    }

    private function groupReceiptServices(Collection $receiptServices, string $invoiceCurrency = InvoiceCurrency::EGP): Collection
    {
        $groups = [];

        foreach ($receiptServices as $item) {
            if ($item instanceof BookingService) {
                $key = $this->receiptGroupKeyFromName((string) ($item->full_name ?? ''));
                $this->initReceiptGroupBucket($groups, $key);
                $groups[$key]['services']->push($item);
                $groups[$key]['total'] += $this->lineAmount($item, $invoiceCurrency);
                $groups[$key]['usd_total'] += InvoiceCurrency::foreignUsdAmount($item);
                if (filled($item->note)) {
                    $groups[$key]['notes']->push(trim((string) $item->note));
                }

                continue;
            }

            if (is_object($item) && ($item->type ?? null) === 'agent_expense_attachment' && isset($item->expense)) {
                $expense = $item->expense;
                $key = $this->receiptGroupKeyFromName($this->expenseDisplayName($expense));
                $this->initReceiptGroupBucket($groups, $key);
                $groups[$key]['expenses']->push($expense);
                $groups[$key]['total'] += $this->lineAmount($expense, $invoiceCurrency);
                $groups[$key]['usd_total'] += InvoiceCurrency::foreignUsdAmount($expense);
                if (filled($expense->notes)) {
                    $groups[$key]['notes']->push(trim((string) $expense->notes));
                }

                continue;
            }

            if (! isset($groups['__ungrouped__'])) {
                $groups['__ungrouped__'] = ['others' => collect()];
            }
            $groups['__ungrouped__']['others']->push($item);
        }

        $grouped = collect();
        foreach ($groups as $groupKey => $bucket) {
            if ($groupKey === '__ungrouped__') {
                continue;
            }

            $egpTotal = round((float) $bucket['total'], 2);
            $usdTotal = round((float) $bucket['usd_total'], 2);

            $grouped->push((object) [
                'type' => 'grouped_receipt',
                'group_key' => $groupKey,
                'services' => $bucket['services'],
                'expenses' => $bucket['expenses'],
                'total_price' => $egpTotal,
                'price' => $egpTotal,
                'usd_total' => $usdTotal,
                'notes' => $bucket['notes']->filter()->unique()->values()->all(),
                'count' => $bucket['services']->count() + $bucket['expenses']->count(),
            ]);
        }

        $ungrouped = $groups['__ungrouped__']['others'] ?? collect();

        return $grouped->concat($ungrouped)->values();
    }

    private function initReceiptGroupBucket(array &$groups, string $key): void
    {
        if (! isset($groups[$key])) {
            $groups[$key] = [
                'services' => collect(),
                'expenses' => collect(),
                'notes' => collect(),
                'total' => 0.0,
                'usd_total' => 0.0,
            ];
        }
    }

    private function receiptGroupKeyFromName(string $fullName): string
    {
        $fullName = trim(preg_replace('/\bوكيل\b/u', '', $fullName));
        $parts = preg_split('/(ايصالات|إيصالات)/iu', $fullName, 2, PREG_SPLIT_DELIM_CAPTURE);

        if (is_array($parts) && count($parts) >= 2) {
            $before = trim($parts[0] ?? '');
            $after = trim($parts[2] ?? '');
            $key = $before !== '' ? $before : ($after !== '' ? $after : 'عام');

            return trim($key) !== '' ? trim($key) : 'عام';
        }

        return $fullName !== '' ? $fullName : 'عام';
    }

    /**
     * EGP invoices keep dollar lines on their own USD paper.
     * Mixed receipt groups stay on the EGP paper for the pound part only.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function splitUsdPrintItems(Collection $items): array
    {
        $local = collect();
        $usd = collect();

        foreach ($items as $item) {
            if ($item instanceof BookingService || $item instanceof \App\Models\BookingContainer) {
                if ($this->isUsdPrintLine($item)) {
                    $usd->push($item);
                    continue;
                }
                $local->push($item);
                continue;
            }

            if (is_object($item) && ($item->type ?? null) === 'agent_expense_attachment' && isset($item->expense)) {
                if ($this->isUsdPrintLine($item->expense)) {
                    $usd->push($item);
                    continue;
                }
                $local->push($item);
                continue;
            }

            if (is_object($item) && ($item->type ?? null) === 'grouped_receipt') {
                $usdTotal = round((float) ($item->usd_total ?? 0), 2);
                $egpTotal = round((float) ($item->total_price ?? 0), 2);
                if ($usdTotal <= 0) {
                    $local->push($item);
                    continue;
                }

                $usdGroup = clone $item;
                $usdGroup->services = collect($item->services ?? [])
                    ->filter(fn ($service) => $this->isUsdPrintLine($service))
                    ->values();
                $usdGroup->expenses = collect($item->expenses ?? [])
                    ->filter(fn ($expense) => $this->isUsdPrintLine($expense))
                    ->values();
                $usdGroup->total_price = 0.0;
                $usdGroup->price = 0.0;
                $usdGroup->usd_total = $usdTotal;
                $usdGroup->notes = $this->receiptGroupNotes($usdGroup->services, $usdGroup->expenses);
                $usdGroup->count = $usdGroup->services->count() + $usdGroup->expenses->count();
                $usd->push($usdGroup);

                if ($egpTotal > 0) {
                    $egpGroup = clone $item;
                    $egpGroup->services = collect($item->services ?? [])
                        ->reject(fn ($service) => $this->isUsdPrintLine($service))
                        ->values();
                    $egpGroup->expenses = collect($item->expenses ?? [])
                        ->reject(fn ($expense) => $this->isUsdPrintLine($expense))
                        ->values();
                    $egpGroup->usd_total = 0.0;
                    $egpGroup->notes = $this->receiptGroupNotes($egpGroup->services, $egpGroup->expenses);
                    $egpGroup->count = $egpGroup->services->count() + $egpGroup->expenses->count();
                    $local->push($egpGroup);
                }

                continue;
            }

            $local->push($item);
        }

        return [$local->values(), $usd->values()];
    }

    private function isUsdPrintLine(object $line): bool
    {
        return InvoiceCurrency::isUsd($line->currency ?? null)
            && InvoiceCurrency::foreignUsdAmount($line) > 0;
    }

    /**
     * @param  Collection<int, mixed>  $services
     * @param  Collection<int, mixed>  $expenses
     * @return list<string>
     */
    private function receiptGroupNotes(Collection $services, Collection $expenses): array
    {
        return $services
            ->map(fn ($service) => trim((string) ($service->note ?? '')))
            ->concat($expenses->map(fn ($expense) => trim((string) ($expense->notes ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function lineAmount(object $item, string $invoiceCurrency): float
    {
        if ($item instanceof BookingService && $item->getAttribute('_invoice_print_amount') !== null) {
            $amount = (float) $item->getAttribute('_invoice_print_amount');
            $proxy = clone $item;
            $proxy->price = $amount;

            return InvoiceCurrency::invoiceLineAmount($proxy, $invoiceCurrency);
        }

        return InvoiceCurrency::invoiceLineAmount($item, $invoiceCurrency);
    }

    private function sumItems(Collection $items, string $invoiceCurrency = InvoiceCurrency::EGP): float
    {
        return (float) $items->sum(function ($item) use ($invoiceCurrency) {
            if ($item instanceof BookingService) {
                return $this->lineAmount($item, $invoiceCurrency);
            }
            if ($item instanceof \App\Models\BookingContainer) {
                return InvoiceCurrency::invoiceLineAmount($item, $invoiceCurrency);
            }
            if (is_object($item) && isset($item->type) && $item->type === 'grouped_receipt') {
                return (float) ($item->total_price ?? 0);
            }
            if (is_object($item) && isset($item->type) && $item->type === 'agent_expense_attachment') {
                return InvoiceCurrency::invoiceLineAmount($item->expense ?? $item, $invoiceCurrency);
            }
            if (is_object($item) && isset($item->price)) {
                return (float) $item->price;
            }

            return (float) ($item->price ?? 0);
        });
    }

    private function sumUsdItems(Collection $items): float
    {
        return round((float) $items->sum(function ($item) {
            if ($item instanceof BookingService) {
                return InvoiceCurrency::foreignUsdAmount($item);
            }
            if ($item instanceof \App\Models\BookingContainer) {
                return InvoiceCurrency::foreignUsdAmount($item);
            }
            if (is_object($item) && ($item->type ?? null) === 'grouped_receipt') {
                return (float) ($item->usd_total ?? 0);
            }
            if (is_object($item) && ($item->type ?? null) === 'agent_expense_attachment') {
                return InvoiceCurrency::foreignUsdAmount($item->expense ?? $item);
            }

            return 0.0;
        }), 2);
    }

    private function makeGroup(
        string $section,
        string $baseNumber,
        Collection $items,
        float $subtotal,
        float $vat = 0,
        float $discount = 0,
        ?float $total = null,
        float $usdSubtotal = 0
    ): array {
        $suffix = InvoicePrintSectionMapper::suffix($section);

        return [
            'section' => $section,
            'suffix' => $suffix,
            'label' => InvoicePrintSectionMapper::label($section, 'ar'),
            'number' => $baseNumber !== '' ? $baseNumber . '-' . $suffix : $suffix,
            'items' => $items->values(),
            'subtotal' => $subtotal,
            'usd_subtotal' => $usdSubtotal,
            'vat' => $vat,
            'discount' => $discount,
            'total' => $total ?? $subtotal,
        ];
    }
}
