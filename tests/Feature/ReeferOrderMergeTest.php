<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReeferTripController;
use App\Models\Booking;
use App\Models\BookingContainer;
use App\Models\Car;
use App\Models\DeliveryPolicy;
use App\Models\Driver;
use App\Models\MoneyTransfer;
use App\Services\ReeferOrderService;
use App\Services\ReeferTripTrackingService;
use App\Services\ShipmentWorkflow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Reefers are normal bookings (type 4); the sheet fields live in booking_container_reefer_details
 * and the timeline is the same reefer_trip_legs data the agent app writes.
 */
class ReeferOrderMergeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        config(['workflows.effective_from' => null]);
        $this->resetTableCache();
        $this->createSchema();
        $this->seedBase();
    }

    protected function tearDown(): void
    {
        $this->resetTableCache();
        parent::tearDown();
    }

    private function resetTableCache(): void
    {
        $ref = new \ReflectionProperty(ReeferOrderService::class, 'detailsTableReady');
        $ref->setAccessible(true);
        $ref->setValue(null, null);
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('cars', function (Blueprint $t) {
            $t->id();
            $t->string('car_number')->nullable();
            $t->timestamps();
        });
        Schema::create('cities_and_regions', function (Blueprint $t) {
            $t->id();
            $t->string('title')->nullable();
            $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->string('booking_number')->nullable();
            $t->string('public_code')->nullable();
            $t->string('type_of_action')->nullable();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->timestamps();
        });
        Schema::create('booking_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id');
            $t->string('container_no')->nullable();
            $t->unsignedBigInteger('loading_id')->nullable();
            $t->timestamps();
        });
        Schema::create('delivery_policies', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('car_id')->nullable();
            $t->unsignedBigInteger('driver_id')->nullable();
            $t->decimal('custody_usd', 14, 2)->nullable();
            $t->boolean('is_settled')->default(0);
            $t->timestamps();
        });
        Schema::create('delivery_policy_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delivery_policy_id');
            $t->unsignedBigInteger('booking_container_id');
            $t->timestamps();
        });
        Schema::create('money_transfers', function (Blueprint $t) {
            $t->id();
            $t->decimal('value', 14, 2)->default(0);
            $t->integer('type')->default(3);
            $t->unsignedBigInteger('delivery_policy_id')->nullable();
            $t->timestamps();
        });
        Schema::create('reefer_trip_legs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delivery_policy_id');
            $t->unsignedBigInteger('booking_container_id')->nullable();
            $t->unsignedTinyInteger('stage');
            $t->dateTime('occurred_at')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('recorded_by_agent_id')->nullable();
            $t->timestamps();
            $t->unique(['delivery_policy_id', 'stage']);
        });
        Schema::create('images', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('imageable_id')->nullable();
            $t->string('imageable_type')->nullable();
            $t->string('image')->nullable();
            $t->timestamps();
        });
        Schema::create('booking_container_reefer_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_container_id')->unique();
            foreach (['permit_number', 'destination_country', 'foreign_trailer', 'trailer_number', 'driver_passport',
                'driver_phone', 'data_logger_1', 'data_logger_2', 'certificate_no', 'bol_number', 'departure_port',
                'disbursed_note'] as $col) {
                $t->string($col)->nullable();
            }
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    private function seedBase(): void
    {
        Driver::create(['id' => 1, 'name' => 'Driver One']);
        Car::create(['id' => 1, 'car_number' => 'ABC-123']);

        Booking::create(['id' => 1, 'booking_number' => 'RF-001', 'type_of_action' => (string) ShipmentWorkflow::REEFER]);
        Booking::create(['id' => 2, 'booking_number' => 'EX-001', 'type_of_action' => (string) ShipmentWorkflow::EXPORT]);
        BookingContainer::create(['id' => 1, 'booking_id' => 1, 'container_no' => 'REEF001']);
        BookingContainer::create(['id' => 2, 'booking_id' => 2, 'container_no' => 'EXP001']);

        $policy = DeliveryPolicy::create(['id' => 1, 'car_id' => 1, 'driver_id' => 1, 'custody_usd' => 250.5]);
        DB::table('delivery_policy_containers')->insert(['delivery_policy_id' => 1, 'booking_container_id' => 1]);
        MoneyTransfer::create(['value' => 1000, 'type' => 3, 'delivery_policy_id' => $policy->id]);
    }

    public function test_summary_merges_sheet_fields_with_policy_and_timeline(): void
    {
        $service = app(ReeferOrderService::class);
        $container = BookingContainer::findOrFail(1);

        $service->saveDetails($container, ['permit_number' => ' P-77 ', 'foreign_trailer' => 'TR-9', 'destination_country' => ''], 5);
        app(ReeferTripTrackingService::class)->upsertStageForOffice(DeliveryPolicy::find(1), 3, '2026-11-01 10:00:00', null);

        $info = $service->summary(BookingContainer::findOrFail(1));

        $this->assertSame('P-77', $info['permit_number']);
        $this->assertSame('TR-9', $info['foreign_trailer']);
        $this->assertNull($info['destination_country']);
        $this->assertSame('Driver One', $info['driver_name']);
        $this->assertSame('ABC-123', $info['car_number']);
        $this->assertSame(1000.0, $info['custody_egp']);
        $this->assertSame(250.5, $info['custody_usd']);
        $this->assertSame(3, $info['current_stage']['stage']);
    }

    public function test_save_details_updates_the_same_row(): void
    {
        $service = app(ReeferOrderService::class);
        $container = BookingContainer::findOrFail(1);

        $service->saveDetails($container, ['permit_number' => 'A']);
        $service->saveDetails($container, ['permit_number' => 'B', 'notes' => 'n']);

        $this->assertSame(1, DB::table('booking_container_reefer_details')->count());
        $this->assertSame('B', DB::table('booking_container_reefer_details')->value('permit_number'));
    }

    public function test_app_payload_never_contains_custody(): void
    {
        $payload = app(ReeferOrderService::class)->appPayload(BookingContainer::findOrFail(1));

        $this->assertArrayNotHasKey('custody_egp', $payload);
        $this->assertArrayNotHasKey('custody_usd', $payload);
        $this->assertArrayHasKey('permit_number', $payload);
        $this->assertSame('Driver One', $payload['driver_name']);
    }

    public function test_office_stage_is_stored_in_the_rows_the_app_reads(): void
    {
        $tracking = app(ReeferTripTrackingService::class);
        $policy = DeliveryPolicy::find(1);

        $tracking->upsertStageForOffice($policy, 1, '2026-11-01 08:00:00', 'at port');
        $tracking->upsertStageForOffice($policy, 11, null, 'general note');
        $tracking->upsertStageForOffice($policy, 1, '2026-11-02 09:30:00', 'updated');

        $timeline = collect($tracking->buildTimeline(DeliveryPolicy::find(1)))->keyBy('stage');

        $this->assertSame('2026-11-02 09:30:00', $timeline[1]['occurred_at']);
        $this->assertSame('updated', $timeline[1]['notes']);
        $this->assertNull($timeline[11]['occurred_at']);
        $this->assertSame('general note', $timeline[11]['notes']);
        $this->assertSame(2, DB::table('reefer_trip_legs')->where('delivery_policy_id', 1)->count());
    }

    public function test_office_stage_is_rejected_for_non_reefer_policy(): void
    {
        $other = DeliveryPolicy::create(['id' => 2, 'car_id' => 1, 'driver_id' => 1]);
        DB::table('delivery_policy_containers')->insert(['delivery_policy_id' => 2, 'booking_container_id' => 2]);

        $this->expectException(ValidationException::class);
        app(ReeferTripTrackingService::class)->upsertStageForOffice($other, 1, '2026-11-01 08:00:00', null);
    }

    public function test_everything_degrades_when_details_table_is_missing(): void
    {
        Schema::drop('booking_container_reefer_details');
        $this->resetTableCache();

        $service = app(ReeferOrderService::class);
        $info = $service->summary(BookingContainer::findOrFail(1));

        $this->assertNull($info['permit_number']);
        $this->assertSame('Driver One', $info['driver_name']);

        $this->expectException(ValidationException::class);
        $service->saveDetails(BookingContainer::findOrFail(1), ['permit_number' => 'X']);
    }

    public function test_dashboard_list_contains_only_reefer_bookings(): void
    {
        $view = app(ReeferTripController::class)->index(Request::create('/dashboard/reefer-trips'));
        $data = $view->getData();

        $ids = $data['containers']->getCollection()->pluck('id')->all();
        $this->assertSame([1], $ids);
        $this->assertSame('Driver One', $data['rows'][0]['info']['driver_name']);
    }

    public function test_dashboard_search_finds_reefer_by_permit_and_driver(): void
    {
        app(ReeferOrderService::class)->saveDetails(BookingContainer::findOrFail(1), ['permit_number' => 'PERMIT-42']);
        $controller = app(ReeferTripController::class);

        foreach (['PERMIT-42', 'Driver One', 'ABC-123', 'RF-001', 'REEF001'] as $term) {
            $data = $controller->index(Request::create('/dashboard/reefer-trips', 'GET', ['q' => $term]))->getData();
            $this->assertSame([1], $data['containers']->getCollection()->pluck('id')->all(), "search: {$term}");
        }

        $none = $controller->index(Request::create('/dashboard/reefer-trips', 'GET', ['q' => 'nothing-here']))->getData();
        $this->assertCount(0, $none['containers']->getCollection());
    }

    public function test_reefer_detail_page_is_not_available_for_other_workflows(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        app(ReeferTripController::class)->show(BookingContainer::findOrFail(2));
    }
}
