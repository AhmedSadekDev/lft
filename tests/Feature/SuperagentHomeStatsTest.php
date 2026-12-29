<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Superagent\HomeController;
use App\Services\ContainerStageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SuperagentHomeStatsTest extends TestCase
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
            foreach (ContainerStageService::NAMES as $name) {
                $t->boolean('superagent_'.$name.'_approved')->default(false);
                $t->timestamp($name.'_completed_at')->nullable();
            }
            $t->timestamps();
        });
        Schema::create('booking_container_agents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_container_id');
            $t->integer('stage_type')->nullable();
            foreach (ContainerStageService::NAMES as $name) {
                $t->boolean('superagent_'.$name.'_approved')->default(false);
            }
            $t->timestamps();
        });
    }

    private function container(array $values, string $type = '0', bool $invoiced = false): int
    {
        $created = now()->subDays(3);
        $bookingId = DB::table('bookings')->insertGetId(['type_of_action' => $type, 'created_at' => $created, 'updated_at' => $created]);
        if ($invoiced) {
            DB::table('invoices')->insert(['booking_id' => $bookingId]);
        }

        return DB::table('booking_containers')->insertGetId($values + ['booking_id' => $bookingId, 'created_at' => $created, 'updated_at' => $created]);
    }

    private function assign(int $containerId, array $values): void
    {
        DB::table('booking_container_agents')->insert($values + ['booking_container_id' => $containerId]);
    }

    private function stats(int $stage): array
    {
        $method = new \ReflectionMethod(HomeController::class, 'stageStats');
        $method->setAccessible(true);

        return $method->invoke(app(HomeController::class), $stage);
    }

    public function test_empty_stage_returns_zeros(): void
    {
        $this->assertSame(['daily' => 0, 'assigned' => 0, 'finished' => 0, 'completed' => 0, 'percent' => 0], $this->stats(0));
    }

    public function test_cards_count_the_containers_of_each_stage_list(): void
    {
        $spec = $this->container(['status' => 0]);
        $this->assign($spec, ['stage_type' => 0]);
        $this->assign($spec, ['stage_type' => 0]);
        $specDone = $this->container(['status' => 1, 'specification_completed_at' => now()]);
        $this->assign($specDone, ['stage_type' => null]);
        $this->container(['status' => 0], '1');
        $this->container(['status' => 0], '2');
        $this->container(['status' => 0], '0', true);

        $loading = ['status' => 1, 'superagent_specification_approved' => 1, 'is_in_loading' => 1];
        $load = $this->container($loading);
        $this->assign($load, ['stage_type' => 0]);
        $loadDone = $this->container(['status' => 2, 'loading_completed_at' => now()] + $loading);
        $this->assign($loadDone, ['stage_type' => 1]);
        $this->container(['is_in_loading' => 0] + $loading);
        $this->container($loading, '1');

        $unload = $this->container(['status' => 3, 'superagent_specification_approved' => 1, 'superagent_loading_approved' => 1, 'is_in_loading' => 1]);
        $this->assign($unload, ['stage_type' => 2]);
        $this->container(['status' => 3, 'superagent_specification_approved' => 1, 'superagent_loading_approved' => 1, 'superagent_unloading_approved' => 1]);

        $this->assertSame(['daily' => 3, 'assigned' => 2, 'finished' => 1, 'completed' => 1, 'percent' => 33], $this->stats(0));
        $this->assertSame(['daily' => 2, 'assigned' => 1, 'finished' => 1, 'completed' => 1, 'percent' => 50], $this->stats(1));
        $this->assertSame(['daily' => 1, 'assigned' => 1, 'finished' => 1, 'completed' => 1, 'percent' => 100], $this->stats(2));
    }
}
