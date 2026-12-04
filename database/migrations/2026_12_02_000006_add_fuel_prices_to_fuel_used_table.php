<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fuel_used')) {
            return;
        }

        if (!Schema::hasColumn('fuel_used', 'fuel_price')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->string('fuel_price', 45)->nullable();
            });
        }

        if (!Schema::hasColumn('fuel_used', 'after_discount')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->string('after_discount', 45)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('fuel_used')) {
            return;
        }

        $columnsToDrop = [];
        foreach (['fuel_price', 'after_discount'] as $column) {
            if (Schema::hasColumn('fuel_used', $column)) {
                $columnsToDrop[] = $column;
            }
        }

        if ($columnsToDrop !== []) {
            Schema::table('fuel_used', function (Blueprint $table) use ($columnsToDrop) {
                $table->dropColumn($columnsToDrop);
            });
        }
    }
};
