<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_customer_email_otps', function (Blueprint $table) {
            $table->string('purpose', 32)->default('email_verification')->after('otp')->index();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_customer_email_otps', function (Blueprint $table) {
            $table->dropIndex(['purpose']);
            $table->dropColumn('purpose');
        });
    }
};
