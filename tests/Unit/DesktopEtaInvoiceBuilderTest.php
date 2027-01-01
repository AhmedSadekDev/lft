<?php

namespace Tests\Unit;

use App\Mappers\InvoicePrintSectionMapper;
use App\Models\AgentExpense;
use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\BookingService;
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

    public function test_container_description_appends_reefer_driver_and_truck(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'containerDescription');
        $method->setAccessible(true);

        $book = new Booking();
        $book->forceFill(['certificate_number' => '86776']);
        $factory = new Factory();
        $factory->forceFill(['name' => 'هاي فريت دولي']);
        $book->setRelation('factory', $factory);

        $driver = new \App\Models\Driver();
        $driver->forceFill(['name' => 'طارق محمد']);
        $car = new \App\Models\Car();
        $car->forceFill(['car_number' => '5415 د س ه']);
        $policy = new \App\Models\DeliveryPolicy();
        $policy->forceFill(['id' => 9]);
        $policy->setRelation('driver', $driver);
        $policy->setRelation('car', $car);

        $detail = new \App\Models\BookingContainerReeferDetail();
        $detail->forceFill([
            'trailer_number' => '3257 د م ر',
            'foreign_trailer' => 'XA508FV',
        ]);

        $departure = new \stdClass();
        $departure->title = 'دمياط';
        $loading = new \stdClass();
        $loading->title = 'اكتوبر';

        $container = new BookingContainer();
        $container->setRelation('branch', null);
        $container->setRelation('delivery_policies', collect([$policy]));
        $container->setRelation('reeferDetail', $detail);
        $container->setRelation('departure', $departure);
        $container->setRelation('loading', $loading);

        $description = $method->invoke($builder, $book, $container);

        $this->assertSame(
            'هاي فريت دولي - رقم الشهادة: 86776 // سائق: طارق محمد // سيارة: 5415 د س ه // مقطورة: 3257 د م ر // دبل أجنبي: XA508FV // تحميل: دمياط // وجهة: اكتوبر',
            $description
        );
    }

    public function test_container_description_includes_usd_reference_under_certificate(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'containerDescription');
        $method->setAccessible(true);

        $book = new Booking();
        $book->forceFill(['certificate_number' => '930']);
        $factory = new Factory();
        $factory->forceFill(['name' => 'نستله']);
        $book->setRelation('factory', $factory);

        $container = new BookingContainer();
        $container->forceFill([
            'currency' => 'USD',
            'foreign_amount' => 9500,
            'exchange_rate' => 54.5,
            'price' => 517750,
        ]);
        $container->setRelation('branch', null);
        $container->setRelation('delivery_policies', collect());

        $description = $method->invoke($builder, $book, $container);

        $this->assertSame(
            'نستله - رقم الشهادة: 930 // $ 9,500.00 (مرجع × 54.5)',
            $description
        );
    }

    public function test_all_lines_follow_selected_invoice_type(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'codeAndVatForInvoiceType');
        $method->setAccessible(true);

        $company = new CompanyFatoorah();
        $company->forceFill([
            'itemCode' => 'EG-FALLBACK-000',
            'item_code_local_vat' => 'EG-LOCAL-101',
            'item_code_export_no_vat' => 'EG-EXPORT-111',
            'item_code_transit_no_vat' => 'EG-TRANSIT-121',
        ]);

        [$exportCode, $exportVat] = $method->invoke($builder, $company, EtaInvoiceType::EXPORT_NO_VAT);
        [$localCode, $localVat] = $method->invoke($builder, $company, EtaInvoiceType::LOCAL_VAT);
        [$transitCode, $transitVat] = $method->invoke($builder, $company, EtaInvoiceType::TRANSIT_NO_VAT);

        $this->assertSame('EG-EXPORT-111', $exportCode);
        $this->assertFalse($exportVat);
        $this->assertSame('EG-LOCAL-101', $localCode);
        $this->assertTrue($localVat);
        $this->assertSame('EG-TRANSIT-121', $transitCode);
        $this->assertFalse($transitVat);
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
        $this->assertSame('JOB', $vatLine['unitType']);
        $this->assertSame(140, $vatLine['taxableItems'][0]['amount']);
        $this->assertSame(1140, $vatLine['total']);
        $this->assertSame(
            $vatLine['total'],
            EtaMoney::round($vatLine['netTotal'] + $vatLine['taxableItems'][0]['amount'])
        );

        $plain = $method->invoke($builder, 'بياته مصاريف اخري', 'EG-EXPORT-111', 468.9, false, 'S2');
        $this->assertSame(468.9, $plain['salesTotal']);
        $this->assertSame(468.9, $plain['unitValue']['amountEGP']);
        $this->assertSame('JOB', $plain['unitType']);
        $this->assertSame([], $plain['taxableItems']);
        $this->assertSame(468.9, $plain['total']);
    }

    public function test_eta_unit_money_converts_usd_with_rate(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'etaUnitMoney');
        $method->setAccessible(true);

        $container = new BookingContainer();
        $container->forceFill([
            'currency' => 'USD',
            'foreign_amount' => 1000,
            'exchange_rate' => 49.5,
            'price' => 49500,
        ]);

        $money = $method->invoke($builder, $container);

        $this->assertSame(49500.0, $money['amountEGP']);
        $this->assertSame('USD', $money['unitValue']['currencySold']);
        $this->assertSame(1000, $money['unitValue']['amountSold']);
        $this->assertSame(49.5, $money['unitValue']['currencyExchangeRate']);
        $this->assertSame(49500, $money['unitValue']['amountEGP']);
    }

    public function test_eta_unit_money_rejects_usd_without_rate(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $method = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'etaUnitMoney');
        $method->setAccessible(true);

        $container = new BookingContainer();
        $container->forceFill([
            'currency' => 'USD',
            'foreign_amount' => 10500,
            'exchange_rate' => null,
            'price' => 0,
        ]);

        $this->assertNull($method->invoke($builder, $container));
    }

    public function test_eta_includes_tax_and_clearance_not_receipts(): void
    {
        $builder = new DesktopEtaInvoiceBuilder();
        $serviceMethod = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'shouldIncludeServiceOnEta');
        $serviceMethod->setAccessible(true);
        $expenseMethod = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'shouldIncludeExpenseOnEta');
        $expenseMethod->setAccessible(true);
        $looksLike = new ReflectionMethod(DesktopEtaInvoiceBuilder::class, 'looksLikeClearanceOrOtherExpense');
        $looksLike->setAccessible(true);

        $plainService = new BookingService();
        $this->assertTrue($serviceMethod->invoke($builder, $plainService, InvoicePrintSectionMapper::TAX));
        $this->assertFalse($serviceMethod->invoke($builder, $plainService, InvoicePrintSectionMapper::RECEIPT));
        $this->assertFalse($serviceMethod->invoke($builder, $plainService, InvoicePrintSectionMapper::HIDDEN));
        $this->assertFalse($serviceMethod->invoke($builder, $plainService, InvoicePrintSectionMapper::ADDITIONAL));

        $this->assertTrue($looksLike->invoke($builder, 'مصاريف أخرى فرق عبارة'));
        $this->assertTrue($looksLike->invoke($builder, 'فرق العبارة'));
        $this->assertFalse($looksLike->invoke($builder, 'ايصال عمال'));
        $this->assertFalse($looksLike->invoke($builder, 'فرق تخليص رورو'));
        $this->assertFalse($looksLike->invoke($builder, 'مصاريف تخليص'));
        $this->assertFalse($looksLike->invoke($builder, 'مصاريف أخرى تخليص'));

        $clearanceService = new BookingService();
        $clearanceService->setRelation('service', (object) [
            'name' => 'فرق تخليص رورو',
            'serviceCategory' => (object) ['title' => 'خدمات'],
        ]);

        $this->assertFalse($serviceMethod->invoke($builder, $clearanceService, InvoicePrintSectionMapper::ADDITIONAL));

        $taxExpense = new AgentExpense();
        $receiptExpense = new AgentExpense();
        $ferryExpense = new AgentExpense();
        $ferryExpense->forceFill(['notes' => 'مصاريف أخرى فرق عبارة']);
        $clearanceExpense = new AgentExpense();
        $clearanceExpense->forceFill(['notes' => 'فرق تخليص رورو']);

        $this->assertTrue($expenseMethod->invoke($builder, $taxExpense, InvoicePrintSectionMapper::TAX));
        $this->assertFalse($expenseMethod->invoke($builder, $receiptExpense, InvoicePrintSectionMapper::RECEIPT));
        $this->assertFalse($expenseMethod->invoke($builder, $receiptExpense, InvoicePrintSectionMapper::HIDDEN));
        $this->assertTrue($expenseMethod->invoke($builder, $ferryExpense, InvoicePrintSectionMapper::ADDITIONAL));
        $this->assertFalse($expenseMethod->invoke($builder, $clearanceExpense, InvoicePrintSectionMapper::ADDITIONAL));
        $this->assertFalse($expenseMethod->invoke($builder, $receiptExpense, null));
    }
}
