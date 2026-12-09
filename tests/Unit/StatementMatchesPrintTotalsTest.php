<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\AccountController;
use App\Models\Invoice;
use App\Services\InvoicePrintBuilder;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Statement detailed I/R/S lines must equal printed paper totals.
 * Commercial discount must NOT be dumped onto the tax (-I) line.
 */
class StatementMatchesPrintTotalsTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_detailed_statement_rows_match_print_and_keep_discount_off_tax(): void
    {
        $printBuilder = Mockery::mock(InvoicePrintBuilder::class);
        $printBuilder->shouldReceive('build')->once()->andReturn([
            'tax' => [
                'total' => 11400.0,
                'vat' => 1400.0,
                'discount' => 0,
                'number' => '2026-63997-478-I',
                'label' => 'ضريبية',
                'items' => collect([(object) ['id' => 1]]),
                'suffix' => 'I',
            ],
            'receipt' => [
                'total' => 500.0,
                'vat' => 0,
                'discount' => 0,
                'number' => '2026-63997-478-R',
                'label' => 'إيصالات',
                'items' => collect([(object) ['id' => 2]]),
                'suffix' => 'R',
            ],
            'additional' => [
                'total' => 200.0,
                'vat' => 0,
                'discount' => 0,
                'number' => '2026-63997-478-S',
                'label' => 'خدمات إضافية',
                'items' => collect([(object) ['id' => 3]]),
                'suffix' => 'S',
            ],
            'combined_total' => 11600.0, // 11400 + 500 + 200 - 500 discount
            'commercial_discount' => 500.0,
            'commercial_addition' => 0.0,
        ]);

        $invoice = new Invoice([
            'invoice_number' => '2026-63997-478',
            'discount' => 500,
            'adjustment_type' => 'discount',
            'transportation_total_before_vat' => 10000,
            'value_added_tax' => 14,
            'invoice_total_before_tax' => 10000,
        ]);

        // Old bug: legacyTotal (with discount) - sectionSum was patched onto I.
        // 11600 - (11400+500+200) = -500 would have made I = 10900 instead of 11400.
        $legacyTotal = 11600.0;

        $rows = $this->invokeBuildDetailed($printBuilder, $invoice, $legacyTotal);
        $bySection = collect($rows)->keyBy('section');

        $this->assertSame(11400.0, (float) $bySection['tax']['total']);
        $this->assertSame('2026-63997-478-I', $bySection['tax']['invoice_number']);
        $this->assertSame(500.0, (float) $bySection['receipt']['total']);
        $this->assertSame(200.0, (float) $bySection['additional']['total']);
        $this->assertTrue($bySection->has('adjustment'));
        $this->assertSame(-500.0, (float) $bySection['adjustment']['total']);

        $sum = round(collect($rows)->sum('total'), 2);
        $this->assertSame(11600.0, $sum);
    }

    public function test_no_legacy_diff_is_applied_when_totals_diverge(): void
    {
        $printBuilder = Mockery::mock(InvoicePrintBuilder::class);
        $printBuilder->shouldReceive('build')->once()->andReturn([
            'tax' => [
                'total' => 1000.0,
                'vat' => 0,
                'discount' => 0,
                'number' => '2026-1-1-I',
                'label' => 'ضريبية',
                'items' => collect([(object) ['id' => 1]]),
                'suffix' => 'I',
            ],
            'receipt' => [
                'total' => 0.0,
                'vat' => 0,
                'discount' => 0,
                'number' => '2026-1-1-R',
                'label' => 'إيصالات',
                'items' => collect(),
                'suffix' => 'R',
            ],
            'additional' => [
                'total' => 0.0,
                'vat' => 0,
                'discount' => 0,
                'number' => '2026-1-1-S',
                'label' => 'خدمات إضافية',
                'items' => collect(),
                'suffix' => 'S',
            ],
            'combined_total' => 1000.0,
            'commercial_discount' => 0.0,
            'commercial_addition' => 0.0,
        ]);

        $invoice = new Invoice([
            'invoice_number' => '2026-1-1',
            'discount' => 0,
            'adjustment_type' => 'discount',
            'transportation_total_before_vat' => 1000,
            'value_added_tax' => 0,
            'invoice_total_before_tax' => 1000,
        ]);

        // Stale/wrong ledger total must NOT inflate the printed I line.
        $rows = $this->invokeBuildDetailed($printBuilder, $invoice, 9999.0);

        $this->assertCount(1, $rows);
        $this->assertSame('tax', $rows[0]['section']);
        $this->assertSame(1000.0, (float) $rows[0]['total']);
    }

    private function invokeBuildDetailed(InvoicePrintBuilder $printBuilder, Invoice $invoice, float $legacyTotal): array
    {
        $method = new ReflectionMethod(AccountController::class, 'buildDetailedInvoiceSectionRows');
        $method->setAccessible(true);

        return $method->invoke(
            app(AccountController::class),
            $printBuilder,
            $invoice,
            now(),
            'BOOK-1',
            (string) $invoice->invoice_number,
            $legacyTotal
        );
    }
}
