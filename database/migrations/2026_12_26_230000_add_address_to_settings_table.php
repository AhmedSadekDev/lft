<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('settings') || Schema::hasColumn('settings', 'address')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table) {
            $table->text('address')->nullable()->after('email');
        });
    }

    public function down()
    {
        if (!Schema::hasTable('settings') || !Schema::hasColumn('settings', 'address')) {
            return;
        }

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
