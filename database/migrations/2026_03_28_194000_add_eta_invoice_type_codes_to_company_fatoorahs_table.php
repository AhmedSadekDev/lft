<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_fatoorahs')) {
            return;
        }

        Schema::table('company_fatoorahs', function (Blueprint $table) {
            if (! Schema::hasColumn('company_fatoorahs', 'item_code_local_vat')) {
                $table->string('item_code_local_vat')->nullable()->after('itemCode');
            }
            if (! Schema::hasColumn('company_fatoorahs', 'item_code_export_no_vat')) {
                $table->string('item_code_export_no_vat')->nullable()->after('item_code_local_vat');
            }
            if (! Schema::hasColumn('company_fatoorahs', 'item_code_transit_no_vat')) {
                $table->string('item_code_transit_no_vat')->nullable()->after('item_code_export_no_vat');
            }
        });

        // Seed from legacy single itemCode until official type codes are filled in.
        if (Schema::hasColumn('company_fatoorahs', 'itemCode')) {
            DB::statement(
                'UPDATE company_fatoorahs
                 SET item_code_local_vat = COALESCE(item_code_local_vat, itemCode),
                     item_code_export_no_vat = COALESCE(item_code_export_no_vat, itemCode),
                     item_code_transit_no_vat = COALESCE(item_code_transit_no_vat, itemCode)'
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('company_fatoorahs')) {
            return;
        }

        Schema::table('company_fatoorahs', function (Blueprint $table) {
            foreach (['item_code_local_vat', 'item_code_export_no_vat', 'item_code_transit_no_vat'] as $column) {
                if (Schema::hasColumn('company_fatoorahs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
