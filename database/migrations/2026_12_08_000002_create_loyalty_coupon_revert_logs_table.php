<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_coupon_revert_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usage_log_id');
            $table->unsignedInteger('document_id')->unique();
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('station_id');
            $table->string('previous_payment_status')->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('inventory_changes');
            $table->timestamp('reverted_at');
            $table->timestamps();
            $table->index(['customer_id', 'coupon_id']);
            $table->index(['station_id', 'reverted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_coupon_revert_logs');
    }
};
