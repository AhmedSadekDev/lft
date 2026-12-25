<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

class FleetSchema
{
    public static function carsReady(): bool
    {
        return Schema::hasColumn('cars', 'ownership');
    }

    public static function ready(): bool
    {
        return self::carsReady()
            && Schema::hasTable('fleet_stock_batches')
            && Schema::hasTable('fleet_stock_issues')
            && Schema::hasTable('fleet_maintenances')
            && Schema::hasTable('fleet_trips')
            && Schema::hasTable('fleet_driver_entries');
    }
}
