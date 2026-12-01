<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_customer_referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')
                ->unique()
                ->constrained('loyalty_customers')
                ->cascadeOnDelete();
            $table->string('referral_number', 100)->unique();
            $table->boolean('is_used')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_customer_referral_codes');
    }
};
