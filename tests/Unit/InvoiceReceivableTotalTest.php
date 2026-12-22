<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\Invoice;
use App\Services\InvoicePrintBuilder;
use Mockery;
use Tests\TestCase;

class InvoiceReceivableTotalTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_receivable_total_matches_printed_combined_total(): void
    {
        $printBuilder = Mockery::mock(InvoicePrintBuilder::class);
        $printBuilder->shouldReceive('build')->once()->andReturn([
            'combined_total' => 10302.70,
        ]);
        $this->app->instance(InvoicePrintBuilder::class, $printBuilder);

        $invoice = new Invoice([
            'invoice_number' => '2026-52472-327',
            'transportation_total_before_vat' => 3000,
            'taxed_services_total_before_vat' => 1700,
            'untaxed_services_total_before_vat' => 6882.70,
            'value_added_tax' => 14,
        ]);
        $invoice->id = 327;
        $invoice->setRelation('booking', new Booking());

        $this->assertSame(10302.70, $invoice->receivableTotal());
    }

    public function test_stored_fallback_does_not_double_count_taxed_services(): void
    {
        $invoice = new class extends Invoice {
            public function getInvoiceTotalBeforeTaxAttribute()
            {
                return 4700.00; // transport 3000 + taxed service 1700
            }

            public function getValueAddedTaxAmountAttribute()
            {
                return 658.00;
            }

            public function getSalesTaxAmountAttribute()
            {
                return 0.0;
            }
        };
        $invoice->forceFill([
            'transportation_total_before_vat' => 3000,
            'taxed_services_total_before_vat' => 1700,
            'untaxed_services_total_before_vat' => 3882.70,
            'discount' => 0,
            'adjustment_type' => 'discount',
        ]);

        $this->assertSame(9240.70, $invoice->receivableTotalFromStoredFields());
    }
}
