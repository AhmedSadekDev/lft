<?php

namespace Tests\Feature;

use App\Exports\AgentAccountExport;
use App\Exports\VaultTransactionExport;
use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\MoneyTransferController;
use App\Http\Requests\Admin\MoneyTransferRequest;
use App\Models\Agent;
use App\Models\AgentExpense;
use App\Models\MoneyTransfer;
use App\Models\User;
use App\Models\Vault;
use App\Models\VaultTransaction;
use App\Services\AgentVaultReturnService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AgentVaultReturnAndCustodyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('wallet')->nullable();
            $t->string('total_wallet')->nullable();
            $t->string('device_token')->nullable();
            $t->timestamps();
        });
        Schema::create('banks', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('amount')->nullable();
            $t->timestamps();
        });
        Schema::create('vaults', function (Blueprint $t) {
            $t->id();
            $t->string('amount')->nullable();
            $t->timestamps();
        });
        Schema::create('vault_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('agient_id')->nullable();
            $t->unsignedBigInteger('bank_id')->nullable();
            $t->string('name')->nullable();
            $t->string('amount')->nullable();
            $t->boolean('type');
            $t->timestamps();
        });
        Schema::create('money_transfers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transferer_id')->nullable();
            $t->string('transferer_type')->nullable();
            $t->string('value')->nullable();
            $t->integer('type')->nullable();
            $t->unsignedBigInteger('transfered_id')->nullable();
            $t->string('transfered_type')->nullable();
            $t->unsignedBigInteger('delivery_policy_id')->nullable();
            $t->text('notes')->nullable();
            $t->string('image')->nullable();
            $t->date('date')->nullable();
            $t->string('address')->nullable();
            $t->timestamps();
        });
        Schema::create('agent_expenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('agent_id')->nullable();
            $t->unsignedBigInteger('booking_id')->nullable();
            $t->unsignedBigInteger('booking_container_id')->nullable();
            $t->unsignedBigInteger('booking_service_id')->nullable();
            $t->unsignedBigInteger('service_id')->nullable();
            $t->unsignedBigInteger('delivery_policy_id')->nullable();
            $t->string('value')->nullable();
            $t->integer('type_id')->nullable();
            $t->integer('admin_approval')->nullable();
            $t->integer('version')->default(1);
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamp('wallet_debited_at')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->string('image')->nullable();
            $t->timestamps();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->nullable();
        });
        Schema::create('booking_containers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->nullable();
        });
        Schema::create('delivery_policies', function (Blueprint $t) {
            $t->id();
            $t->boolean('is_settled')->default(false);
        });
        Schema::create('delivery_policy_containers', function (Blueprint $t) {
            $t->unsignedBigInteger('delivery_policy_id');
            $t->unsignedBigInteger('booking_container_id');
        });
        Schema::create('app_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('title')->nullable();
            $t->text('text')->nullable();
            $t->unsignedBigInteger('notificationable_id')->nullable();
            $t->string('notificationable_type')->nullable();
            $t->integer('type')->nullable();
            $t->unsignedBigInteger('booking_container_id')->nullable();
            $t->integer('type_id')->nullable();
            $t->boolean('is_read')->default(0);
            $t->timestamps();
        });

        DB::table('users')->insert(['id' => 1, 'name' => 'Admin']);
        DB::table('agents')->insert([
            'id' => 1,
            'name' => 'خالد غراب',
            'wallet' => '5000',
            'total_wallet' => '5000',
        ]);
        DB::table('vaults')->insert(['id' => 1, 'amount' => '100000']);
    }

    public function test_admin_custody_writes_agient_id_on_vault_transaction(): void
    {
        $this->actingAs(User::find(1), 'web');

        $request = MoneyTransferRequest::create('/financial_custody_agents', 'POST', [
            'value' => 10000,
            'agent_id' => 1,
        ]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        $response = (new MoneyTransferController())->store($request);

        $this->assertTrue($response->isRedirect());
        $this->assertSame(90000.0, (float) Vault::first()->amount);
        $this->assertSame(15000.0, (float) Agent::find(1)->wallet);

        $vt = VaultTransaction::first();
        $this->assertNotNull($vt);
        $this->assertSame(1, (int) $vt->agient_id);
        $this->assertStringContainsString('خالد غراب', (string) $vt->name);
        $this->assertSame('خالد غراب', $vt->agient?->name);

        $this->assertDatabaseHas('money_transfers', [
            'transfered_id' => 1,
            'transfered_type' => Agent::class,
            'type' => MoneyTransfer::fromDashboard,
            'value' => '10000',
        ]);
    }

    public function test_vault_return_stays_pending_until_approved(): void
    {
        $agent = Agent::find(1);
        $service = app(AgentVaultReturnService::class);

        $pending = $service->request($agent, 2000.0, 'إرجاع جزئي');

        $this->assertSame(MoneyTransfer::vaultReturnPending, (int) $pending->type);
        $this->assertSame(3000.0, (float) Agent::find(1)->wallet);
        $this->assertSame(100000.0, (float) Vault::first()->amount);
        $this->assertDatabaseCount('vault_transactions', 0);

        $service->approve($pending->id);

        $this->assertSame(102000.0, (float) Vault::first()->amount);
        $this->assertSame(3000.0, (float) Agent::find(1)->wallet);
        $this->assertSame(MoneyTransfer::vaultReturnApproved, (int) $pending->fresh()->type);
        $this->assertDatabaseHas('vault_transactions', [
            'agient_id' => 1,
            'amount' => '2000',
            'type' => 1,
        ]);
    }

    public function test_rejecting_vault_return_restores_agent_wallet(): void
    {
        $agent = Agent::find(1);
        $service = app(AgentVaultReturnService::class);
        $pending = $service->request($agent, 1500.0);

        $service->reject($pending->id);

        $this->assertSame(5000.0, (float) Agent::find(1)->wallet);
        $this->assertSame(100000.0, (float) Vault::first()->amount);
        $this->assertDatabaseCount('money_transfers', 0);
        $this->assertDatabaseCount('vault_transactions', 0);
    }

    public function test_agents_list_includes_pending_vault_returns_without_double_deducting_them(): void
    {
        $agent = Agent::find(1);
        app(AgentVaultReturnService::class)->request($agent, 2000.0);
        DB::table('agent_expenses')->insert([
            'agent_id' => 1,
            'value' => '500',
            'admin_approval' => 0,
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $viewData = app(AgentController::class)->index()->getData();

        $this->assertSame(3000.0, (float) Agent::find(1)->wallet);
        $this->assertSame(500.0, (float) $viewData['pendingExpensesByAgent'][1]);
        $this->assertSame(2000.0, (float) $viewData['pendingVaultReturnsByAgent'][1]);
        $this->assertSame(2500.0, (float) $viewData['underReviewByAgent'][1]);
    }

    public function test_agent_expenses_list_orders_chronologically_for_running_balance(): void
    {
        $approved = MoneyTransfer::create([
            'value' => 1000,
            'type' => MoneyTransfer::vaultReturnApproved,
            'transferer_type' => Agent::class,
            'transferer_id' => 1,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        $pending = MoneyTransfer::create([
            'value' => 2000,
            'type' => MoneyTransfer::vaultReturnPending,
            'transferer_type' => Agent::class,
            'transferer_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $view = app(ExpenseController::class)->agent_expenses(
            Request::create('/agent_expenses/1', 'GET', ['sort' => 'date']),
            Agent::findOrFail(1)
        );
        $rows = $view->getData()['allExpenses'];

        $this->assertSame([$approved->id, $pending->id], $rows->getCollection()->pluck('id')->all());
    }

    public function test_agent_expenses_default_view_shows_items_awaiting_review_first(): void
    {
        Schema::create('booking_services', fn (Blueprint $t) => $t->id());
        Schema::create('services', fn (Blueprint $t) => $t->id());
        Schema::create('images', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('imageable_id')->nullable();
            $t->string('imageable_type')->nullable();
            $t->string('image')->nullable();
            $t->timestamps();
        });

        $pending = MoneyTransfer::create([
            'value' => 2000,
            'type' => MoneyTransfer::vaultReturnPending,
            'transferer_type' => Agent::class,
            'transferer_id' => 1,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);
        $approved = MoneyTransfer::create([
            'value' => 1000,
            'type' => MoneyTransfer::vaultReturnApproved,
            'transferer_type' => Agent::class,
            'transferer_id' => 1,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);
        $awaitingId = DB::table('agent_expenses')->insertGetId([
            'agent_id' => 1,
            'value' => '300',
            'admin_approval' => 0,
            'version' => 1,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $data = app(ExpenseController::class)->agent_expenses(new Request(), Agent::findOrFail(1))->getData();
        $rows = $data['allExpenses']->getCollection();

        $this->assertSame('review', $data['sort']);
        $this->assertSame($pending->id, $rows[0]->id);
        $this->assertInstanceOf(\App\Models\MoneyTransfer::class, $rows[0]);
        $this->assertSame($awaitingId, $rows[1]->id);
        $this->assertInstanceOf(\App\Models\AgentExpense::class, $rows[1]);
        $this->assertSame($approved->id, $rows[2]->id);
    }

    public function test_agent_expenses_day_filter_shows_balance_before_that_day(): void
    {
        MoneyTransfer::create([
            'value' => 5000,
            'type' => MoneyTransfer::fromDashboard,
            'transferer_type' => User::class,
            'transferer_id' => 1,
            'transfered_type' => Agent::class,
            'transfered_id' => 1,
            'created_at' => '2026-12-22 09:00:00',
            'updated_at' => '2026-12-22 09:00:00',
        ]);
        MoneyTransfer::create([
            'value' => 1200,
            'type' => MoneyTransfer::fromDashboard,
            'transferer_type' => User::class,
            'transferer_id' => 1,
            'transfered_type' => Agent::class,
            'transfered_id' => 1,
            'created_at' => '2026-12-23 11:00:00',
            'updated_at' => '2026-12-23 11:00:00',
        ]);

        $view = app(ExpenseController::class)->agent_expenses(
            Request::create('/agent_expenses/1', 'GET', ['day' => '2026-12-23']),
            Agent::findOrFail(1)
        );
        $data = $view->getData();

        $this->assertSame('2026-12-23', $data['day']);
        $this->assertSame(5000.0, (float) $data['openingBalance']);
        $this->assertSame(6200.0, (float) $data['closingBalance']);
        $this->assertCount(1, $data['allExpenses']);
        $this->assertSame(1, $data['statementCount']);
    }

    public function test_agent_expenses_paginates_in_the_controller_and_keeps_running_balances(): void
    {
        $created = [];
        for ($i = 1; $i <= 12; $i++) {
            $created[] = MoneyTransfer::create([
                'value' => 100 * $i,
                'type' => MoneyTransfer::fromDashboard,
                'transferer_type' => User::class,
                'transferer_id' => 1,
                'transfered_type' => Agent::class,
                'transfered_id' => 1,
                'created_at' => sprintf('2026-12-%02d 10:00:00', $i),
                'updated_at' => sprintf('2026-12-%02d 10:00:00', $i),
            ]);
        }

        $agent = Agent::findOrFail(1);
        $full = app(\App\Services\AgentCustodyStatementService::class)->build($agent);

        $pageOne = app(ExpenseController::class)->agent_expenses(
            Request::create('/agent_expenses/1', 'GET', ['per_page' => 10, 'page' => 1]),
            $agent
        )->getData()['allExpenses'];

        $pageTwoView = app(ExpenseController::class)->agent_expenses(
            Request::create('/agent_expenses/1', 'GET', ['per_page' => 10, 'page' => 2]),
            $agent
        );
        $pageTwoData = $pageTwoView->getData();
        $pageTwo = $pageTwoData['allExpenses'];

        $this->assertSame(12, $pageOne->total());
        $this->assertCount(10, $pageOne);
        $this->assertCount(2, $pageTwo);
        $this->assertSame($created[10]->id, $pageTwo->getCollection()->first()->id);
        $this->assertSame(12, $pageTwoData['statementCount']);
        $this->assertSame(7800.0, (float) $pageTwoData['closingBalance']);

        $secondPageKey = 'transfer:' . $created[10]->id;
        $this->assertSame(
            (float) $full['balances_by_key'][$secondPageKey]['balance_before'],
            (float) $pageTwoData['balancesByKey'][$secondPageKey]['balance_before']
        );
        $this->assertSame(5500.0, (float) $pageTwoData['balancesByKey'][$secondPageKey]['balance_before']);
    }

    public function test_custody_statement_running_balance_after_approved_expense_only(): void
    {
        MoneyTransfer::create([
            'value' => 20000,
            'type' => MoneyTransfer::fromDashboard,
            'transferer_type' => User::class,
            'transferer_id' => 1,
            'transfered_type' => Agent::class,
            'transfered_id' => 1,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);

        $pendingExpense = AgentExpense::create([
            'agent_id' => 1,
            'value' => 15000,
            'admin_approval' => 0,
            'version' => 1,
            'created_at' => '2026-01-02 10:00:00',
            'updated_at' => '2026-01-02 10:00:00',
        ]);

        MoneyTransfer::create([
            'value' => 2000,
            'type' => MoneyTransfer::fromDashboard,
            'transferer_type' => User::class,
            'transferer_id' => 1,
            'transfered_type' => Agent::class,
            'transfered_id' => 1,
            'created_at' => '2026-01-03 10:00:00',
            'updated_at' => '2026-01-03 10:00:00',
        ]);

        $beforeReview = app(\App\Services\AgentCustodyStatementService::class)->build(Agent::findOrFail(1));
        $this->assertSame(22000.0, $beforeReview['closing_balance']);
        $this->assertSame(0.0, $beforeReview['balances_by_key']['expense:' . $pendingExpense->id]['delta']);
        $this->assertSame(20000.0, $beforeReview['balances_by_key']['expense:' . $pendingExpense->id]['balance_after']);
        $this->assertSame(20000.0, $beforeReview['balances_by_key']['transfer:' . MoneyTransfer::where('value', 2000)->value('id')]['balance_before']);
        $this->assertSame(22000.0, $beforeReview['balances_by_key']['transfer:' . MoneyTransfer::where('value', 2000)->value('id')]['balance_after']);

        $pendingExpense->update([
            'admin_approval' => 1,
            'wallet_debited_at' => '2026-01-02 12:00:00',
            'reviewed_at' => '2026-01-02 12:00:00',
        ]);

        $afterReview = app(\App\Services\AgentCustodyStatementService::class)->build(Agent::findOrFail(1));
        $this->assertSame(7000.0, $afterReview['closing_balance']);
        $this->assertSame(-15000.0, $afterReview['balances_by_key']['expense:' . $pendingExpense->id]['delta']);
        $this->assertSame(5000.0, $afterReview['balances_by_key']['expense:' . $pendingExpense->id]['balance_after']);
        $this->assertSame(5000.0, $afterReview['balances_by_key']['transfer:' . MoneyTransfer::where('value', 2000)->value('id')]['balance_before']);
        $this->assertSame(7000.0, $afterReview['balances_by_key']['transfer:' . MoneyTransfer::where('value', 2000)->value('id')]['balance_after']);
    }

    public function test_agent_and_vault_excel_exports_build_rows(): void
    {
        VaultTransaction::create([
            'agient_id' => 1,
            'name' => 'صرف عهدة للمندوب: خالد غراب',
            'amount' => 10000,
            'type' => 0,
        ]);
        MoneyTransfer::create([
            'value' => 10000,
            'type' => MoneyTransfer::fromDashboard,
            'transferer_type' => User::class,
            'transferer_id' => 1,
            'transfered_type' => Agent::class,
            'transfered_id' => 1,
        ]);

        $agentRows = (new AgentAccountExport(Agent::find(1)))->collection();
        $this->assertGreaterThanOrEqual(2, $agentRows->count());
        $this->assertSame('عهدة واردة', $agentRows->first()['kind']);
        $this->assertSame('رصيد ختامي', $agentRows->last()['kind']);
        $this->assertSame(10000.0, (float) $agentRows->first()['balance_after']);
        $this->assertSame(10000.0, (float) $agentRows->last()['balance_after']);

        VaultTransaction::create([
            'agient_id' => 1,
            'name' => 'تحويل الي الخزنه: خالد غراب',
            'amount' => 2000,
            'type' => 1,
        ]);

        $vaultRows = (new VaultTransactionExport(null, Request::create('/')))->collection();
        $this->assertCount(2, $vaultRows);
        $this->assertTrue($vaultRows->contains(fn ($row) => $row['agent'] === 'خالد غراب'));
    }
}
