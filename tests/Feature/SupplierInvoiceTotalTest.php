<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SupplierInvoiceTotalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplierInvoiceTotalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->createSchema();
        $this->seedInvoiceLines();
    }

    public function test_same_supplier_invoice_sums_only_that_invoice_and_keeps_currencies_separate(): void
    {
        $summary = app(SupplierInvoiceTotalService::class)->summarize(1, '20260657');

        $this->assertSame(3, $summary['receipts_count']);
        $this->assertEquals(400, $summary['totals']['EGP']);
        $this->assertEquals(20, $summary['totals']['USD']);
        $this->assertSame(
            ['ميزان شاحنة', 'كشف', 'تخليص'],
            array_column($summary['lines'], 'label')
        );
    }

    public function test_editing_a_line_excludes_the_current_receipt_from_the_saved_total(): void
    {
        $summary = app(SupplierInvoiceTotalService::class)->summarize(1, '20260657', 1, 11);

        $this->assertSame(2, $summary['receipts_count']);
        $this->assertEquals(150, $summary['totals']['EGP']);
        $this->assertEquals(20, $summary['totals']['USD']);
    }

    public function test_invoice_total_endpoint_returns_the_saved_sum(): void
    {
        $user = new User;
        $user->forceFill(['id' => 1]);
        $this->actingAs($user, 'web');

        $this->getJson(route('suppliers.invoice_total', [
            'supplier_id' => 1,
            'supplier_invoice_number' => ' 20260657 ',
        ]))
            ->assertOk()
            ->assertJsonPath('receipts_count', 3)
            ->assertJsonPath('totals.EGP', 400)
            ->assertJsonPath('totals.USD', 20);
    }

    public function test_other_supplier_or_invoice_is_not_included(): void
    {
        $summary = app(SupplierInvoiceTotalService::class)->summarize(2, '20260657');

        $this->assertSame(1, $summary['receipts_count']);
        $this->assertEquals(90, $summary['totals']['EGP']);
        $this->assertEquals(0, $summary['totals']['USD']);
    }

    public function test_supplier_line_without_a_receipt_row_is_still_counted(): void
    {
        $summary = app(SupplierInvoiceTotalService::class)->summarize(1, 'بدون إيصال');

        $this->assertSame(1, $summary['receipts_count']);
        $this->assertEquals(40, $summary['totals']['EGP']);
        $this->assertSame('كشف', $summary['lines'][0]['label']);
    }

    private function createSchema(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_number')->nullable();
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('booking_services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('payment_type')->nullable();
            $table->string('supplier_invoice_number')->nullable();
            $table->string('currency')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('foreign_amount', 14, 2)->nullable();
            $table->string('note')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
        });
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('booking_service_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('payment_source')->nullable();
            $table->string('supplier_invoice_number')->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    private function seedInvoiceLines(): void
    {
        DB::table('suppliers')->insert([
            ['id' => 1, 'name' => 'ليزر ترانس', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'مورد تاني', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('bookings')->insert([
            ['id' => 1, 'booking_number' => 'ZIMUDMT80042621', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('services')->insert([
            ['id' => 1, 'name' => 'ميزان شاحنة', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'كشف', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'name' => 'تخليص', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 4, 'name' => 'خدمة مورد تاني', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->insertLine(1, 11, 1, 1, '20260657', 'EGP', 250, null, 250);
        $this->insertLine(2, 12, 1, 2, '20260657', 'USD', 0, 20, 0);
        $this->insertLine(3, 13, 1, 3, '20260657', 'EGP', 150, null, 150);
        $this->insertLine(4, 14, 1, 1, 'فاتورة تانية', 'EGP', 500, null, 500);
        $this->insertLine(5, 15, 2, 4, '20260657', 'EGP', 90, null, 90);

        DB::table('booking_services')->insert([
            'id' => 16,
            'booking_id' => 1,
            'service_id' => 2,
            'supplier_id' => 1,
            'payment_type' => 'supplier',
            'supplier_invoice_number' => 'بدون إيصال',
            'currency' => 'EGP',
            'price' => 40,
            'foreign_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertLine(
        int $receiptId,
        int $serviceId,
        int $supplierId,
        int $catalogServiceId,
        string $invoiceNumber,
        string $currency,
        float $price,
        ?float $foreignAmount,
        float $cost
    ): void {
        DB::table('booking_services')->insert([
            'id' => $serviceId,
            'booking_id' => 1,
            'service_id' => $catalogServiceId,
            'supplier_id' => $supplierId,
            'payment_type' => 'supplier',
            'supplier_invoice_number' => $invoiceNumber,
            'currency' => $currency,
            'price' => $price,
            'foreign_amount' => $foreignAmount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('receipts')->insert([
            'id' => $receiptId,
            'booking_id' => 1,
            'booking_service_id' => $serviceId,
            'supplier_id' => $supplierId,
            'payment_source' => 'supplier',
            'supplier_invoice_number' => $invoiceNumber,
            'cost' => $cost,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
