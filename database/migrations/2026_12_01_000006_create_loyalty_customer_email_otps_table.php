<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_customer_email_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191)->index();
            $table->char('otp', 4);
            $table->boolean('is_used')->default(false);
            $table->boolean('is_expired')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_customer_email_otps');
    }
};
