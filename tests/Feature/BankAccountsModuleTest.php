<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\BankController;
use App\Models\Bank;
use App\Models\BankInstitution;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BankAccountsModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('bank_institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('swift_code')->nullable();
            $table->timestamps();
        });
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->string('name')->nullable();
            $table->string('account_holder')->nullable();
            $table->string('account_number')->nullable();
            $table->string('iban')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('amount')->nullable();
            $table->decimal('amount_usd', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('bank_trnsactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_id');
            $table->unsignedBigInteger('trans_bank_id')->nullable();
            $table->string('amount')->nullable();
            $table->integer('type')->nullable();
            $table->timestamps();
        });
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });
        Schema::create('vault_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_id')->nullable();
            $table->string('amount')->nullable();
            $table->timestamps();
        });

        DB::table('banks')->insert([
            'id' => 1,
            'name' => 'CIB قديم',
            'amount' => '1500',
        ]);
    }

    public function test_merge_keeps_the_legacy_bank_with_its_history_and_adds_the_new_account(): void
    {
        $institution = BankInstitution::create(['name' => 'CIB', 'swift_code' => 'CIBEEGCX']);
        DB::table('banks')->insert([
            'id' => 2,
            'institution_id' => $institution->id,
            'name' => 'CIB — ليدر فور ترانس — جنيه — 100021627229',
            'account_holder' => 'ليدر فور ترانس',
            'account_number' => '100021627229',
            'iban' => 'EG310010003500000100021627229',
            'currency' => 'EGP',
            'amount' => '200',
        ]);
        DB::table('banks')->insert(['id' => 3, 'name' => 'QNB قديم', 'amount' => '50']);

        DB::table('bank_trnsactions')->insert([
            ['id' => 10, 'bank_id' => 1, 'trans_bank_id' => null, 'amount' => '1500', 'type' => 1],
            ['id' => 11, 'bank_id' => 2, 'trans_bank_id' => null, 'amount' => '200', 'type' => 1],
            ['id' => 12, 'bank_id' => 3, 'trans_bank_id' => 2, 'amount' => '10', 'type' => 2],
        ]);
        DB::table('invoice_payments')->insert(['id' => 20, 'bank_id' => 2, 'value' => '200']);
        DB::table('vault_transactions')->insert(['id' => 30, 'bank_id' => 2, 'amount' => '5']);

        $merged = app(\App\Services\BankAccountMergeService::class)->merge(1, 2);

        $this->assertSame(1, $merged->id);
        $this->assertNull(Bank::find(2));
        $this->assertSame(1700.0, (float) $merged->amount);
        $this->assertSame($institution->id, (int) $merged->institution_id);
        $this->assertSame('100021627229', $merged->account_number);
        $this->assertSame('EG310010003500000100021627229', $merged->iban);
        $this->assertSame('EGP', $merged->currency);
        $this->assertSame('CIB — ليدر فور ترانس — جنيه — 100021627229', $merged->name);

        $this->assertSame([1, 1, 3], DB::table('bank_trnsactions')->orderBy('id')->pluck('bank_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(1, (int) DB::table('bank_trnsactions')->where('id', 12)->value('trans_bank_id'));
        $this->assertSame(1, (int) DB::table('invoice_payments')->where('id', 20)->value('bank_id'));
        $this->assertSame(1, (int) DB::table('vault_transactions')->where('id', 30)->value('bank_id'));
    }

    public function test_merge_refuses_a_legacy_pound_balance_into_a_dollar_account(): void
    {
        $institution = BankInstitution::create(['name' => 'CIB']);
        DB::table('banks')->insert([
            'id' => 2,
            'institution_id' => $institution->id,
            'name' => 'CIB — ليدر فور ترانس — دولار — 100021627202',
            'account_holder' => 'ليدر فور ترانس',
            'account_number' => '100021627202',
            'currency' => 'USD',
            'amount' => '0',
        ]);

        try {
            app(\App\Services\BankAccountMergeService::class)->merge(1, 2);
            $this->fail('Merge should be refused');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertNotNull(Bank::find(2));
            $this->assertSame(1500.0, (float) Bank::find(1)->amount);
            $this->assertNull(Bank::find(1)->institution_id);
        }
    }

    public function test_existing_bank_keeps_its_balance_and_new_accounts_are_separate_transfer_targets(): void
    {
        $institution = BankInstitution::create([
            'name' => 'CIB',
            'swift_code' => 'CIBEEGCX',
        ]);

        $request = Request::create('/banks', 'POST', [
            'institution_id' => $institution->id,
            'account_holder' => 'ليدر للنقل',
            'account_number' => '100065194494',
            'iban' => '',
            'currency' => 'EGP',
            'amount' => 0,
        ]);
        $request->setLaravelSession(app('session.store'));

        app(BankController::class)->store($request);

        $legacy = Bank::findOrFail(1);
        $account = Bank::where('account_number', '100065194494')->firstOrFail();

        $this->assertSame(1500.0, (float) $legacy->amount);
        $this->assertNull($legacy->institution_id);
        $this->assertSame('CIB — ليدر للنقل — جنيه — 100065194494', $account->name);
        $this->assertSame(0.0, (float) $account->amount);
        $this->assertNotSame($legacy->id, $account->id);

        $egpIds = Bank::query()->forTransfers('EGP')->pluck('id')->all();
        $usdIds = Bank::query()->forTransfers('USD')->pluck('id')->all();

        $this->assertContains($legacy->id, $egpIds);
        $this->assertContains($account->id, $egpIds);
        $this->assertContains($legacy->id, $usdIds);
        $this->assertNotContains($account->id, $usdIds);
    }

    public function test_usd_account_keeps_its_own_dollar_balance(): void
    {
        $institution = BankInstitution::create(['name' => 'QNB', 'swift_code' => 'QNBAEGCXXXX']);

        $request = Request::create('/banks', 'POST', [
            'institution_id' => $institution->id,
            'account_holder' => 'ليدر فور ترانس',
            'account_number' => '00206-20310134112-52',
            'currency' => 'USD',
            'amount' => 25,
        ]);

        app(BankController::class)->store($request);

        $account = Bank::where('account_number', '00206-20310134112-52')->firstOrFail();

        $this->assertSame('USD', $account->currency);
        $this->assertSame(25.0, (float) $account->amount_usd);
        $this->assertSame(0.0, (float) $account->amount);
        $this->assertSame(25.0, $account->ledgerBalance());
        $this->assertContains($account->id, Bank::query()->forTransfers('USD')->pluck('id')->all());
        $this->assertNotContains($account->id, Bank::query()->forTransfers('EGP')->pluck('id')->all());
    }
}
