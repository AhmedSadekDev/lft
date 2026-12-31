<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\BookingContainer;
use App\Models\DeliveryPolicy;
use App\Models\MoneyTransfer;
use App\Services\DeliveryPolicyCreateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DashboardDeliveryPolicyCreateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        config(['workflows.effective_from' => null]);
        $this->createSchema();
        $this->seedBase();
    }

    public function test_dashboard_create_links_the_saved_container_number_and_debits_the_agent(): void
    {
        $policy = app(DeliveryPolicyCreateService::class)->create(
            BookingContainer::findOrFail(2688),
            $this->payload()
        );

        $container = $policy->booking_containers->first();
        $this->assertSame('ZCSU7769044', $container?->container_no);
        $this->assertSame(2688, $container?->id);
        $this->assertSame(7, (int) $policy->money_transfer->transferer_id);
        $this->assertSame(Agent::class, $policy->money_transfer->transferer_type);
        $this->assertEquals(4000, (float) $policy->money_transfer->value);
        $this->assertEquals(6400, (float) Agent::find(7)->wallet);
        $this->assertSame(1, DeliveryPolicy::count());
        $this->assertSame(1, MoneyTransfer::where('type', MoneyTransfer::deliveryPolicy)->count());
        $this->assertSame(1, MoneyTransfer::where('type', MoneyTransfer::officeCommission)->count());
        $this->assertSame(11, (int) $container->departure_id);
        $this->assertSame(12, (int) $container->loading_id);
        $this->assertSame(13, (int) $container->aging_id);
    }

    public function test_second_policy_on_the_same_container_is_rejected(): void
    {
        $service = app(DeliveryPolicyCreateService::class);
        $service->create(BookingContainer::findOrFail(2688), $this->payload());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('هذه الحاوية عليها بوليصة توصيل بالفعل.');
        $service->create(BookingContainer::findOrFail(2688), $this->payload());
    }

    public function test_insufficient_wallet_does_not_create_a_policy(): void
    {
        Agent::whereKey(7)->update(['wallet' => 100]);

        try {
            app(DeliveryPolicyCreateService::class)->create(
                BookingContainer::findOrFail(2688),
                $this->payload()
            );
            $this->fail('Expected wallet check to reject the policy.');
        } catch (RuntimeException $e) {
            $this->assertSame(__('main.you dont have enougth money'), $e->getMessage());
        }

        $this->assertSame(0, DeliveryPolicy::count());
        $this->assertSame(0, DB::table('delivery_policy_containers')->count());
        $this->assertEquals(100, (float) Agent::find(7)->wallet);
    }

    public function test_invoiced_booking_cannot_receive_a_policy(): void
    {
        DB::table('invoices')->insert(['id' => 1, 'booking_id' => 1702]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('لا يمكن إضافة بوليصة لطلب صدرت له فاتورة.');
        app(DeliveryPolicyCreateService::class)->create(
            BookingContainer::findOrFail(2688),
            $this->payload()
        );
    }

    private function payload(): array
    {
        return [
            'agent_id' => 7,
            'driver_id' => 3,
            'car_id' => 4,
            'value' => 4000,
            'office_commission' => 400,
            'departure_id' => 11,
            'loading_id' => 12,
            'aging_id' => 13,
            'date' => '2026-12-31',
        ];
    }

    private function createSchema(): void
    {
        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->decimal('wallet', 14, 2)->default(0);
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
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->string('booking_number')->nullable();
            $t->string('type_of_action')->nullable();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id');
            $t->timestamps();
        });
        Schema::create('booking_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id');
            $t->unsignedBigInteger('container_id')->nullable();
            $t->string('container_no')->nullable();
            $t->unsignedBigInteger('departure_id')->nullable();
            $t->unsignedBigInteger('loading_id')->nullable();
            $t->unsignedBigInteger('aging_id')->nullable();
            $t->decimal('price', 14, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('delivery_policies', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('car_id')->nullable();
            $t->unsignedBigInteger('driver_id')->nullable();
            $t->date('date')->nullable();
            $t->string('address')->nullable();
            $t->decimal('office_commission', 14, 2)->default(0);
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
            $t->string('transferer_type')->nullable();
            $t->unsignedBigInteger('transferer_id')->nullable();
            $t->string('transfered_type')->nullable();
            $t->unsignedBigInteger('transfered_id')->nullable();
            $t->unsignedBigInteger('delivery_policy_id')->nullable();
            $t->date('date')->nullable();
            $t->string('address')->nullable();
            $t->timestamps();
        });
        Schema::create('company_transportations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('container_id')->nullable();
            $t->unsignedBigInteger('departure_id')->nullable();
            $t->unsignedBigInteger('loading_id')->nullable();
            $t->unsignedBigInteger('aging_id')->nullable();
            $t->decimal('price', 14, 2)->nullable();
            $t->timestamps();
        });
        Schema::create('images', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('imageable_id')->nullable();
            $t->string('imageable_type')->nullable();
            $t->string('image')->nullable();
            $t->timestamps();
        });
        Schema::create('log_activities', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('attacher_id')->nullable();
            $t->string('attacher_type')->nullable();
            $t->unsignedBigInteger('log_id')->nullable();
            $t->string('log_type')->nullable();
            $t->integer('container_status')->default(0);
            $t->timestamps();
        });
    }

    private function seedBase(): void
    {
        DB::table('agents')->insert(['id' => 7, 'name' => 'مندوب', 'wallet' => 10000]);
        DB::table('drivers')->insert(['id' => 3, 'name' => 'سائق']);
        DB::table('cars')->insert(['id' => 4, 'car_number' => 'أ ب ج 123']);
        DB::table('cities_and_regions')->insert([
            ['id' => 11, 'title' => 'خروج', 'city' => 'دمياط', 'address' => 'الميناء'],
            ['id' => 12, 'title' => 'تحميل', 'city' => 'المنيا', 'address' => 'المصنع'],
            ['id' => 13, 'title' => 'تعتيق', 'city' => 'دمياط', 'address' => 'الميناء'],
        ]);
        DB::table('bookings')->insert([
            'id' => 1702,
            'booking_number' => 'ZIMUDMT80042621',
            'type_of_action' => '0',
            'company_id' => 1,
        ]);
        DB::table('booking_containers')->insert([
            'id' => 2688,
            'booking_id' => 1702,
            'container_id' => 1,
            'container_no' => 'ZCSU7769044',
            'price' => 0,
        ]);
    }
}
