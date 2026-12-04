<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('request_for_discount') && !Schema::hasColumn('request_for_discount', 'redeemed_at')) {
            Schema::table('request_for_discount', function (Blueprint $table) {
                $table->dateTime('redeemed_at')->nullable()->after('expires_at');
            });
        }

        if (Schema::hasTable('fuel_used') && !Schema::hasColumn('fuel_used', 'request_id')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->unsignedBigInteger('request_id')->nullable()->unique();
                $table->decimal('discount_rate_per_liter', 12, 2)->nullable();
                $table->decimal('discount_amount', 12, 2)->nullable();
                $table->foreign('request_id')
                    ->references('id')
                    ->on('request_for_discount')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fuel_used') && Schema::hasColumn('fuel_used', 'request_id')) {
            Schema::table('fuel_used', function (Blueprint $table) {
                $table->dropForeign(['request_id']);
                $table->dropUnique(['request_id']);
                $table->dropColumn([
                    'request_id',
                    'discount_rate_per_liter',
                    'discount_amount',
                ]);
            });
        }

        if (Schema::hasTable('request_for_discount') && Schema::hasColumn('request_for_discount', 'redeemed_at')) {
            Schema::table('request_for_discount', function (Blueprint $table) {
                $table->dropColumn('redeemed_at');
            });
        }
    }
};
