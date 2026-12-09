<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\InvoicePrintBuilder;
use Illuminate\Console\Command;

/**
 * Read-only: compare old detailed-statement -I amount (pre-fix) vs printed / new amount.
 *
 * Examples:
 *   php artisan accounts:compare-statement-print --invoice=2026-63997-478
 *   php artisan accounts:compare-statement-print --invoice=63997 --invoice=83271 --mismatches
 *   php artisan accounts:compare-statement-print --company=12 --from=2026-01-01 --to=2026-12-31 --mismatches
 *   php artisan accounts:compare-statement-print --invoice=63997 --csv=storage/app/statement-print-diff.csv
 */
class CompareStatementPrintTotalsCommand extends Command
{
    protected $signature = 'accounts:compare-statement-print
        {--invoice=* : Invoice number or fragment (repeatable)}
        {--company= : Company id}
        {--from= : Invoice created_at from (Y-m-d)}
        {--to= : Invoice created_at to (Y-m-d)}
        {--mismatches : Only rows where old -I differs from print -I}
        {--min-diff=0.01 : Absolute I/total diff threshold (use 1 to hide ceil noise)}
        {--limit=200 : Max invoices}
        {--csv= : Optional CSV output path}';

    protected $description = 'Read-only compare: old statement -I vs printed -I (and grand totals)';

    public function handle(InvoicePrintBuilder $printBuilder): int
    {
        $query = Invoice::query()
            ->with([
                'booking.bookingContainers',
                'booking.bookingServices.service.serviceCategory',
                'booking.expenses.service.serviceCategory',
                'booking.company:id,name',
            ])
            ->whereHas('booking')
            ->orderByDesc('id');

        $needles = array_values(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            (array) $this->option('invoice')
        )));
        if ($needles !== []) {
            $query->where(function ($outer) use ($needles) {
                foreach ($needles as $needle) {
                    $outer->orWhere(function ($q) use ($needle) {
                        $q->where('invoice_number', $needle)
                            ->orWhere('invoice_number', 'like', '%'.$needle.'%');
                    });
                }
            });
        }

        if ($this->option('company')) {
            $companyId = (int) $this->option('company');
            $query->whereHas('booking', fn ($q) => $q->where('company_id', $companyId));
        }

        if ($this->option('from')) {
            $query->whereDate('created_at', '>=', $this->option('from'));
        }
        if ($this->option('to')) {
            $query->whereDate('created_at', '<=', $this->option('to'));
        }

        $limit = max(1, (int) $this->option('limit'));
        $rows = [];

        foreach ($query->limit($limit)->get() as $invoice) {
            $print = $printBuilder->build($invoice);
            $printI = round((float) ($print['tax']['total'] ?? 0), 2);
            $printR = round((float) ($print['receipt']['total'] ?? 0), 2);
            $printS = round((float) ($print['additional']['total'] ?? 0), 2);
            $sectionSum = round($printI + $printR + $printS, 2);
            $printCombined = round((float) ($print['combined_total'] ?? 0), 2);
            $discount = round((float) ($print['commercial_discount'] ?? 0), 2);
            $addition = round((float) ($print['commercial_addition'] ?? 0), 2);

            $legacyTotal = $this->oldCeilLedgerTotal($invoice);
            $diffPatchedOntoI = round($legacyTotal - $sectionSum, 2);
            $oldStatementI = abs($diffPatchedOntoI) > 0.009
                ? round($printI + $diffPatchedOntoI, 2)
                : $printI;
            $newStatementI = $printI;
            $iDelta = round($newStatementI - $oldStatementI, 2);

            $row = [
                'invoice' => (string) $invoice->invoice_number,
                'company' => $invoice->booking?->company?->name ?? '',
                'print_I' => $printI,
                'old_statement_I' => $oldStatementI,
                'new_statement_I' => $newStatementI,
                'I_diff_new_minus_old' => $iDelta,
                'print_R' => $printR,
                'print_S' => $printS,
                'discount' => $discount,
                'addition' => $addition,
                'old_ledger_total_ceil' => $legacyTotal,
                'new_combined_total' => $printCombined,
                'total_diff_new_minus_old' => round($printCombined - $legacyTotal, 2),
            ];

            $minDiff = abs((float) $this->option('min-diff'));
            if ($this->option('mismatches')
                && abs($iDelta) < $minDiff
                && abs($row['total_diff_new_minus_old']) < $minDiff
            ) {
                continue;
            }

            $rows[] = $row;
        }

        if ($rows === []) {
            $this->warn('No invoices matched (or no mismatches with --mismatches).');

            return self::SUCCESS;
        }

        $this->table(array_keys($rows[0]), array_map('array_values', $rows));
        $this->info('Rows: '.count($rows));
        $this->line('old_statement_I = ما كان يظهر على كشف الحساب التفصيلي لسطر -I قبل التصليح');
        $this->line('new_statement_I / print_I = قيمة ورقة الضريبة المطبوعة (وبعد التصليح)');

        if ($csv = $this->option('csv')) {
            $path = base_path($csv);
            if (! str_contains($csv, DIRECTORY_SEPARATOR) && ! str_contains($csv, '/')) {
                $path = storage_path('app/'.$csv);
            } elseif (! str_starts_with($csv, DIRECTORY_SEPARATOR) && ! preg_match('#^[A-Za-z]:#', $csv)) {
                $path = base_path($csv);
            } else {
                $path = $csv;
            }

            $dir = dirname($path);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }

            $fh = fopen($path, 'w');
            fputcsv($fh, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($fh, $row);
            }
            fclose($fh);
            $this->info('CSV: '.$path);
        }

        return self::SUCCESS;
    }

    /** Pre-fix statement ledger total (ceil of stored components). */
    private function oldCeilLedgerTotal(Invoice $invoice): float
    {
        $signedAdjustment = $invoice->commercialAdjustmentSigned();

        return (float) ceil(
            (float) ($invoice->invoice_total_before_tax ?? 0)
            + (float) ($invoice->taxed_services_total_before_vat ?? 0)
            + (float) ($invoice->untaxed_services_total_before_vat ?? 0)
            + (float) ($invoice->value_added_tax_amount ?? 0)
            - (float) ($invoice->sales_tax_amount ?? 0)
            + (float) $signedAdjustment
        );
    }
}
