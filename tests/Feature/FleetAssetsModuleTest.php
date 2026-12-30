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
            $table->string('phone')->nullable();
            $table->string('ownership')->default('external');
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
            $table->unsignedBigInteger('fleet_maintenance_id')->nullable();
            $table->string('source')->default('manual');
            $table->date('entry_date');
            $table->string('kind');
            $table->string('category')->nullable();
            $table->decimal('amount', 14, 2);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_maintenances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('car_id');
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->unsignedBigInteger('driver_entry_id')->nullable();
            $table->date('maintained_at');
            $table->unsignedInteger('odometer')->nullable();
            $table->string('title');
            $table->decimal('cost', 14, 2);
            $table->boolean('paid_from_custody')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_trips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('car_id');
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->date('trip_date');
            $table->unsignedInteger('odometer')->nullable();
            $table->string('kind')->default('other');
            $table->string('destination')->nullable();
            $table->string('counterparty')->nullable();
            $table->decimal('trip_amount', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('delivery_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('car_id')->nullable();
            $table->unsignedBigInteger('driver_id')->nullable();
            $table->date('date')->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->boolean('is_settled')->default(false);
            $table->timestamps();
        });
        Schema::create('money_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('delivery_policy_id')->nullable();
            $table->unsignedTinyInteger('type')->default(3);
            $table->decimal('value', 14, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('agent_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('delivery_policy_id')->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->timestamp('voided_at')->nullable();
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

    public function test_driver_accounts_list_company_drivers_and_outside_drivers_still_holding_money(): void
    {
        $company = Driver::create(['name' => 'سواق المكتب', 'ownership' => 'company']);
        $outsideWithMoney = Driver::create(['name' => 'سواق غريب معاه عهدة']);
        $outside = Driver::create(['name' => 'سواق غريب']);
        FleetDriverEntry::create([
            'driver_id' => $outsideWithMoney->id,
            'entry_date' => '2026-12-01',
            'kind' => 'custody',
            'amount' => 300,
        ]);

        $data = app(\App\Http\Controllers\Admin\FleetController::class)
            ->drivers(app(FleetReportService::class))
            ->getData();

        $this->assertEqualsCanonicalizing([$company->id, $outsideWithMoney->id], $data['drivers']->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$outsideWithMoney->id, $outside->id], $data['unmarkedDrivers']->pluck('id')->all());

        app(\App\Http\Controllers\Admin\FleetController::class)->markCompanyDrivers(
            \Illuminate\Http\Request::create('/', 'POST', ['driver_ids' => [$outside->id]])
        );

        $this->assertTrue($outside->fresh()->isCompanyOwned());
    }

    public function test_every_fleet_page_exports_to_excel_and_pdf(): void
    {
        $car = Car::create(['car_number' => '4293 ج ى ا', 'ownership' => 'company', 'odometer' => 120000]);
        $driver = Driver::create(['name' => 'تامر خالد', 'phone' => '01000000001', 'ownership' => 'company']);
        $month = now()->format('Y-m');
        $day = $month.'-01';
        \App\Models\FleetTrip::create(['car_id' => $car->id, 'driver_id' => $driver->id, 'trip_date' => $day, 'kind' => 'other', 'destination' => 'العاشر', 'trip_amount' => 5000]);
        \App\Models\FleetMaintenance::create(['car_id' => $car->id, 'maintained_at' => $day, 'title' => 'زيت', 'cost' => 800]);
        FleetDriverEntry::create(['driver_id' => $driver->id, 'car_id' => $car->id, 'entry_date' => $day, 'kind' => 'custody', 'amount' => 1000]);
        DB::table('delivery_policies')->insert(['car_id' => $car->id, 'driver_id' => $driver->id, 'date' => $day, 'cost' => 3000, 'created_at' => now()]);
        $stock = app(FleetStockService::class);
        $stock->purchase(['part_name' => 'كاوتش', 'quantity' => 4, 'unit_cost' => 100, 'purchased_at' => $day], 1);
        $stock->issueToCar(['part_name' => 'كاوتش', 'car_id' => $car->id, 'quantity' => 1, 'issued_at' => $day], 1);

        $controller = app(\App\Http\Controllers\Admin\FleetController::class);
        $reports = app(FleetReportService::class);
        $exports = app(\App\Services\FleetExportService::class);
        $request = \Illuminate\Http\Request::create('/', 'GET', ['month' => $month]);
        $this->app->instance('request', $request);

        $document = $exports->car($controller->car($car, $reports)->getData());
        $this->assertSame([8000.0, 0.0, 800.0, 100.0, 7100.0], $document['sections'][0]['rows'][0]);

        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($controller->driversExport('excel', $reports, $exports)->getFile()->getPathname());
        $this->assertSame('01000000001', $book->getSheet(0)->getCell('B5')->getValue());

        foreach (['excel', 'pdf'] as $format) {
            $responses = [
                $controller->indexExport($format, $reports, $exports),
                $controller->carExport($car, $format, $reports, $exports),
                $controller->garageExport($format, $stock, $exports),
                $controller->driversExport($format, $reports, $exports),
                $controller->driverExport($driver, $format, $reports, $exports),
                $format === 'excel' ? $controller->reportExcel($request, $reports, $exports) : $controller->reportPdf($request, $reports, $exports),
            ];
            foreach ($responses as $response) {
                $this->assertSame(200, $response->getStatusCode());
                if ($format === 'pdf') {
                    $this->assertStringStartsWith('%PDF', $response->getContent());
                } else {
                    $this->assertGreaterThan(0, \PhpOffice\PhpSpreadsheet\IOFactory::load($response->getFile()->getPathname())->getSheetCount());
                }
            }
        }

        $this->assertStringContainsString('/fleet/cars/'.$car->id.'/export/pdf?month='.$month, route('fleet.car.export', ['car' => $car, 'month' => $month, 'format' => 'pdf']));
    }

    public function test_driver_expense_items_include_the_repeating_trip_costs_and_new_items(): void
    {
        Schema::create('fleet_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $options = FleetDriverEntry::categoryOptions();
        foreach (['كارتة', 'مخالفة', 'ميناء', 'مرور', 'تصريح', 'طريق', 'بياتة', 'بنزين', 'مصروف شخصي'] as $label) {
            $this->assertContains($label, $options);
        }

        app(\App\Http\Controllers\Admin\FleetController::class)->storeExpenseCategory(
            \Illuminate\Http\Request::create('/', 'POST', ['name' => 'ميزان'])
        );
        $this->assertSame('ميزان', FleetDriverEntry::categoryOptions()['c:ميزان']);

        $entry = FleetDriverEntry::create([
            'driver_id' => 1, 'entry_date' => '2026-12-30', 'kind' => 'expense', 'category' => 'c:ميزان', 'amount' => 50,
        ]);
        $this->assertSame('ميزان', $entry->categoryLabel());
        $this->assertSame('بنزين', (new FleetDriverEntry(['category' => 'fuel']))->categoryLabel());

        $driver = Driver::create(['name' => 'تامر خالد', 'ownership' => 'company']);
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->shouldReceive('hasPermissionTo')->andReturn(true);
        $user->forceFill(['id' => 1, 'name' => 'مدير']);
        $this->actingAs($user);
        $data = app(\App\Http\Controllers\Admin\FleetController::class)
            ->driver($driver, app(FleetReportService::class))
            ->getData() + ['errors' => new \Illuminate\Support\ViewErrorBag];
        $blade = file_get_contents(resource_path('views/admin/fleet/driver.blade.php'));
        $blade = preg_replace("/@extends\('layouts.admin'\)\s*/", '', $blade);
        $blade = str_replace(["@section('content')", '@endsection'], '', $blade);
        $html = \Illuminate\Support\Facades\Blade::render($blade, $data);
        foreach (['كارتة', 'مخالفة', 'ميناء', 'مرور', 'تصريح', 'طريق', 'بياتة', 'ميزان', 'إضافة بند', 'مصروف شخصي'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_part_names_match_after_arabic_letter_variants(): void
    {
        $car = Car::create(['car_number' => '101', 'ownership' => 'company']);
        $stock = app(FleetStockService::class);
        $stock->purchase([
            'part_name' => 'فردة كاوتش',
            'quantity' => 2,
            'unit_cost' => 100,
            'purchased_at' => '2026-12-01',
        ], 1);

        $issues = $stock->issueToCar([
            'part_name' => 'فرده  كاوتش',
            'car_id' => $car->id,
            'quantity' => 1,
            'issued_at' => '2026-12-02',
        ], 1);

        $this->assertCount(1, $issues);
        $this->assertSame(100.0, $stock->garageValue());
    }

    public function test_issue_can_be_reversed_and_odometer_cannot_go_backwards(): void
    {
        $car = Car::create(['car_number' => '101', 'ownership' => 'company', 'odometer' => 1000]);
        $stock = app(FleetStockService::class);
        $stock->purchase([
            'part_name' => 'فلتر',
            'quantity' => 1,
            'unit_cost' => 200,
            'purchased_at' => '2026-12-01',
        ], 1);

        $issues = $stock->issueToCar([
            'part_name' => 'فلتر',
            'car_id' => $car->id,
            'quantity' => 1,
            'issued_at' => '2026-12-02',
            'odometer' => 1100,
        ], 1);
        $stock->reverseIssue($issues[0]);
        $this->assertSame(200.0, $stock->garageValue());
        $this->assertSame(1100, (int) $car->fresh()->odometer);

        $stock->purchase([
            'part_name' => 'فلتر',
            'quantity' => 1,
            'unit_cost' => 200,
            'purchased_at' => '2026-12-03',
        ], 1);
        $stock->issueToCar([
            'part_name' => 'فلتر',
            'car_id' => $car->id,
            'quantity' => 1,
            'issued_at' => '2026-12-03',
            'odometer' => 900,
        ], 1);
        $this->assertSame(1100, (int) $car->fresh()->odometer);
    }

    public function test_custody_maintenance_hits_the_driver_once(): void
    {
        $driver = Driver::create(['name' => 'سواق']);
        $car = Car::create(['car_number' => '101', 'ownership' => 'company']);
        $maintenance = \App\Models\FleetMaintenance::create([
            'car_id' => $car->id,
            'driver_id' => $driver->id,
            'maintained_at' => '2026-12-05',
            'title' => 'تيل',
            'cost' => 800,
            'paid_from_custody' => true,
        ]);
        $entry = FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $car->id,
            'fleet_maintenance_id' => $maintenance->id,
            'source' => 'maintenance',
            'entry_date' => '2026-12-05',
            'kind' => 'expense',
            'category' => 'maintenance',
            'amount' => 800,
        ]);
        $maintenance->driver_entry_id = $entry->id;
        $maintenance->save();

        FleetDriverEntry::create([
            'driver_id' => $driver->id,
            'car_id' => $car->id,
            'entry_date' => '2026-12-01',
            'kind' => 'custody',
            'amount' => 1000,
            'source' => 'manual',
        ]);

        $row = app(FleetReportService::class)->carRow($car, '2026-12-01', '2026-12-31');
        $this->assertSame(0.0, $row['maintenance']);
        $this->assertSame(800.0, $row['driver_expenses']);
        $this->assertSame(-800.0, $row['net']);
        $this->assertSame(200.0, app(FleetReportService::class)->driverBalance($driver->id));
    }

    public function test_open_company_policy_counts_on_the_driver_and_settled_policy_does_not(): void
    {
        $driver = Driver::create(['name' => 'سواق']);
        $car = Car::create(['car_number' => '101', 'ownership' => 'company']);

        DB::table('delivery_policies')->insert([
            'car_id' => $car->id,
            'driver_id' => $driver->id,
            'date' => '2026-12-04',
            'cost' => 3000,
            'is_settled' => 0,
            'created_at' => '2026-12-04 08:00:00',
            'updated_at' => '2026-12-04 08:00:00',
        ]);
        DB::table('money_transfers')->insert([
            'delivery_policy_id' => 1,
            'type' => 3,
            'value' => 1500,
            'created_at' => '2026-12-04 08:00:00',
            'updated_at' => '2026-12-04 08:00:00',
        ]);
        DB::table('agent_expenses')->insert([
            'delivery_policy_id' => 1,
            'value' => 400,
            'created_at' => '2026-12-04 12:00:00',
            'updated_at' => '2026-12-04 12:00:00',
        ]);

        $this->assertSame(1100.0, app(FleetReportService::class)->driverBalance($driver->id));

        DB::table('delivery_policies')->where('id', 1)->update(['is_settled' => 1]);
        $this->assertSame(0.0, app(FleetReportService::class)->driverBalance($driver->id));

        $row = app(FleetReportService::class)->carRow($car->fresh(), '2026-12-01', '2026-12-31');
        $this->assertSame(3000.0, $row['trip_amount']);
        $this->assertSame(400.0, $row['driver_expenses']);
    }

    public function test_manual_container_trip_is_not_added_on_top_of_policies(): void
    {
        $car = Car::create(['car_number' => '101', 'ownership' => 'company']);
        DB::table('delivery_policies')->insert([
            'car_id' => $car->id,
            'driver_id' => null,
            'date' => '2026-12-04',
            'cost' => 3000,
            'is_settled' => 0,
            'created_at' => '2026-12-04 08:00:00',
            'updated_at' => '2026-12-04 08:00:00',
        ]);
        \App\Models\FleetTrip::create([
            'car_id' => $car->id,
            'trip_date' => '2026-12-04',
            'kind' => 'container',
            'trip_amount' => 3000,
        ]);
        \App\Models\FleetTrip::create([
            'car_id' => $car->id,
            'trip_date' => '2026-12-06',
            'kind' => 'external_office',
            'trip_amount' => 500,
        ]);

        $row = app(FleetReportService::class)->carRow($car, '2026-12-01', '2026-12-31');
        $this->assertSame(3500.0, $row['trip_amount']);
    }
}
