<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

class FleetSchema
{
    public static function carsReady(): bool
    {
        return Schema::hasColumn('cars', 'ownership')
            && Schema::hasColumn('cars', 'fleet_name')
            && Schema::hasColumn('cars', 'odometer');
    }

    public static function driversReady(): bool
    {
        return Schema::hasColumn('drivers', 'ownership');
    }

    public static function ready(): bool
    {
        return self::carsReady()
            && Schema::hasTable('fleet_stock_batches')
            && Schema::hasTable('fleet_stock_issues')
            && Schema::hasTable('fleet_maintenances')
            && Schema::hasTable('fleet_trips')
            && Schema::hasTable('fleet_driver_entries')
            && Schema::hasColumn('fleet_maintenances', 'driver_id')
            && Schema::hasColumn('fleet_maintenances', 'driver_entry_id')
            && Schema::hasColumn('fleet_driver_entries', 'source')
            && Schema::hasColumn('fleet_driver_entries', 'fleet_maintenance_id');
    }
}
