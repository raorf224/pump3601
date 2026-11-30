<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('loyalty_customers', 'company')) {
            Schema::table('loyalty_customers', function (Blueprint $table) {
                $table->string('company', 45)->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('loyalty_customers', 'company')) {
            Schema::table('loyalty_customers', function (Blueprint $table) {
                $table->dropColumn('company');
            });
        }
    }
};
