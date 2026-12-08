<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fuel_used') && !Schema::hasColumn('fuel_used', 'station_id')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->unsignedInteger('station_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fuel_used') && Schema::hasColumn('fuel_used', 'station_id')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->dropIndex(['station_id']);
                $table->dropColumn('station_id');
            });
        }
    }
};
