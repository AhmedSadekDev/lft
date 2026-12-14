<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\CompanyFatoorah;
use App\Models\Factory;
use App\Services\DesktopEtaInvoiceBuilder;
use App\Support\EtaInvoiceType;
use App\Support\EtaMoney;
use ReflectionMethod;
use Tests\TestCase;

class DesktopEtaInvoiceBuilderTest extends TestCase
{
    public function test_eta_money_rounds_to_five_decimals_and_ints(): void
    {
        $this->assertSame(20000, EtaMoney::round(20000.00000));
        $this->assertSame(468.9, EtaMoney::round(468.90000));
        $this->assertSame(468.9, EtaMoney::round(468.8999999999));
        $this->assertSame(30, EtaMoney::round(30.00000));
        $this->assertSame(22590.9, EtaMoney::round(20000 + 500 + 468.9 + 30 + 1592));
    }

    public function test_normalize_document_keeps_line_math_consistent(): void
    {
        $doc = [
            'invoiceLines' => [[
                'quantity' => 1,
                'salesTotal' => 468.8999999999,
                'netTotal' => 468.8999999999,
                'total' => 468.8999999999,
                'unitValue' => ['currencySold' => 'EGP', 'amountEGP' => 468.8999999999],
                'taxableItems' => [['taxType' => 'T4', 'amount' => 0, 'subType' => 'W014', 'rate' => 0]],
            ]],
            'totalSalesAmount' => 468.8999999999,
            'netAmount' => 468.8999999999,
            'totalAmount' => 468.8999999999,
            'taxTotals' => [['taxType' => 'T1', 'amount' => 0]],
        ];

        $normalized = EtaMoney::normalizeDocument($doc);
        $line = $normalized['invoiceLines'][0];

        $this->assertSame(468.9, $line['unitValue']['amountEGP']);
        $this->assertSame(468.9, $line['salesTotal']);
        $this->assertSame(468.9, $line['netTotal']);
        $this->assertSame(468.9, $line['total']);
        $this->assertSame(
            $line['salesTotal'],
            EtaMoney::round($line['unitValue']['amountEGP'] * $line['quantity'])
        );
    }

    public function test_container_description_puts_factory_then_certificate_label(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'containerDescription');
        $method->setAccessible(true);

        $book = new Booking();
        $book->forceFill(['certificate_number' => '352150']);
        $factory = new Factory();
        $factory->forceFill(['name' => 'الخبراء المصريون']);
        $book->setRelation('factory', $factory);

        $container = new BookingContainer();
        $container->setRelation('branch', null);

        $description = $method->invoke($builder, $book, $container);

        $this->assertSame('الخبراء المصريون - رقم الشهادة: 352150', $description);
    }

    public function test_taxed_and_untaxed_codes_split_correctly(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'codeAndVatForLine');
        $method->setAccessible(true);

        $company = new CompanyFatoorah();
        $company->forceFill([
            'itemCode' => 'EG-FALLBACK-000',
            'item_code_local_vat' => 'EG-LOCAL-101',
            'item_code_export_no_vat' => 'EG-EXPORT-111',
            'item_code_transit_no_vat' => 'EG-TRANSIT-121',
        ]);

        [$taxedCode, $taxedVat] = $method->invoke($builder, $company, EtaInvoiceType::EXPORT_NO_VAT, true);
        [$untaxedCode, $untaxedVat] = $method->invoke($builder, $company, EtaInvoiceType::EXPORT_NO_VAT, false);

        $this->assertSame('EG-LOCAL-101', $taxedCode);
        $this->assertTrue($taxedVat);
        $this->assertSame('EG-EXPORT-111', $untaxedCode);
        $this->assertFalse($untaxedVat);
    }

    public function test_line_totals_match_eta_rules_for_vat_and_non_vat(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'line');
        $method->setAccessible(true);

        $vatLine = $method->invoke($builder, 'خدمة ضريبية', 'EG-LOCAL-101', 1000, true, 'S1');
        $this->assertSame(1000, $vatLine['salesTotal']);
        $this->assertSame(1000, $vatLine['netTotal']);
        $this->assertSame(1000, $vatLine['unitValue']['amountEGP']);
        $this->assertSame(140, $vatLine['taxableItems'][0]['amount']);
        $this->assertSame(1140, $vatLine['total']);
        $this->assertSame(
            $vatLine['total'],
            EtaMoney::round($vatLine['netTotal'] + $vatLine['taxableItems'][0]['amount'])
        );

        $plain = $method->invoke($builder, 'ايصال', 'EG-EXPORT-111', 468.9, false, 'S2');
        $this->assertSame(468.9, $plain['salesTotal']);
        $this->assertSame(468.9, $plain['unitValue']['amountEGP']);
        $this->assertSame(0, $plain['taxableItems'][0]['amount']);
        $this->assertSame(468.9, $plain['total']);
    }
}
