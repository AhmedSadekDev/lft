<?php

namespace App\Services;

use App\Models\Bank;
use App\Support\BankSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The legacy row is kept because its id carries the history (movements, payments,
 * booking services). The duplicate account's references and balance move onto it,
 * it takes the account details, and the duplicate row is removed.
 */
class BankAccountMergeService
{
    private const REFERENCES = [
        ['bank_trnsactions', 'bank_id'],
        ['bank_trnsactions', 'trans_bank_id'],
        ['invoice_payments', 'bank_id'],
        ['booking_services', 'bank_id'],
        ['vault_transactions', 'bank_id'],
        ['usd_vault_transactions', 'bank_id'],
    ];

    public function merge(int $keepId, int $duplicateId): Bank
    {
        if (! BankSchema::ready()) {
            throw ValidationException::withMessages(['account' => 'طبّق ملف حسابات البنوك أولاً']);
        }
        if ($keepId === $duplicateId) {
            throw ValidationException::withMessages(['account' => 'اختر حساباً مختلفاً']);
        }

        return DB::transaction(function () use ($keepId, $duplicateId) {
            $keep = Bank::query()->lockForUpdate()->findOrFail($keepId);
            $duplicate = Bank::query()->lockForUpdate()->findOrFail($duplicateId);

            if (! $duplicate->institution_id || ! $duplicate->account_number) {
                throw ValidationException::withMessages(['account' => 'الحساب المختار ليس له بنك ورقم حساب']);
            }
            if ($keep->account_number && $keep->account_number !== $duplicate->account_number) {
                throw ValidationException::withMessages(['account' => 'الحساب القديم مربوط بالفعل برقم حساب آخر']);
            }

            $hasUsd = Schema::hasColumn('banks', 'amount_usd');
            $keepEgp = round((float) $keep->amount, 2);
            $keepUsd = $hasUsd ? round((float) ($keep->amount_usd ?? 0), 2) : 0.0;

            if ($duplicate->currency === 'USD' && abs($keepEgp) > 0.009) {
                throw ValidationException::withMessages(['account' => 'الحساب القديم عليه رصيد بالجنيه ولا يمكن دمجه في حساب دولار']);
            }
            if ($duplicate->currency === 'EGP' && abs($keepUsd) > 0.009) {
                throw ValidationException::withMessages(['account' => 'الحساب القديم عليه رصيد بالدولار ولا يمكن دمجه في حساب جنيه']);
            }

            foreach (self::REFERENCES as [$table, $column]) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                    DB::table($table)->where($column, $duplicate->id)->update([$column => $keep->id]);
                }
            }

            $keep->amount = round($keepEgp + (float) $duplicate->amount, 2);
            if ($hasUsd) {
                $keep->amount_usd = round($keepUsd + (float) ($duplicate->amount_usd ?? 0), 2);
            }

            $details = [
                'institution_id' => $duplicate->institution_id,
                'account_holder' => $duplicate->account_holder,
                'account_number' => $duplicate->account_number,
                'iban' => $duplicate->iban ?: $keep->iban,
                'currency' => $duplicate->currency,
            ];

            $duplicate->delete();

            $keep->fill($details);
            $keep->load('institution');
            $keep->refreshStoredName();
            $keep->save();

            return $keep;
        });
    }
}
