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

        DB::table('banks')->insert([
            'id' => 1,
            'name' => 'CIB قديم',
            'amount' => '1500',
        ]);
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
