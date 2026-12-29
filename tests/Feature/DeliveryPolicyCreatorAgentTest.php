<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\DeliveryPolicy;
use App\Models\Driver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeliveryPolicyCreatorAgentTest extends TestCase
{
    public function test_creator_agent_comes_from_the_custody_transfer(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('delivery_policies', function (Blueprint $t) {
            $t->id();
            $t->timestamps();
        });
        Schema::create('money_transfers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('delivery_policy_id');
            $t->integer('type');
            $t->string('transferer_type')->nullable();
            $t->unsignedBigInteger('transferer_id')->nullable();
            $t->decimal('value')->default(0);
            $t->timestamps();
        });

        DB::table('agents')->insert(['id' => 7, 'name' => 'خالد']);
        DB::table('delivery_policies')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        DB::table('money_transfers')->insert([
            ['delivery_policy_id' => 1, 'type' => 3, 'transferer_type' => Agent::class, 'transferer_id' => 7],
            ['delivery_policy_id' => 2, 'type' => 3, 'transferer_type' => Driver::class, 'transferer_id' => 7],
        ]);

        $policies = DeliveryPolicy::with('money_transfer.agent:id,name')->orderBy('id')->get();
        DB::enableQueryLog();

        $this->assertSame('خالد', $policies[0]->creatorAgent()?->name);
        $this->assertNull($policies[1]->creatorAgent());
        $this->assertNull($policies[2]->creatorAgent());
        $this->assertSame([], DB::getQueryLog());

        $found = DeliveryPolicy::whereHas('money_transfer', fn ($m) => $m->where('transferer_type', Agent::class)
            ->whereHas('agent', fn ($a) => $a->where('name', 'like', '%خالد%')))->pluck('id')->all();
        $this->assertSame([1], $found);
    }
}
