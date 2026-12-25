<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Driver;
use App\Models\FleetDriverEntry;
use App\Models\FleetStockBatch;
use App\Services\FleetReportService;
use App\Services\FleetStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FleetAssetsModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('cars', function (Blueprint $table) {
            $table->id();
            $table->string('car_number')->nullable();
            $table->string('ownership')->default('external');
            $table->string('fleet_name')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->timestamps();
        });
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_stock_batches', function (Blueprint $table) {
            $table->id();
            $table->string('part_name');
            $table->decimal('quantity', 14, 3);
            $table->decimal('remaining_qty', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->date('purchased_at');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_stock_issues', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('car_id');
            $table->string('part_name');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('total_cost', 14, 2);
            $table->date('issued_at');
            $table->unsignedInteger('odometer')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_driver_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('driver_id');
            $table->unsignedBigInteger('car_id')->nullable();
            $table->unsignedBigInteger('fleet_trip_id')->nullable();
            $table->date('entry_date');
            $table->string('kind');
            $table->string('category')->nullable();
            $table->decimal('amount', 14, 2);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function test_garage_keeps_purchase_cost_until_parts_are_issued_to_a_company_car(): void
    {
        $company = Car::create(['car_number' => '101', 'ownership' => 'company', 'fleet_name' => '101']);
        $external = Car::create(['car_number' => 'غريبة', 'ownership' => 'external']);
        $stock = app(FleetStockService::class);

        $stock->purchase([
            'part_name' => 'فردة كاوتش',
            'quantity' => 50,
            'unit_cost' => 7500,
            'purchased_at' => '2026-11-01',
        ], 1);

        $this->assertSame(375000.0, $stock->garageValue());

        $issues = $stock->issueToCar([
            'part_name' => 'فردة كاوتش',
            'car_id' => $company->id,
            'quantity' => 2,
            'issued_at' => '2026-12-10',
            'odometer' => 120000,
        ], 1);

        $this->assertCount(1, $issues);
        $this->assertSame(15000.0, (float) $issues[0]->total_cost);
        $this->assertSame(360000.0, $stock->garageValue());
        $this->assertSame(48.0, (float) FleetStockBatch::first()->remaining_qty);
        $this->assertSame(120000, (int) $company->fresh()->odometer);

        $this->expectException(ValidationException::class);
        $stock->issueToCar([
            'part_name' => 'فردة كاوتش',
            'car_id' => $external->id,
            'quantity' => 1,
            'issued_at' => '2026-12-11',
        ], 1);
    }

    public function test_driver_balance_follows_the_driver_across_cars(): void
    {
        $driver = Driver::create(['name' => 'تامر خالد']);
        $first = Car::create(['car_number' => '101', 'ownership' => 'company']);
        $second = Car::create(['car_number' => '102', 'ownership' => 'company']);

        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $first->id,
            'entry_date' => '2026-12-01',
            'kind' => 'custody',
            'amount' => 7000,
        ]);
        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $first->id,
            'entry_date' => '2026-12-01',
            'kind' => 'expense',
            'category' => 'fuel',
            'amount' => 6800,
        ]);
        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $second->id,
            'entry_date' => '2026-12-08',
            'kind' => 'custody',
            'amount' => 500,
        ]);

        $this->assertSame(700.0, app(FleetReportService::class)->driverBalance($driver->id));
    }
}
