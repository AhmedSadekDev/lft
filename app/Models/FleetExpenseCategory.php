<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class FleetExpenseCategory extends Model
{
    protected $guarded = [];

    public static function ready(): bool
    {
        return Schema::hasTable('fleet_expense_categories');
    }
}
