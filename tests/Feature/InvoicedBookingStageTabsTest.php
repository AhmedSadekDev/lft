<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\ContainerStageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InvoicedBookingStageTabsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Isolated schema: never migrate, truncate, or connect to the project's real database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'workflows.effective_from' => null]);
        DB::purge('sqlite');
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id');
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->string('type_of_action')->nullable();
            $t->timestamps();
        });
        Schema::create('booking_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id');
            $t->integer('status')->default(0);
            $t->boolean('is_in_loading')->default(false);
            $t->timestamp('moved_to_loading_at')->nullable();
            foreach (ContainerStageService::NAMES as $name) {
                $t->boolean('superagent_'.$name.'_approved')->default(false);
                $t->timestamp($name.'_completed_at')->nullable();
                $t->timestamp($name.'_approved_at')->nullable();
            }
            $t->timestamps();
        });
        Schema::create('booking_container_agents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_container_id');
            $t->integer('stage_type')->nullable();
            $t->integer('booking_container_status')->nullable();
            $t->boolean('is_in_loading')->default(false);
            $t->timestamp('moved_to_loading_at')->nullable();
            foreach (ContainerStageService::NAMES as $name) {
                $t->boolean('superagent_'.$name.'_approved')->default(false);
                $t->timestamp($name.'_completed_at')->nullable();
                $t->timestamp($name.'_approved_at')->nullable();
            }
            $t->timestamps();
        });
        Schema::create('daily_booking_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_container_id');
            $t->integer('booking_container_status');
            $t->boolean('is_in_loading')->default(false);
            $t->timestamp('moved_to_loading_at')->nullable();
            foreach (ContainerStageService::NAMES as $name) {
                $t->boolean('superagent_'.$name.'_approved')->default(false);
            }
            $t->timestamps();
        });
    }

    private function booking(?string $type, array $container, bool $invoiced = false): int
    {
        $id = DB::table('bookings')->insertGetId(['type_of_action' => $type, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('booking_containers')->insert($container + ['booking_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        if ($invoiced) {
            DB::table('invoices')->insert(['booking_id' => $id]);
        }

        return $id;
    }

    private function tab(string $stage): array
    {
        return Booking::query()->filterStage($stage)->orderBy('id')->pluck('id')->all();
    }

    public function test_invoiced_and_clearance_bookings_leave_the_operational_tabs(): void
    {
        $open = $this->booking('0', ['status' => 0]);
        $invoiced = $this->booking('0', ['status' => 0], true);
        $clearance = $this->booking('2', ['status' => 0]);
        $invoicedClearance = $this->booking('2', ['status' => 0], true);
        $loading = $this->booking('0', ['status' => 1, 'superagent_specification_approved' => 1, 'is_in_loading' => 1]);
        $invoicedLoading = $this->booking('0', ['status' => 1, 'superagent_specification_approved' => 1, 'is_in_loading' => 1], true);

        $this->assertSame([$open], $this->tab('assigned'));
        $this->assertSame([$loading], $this->tab('loading'));
        $this->assertSame(
            [$invoiced, $clearance, $invoicedClearance, $invoicedLoading],
            $this->tab('invoiced')
        );
    }

    public function test_dashboard_can_close_stages_of_an_invoiced_booking_but_the_app_cannot(): void
    {
        $bookingId = $this->booking('0', ['status' => 0], true);
        $containerId = DB::table('booking_containers')->where('booking_id', $bookingId)->value('id');
        $service = app(ContainerStageService::class);

        try {
            $service->approve($containerId, 0, 5);
            $this->fail('The app must not approve stages of an invoiced booking.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertTrue($service->approve($containerId, 0, null, true));
        $this->assertSame(1, (int) DB::table('booking_containers')->where('id', $containerId)->value('superagent_specification_approved'));
    }
}
