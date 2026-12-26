<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

class BankSchema
{
    public static function ready(): bool
    {
        return Schema::hasTable('bank_institutions')
            && Schema::hasColumn('banks', 'institution_id')
            && Schema::hasColumn('banks', 'account_holder')
            && Schema::hasColumn('banks', 'account_number')
            && Schema::hasColumn('banks', 'iban')
            && Schema::hasColumn('banks', 'currency');
    }
}
