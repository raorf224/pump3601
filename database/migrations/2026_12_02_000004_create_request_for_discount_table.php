<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('request_for_discount')) {
            return;
        }

        Schema::create('request_for_discount', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('fuel_discount_id');
            $table->foreign('fuel_discount_id')
                ->references('id')
                ->on('fuel_discount')
                ->cascadeOnDelete();
            $table->foreignId('customer_id')
                ->constrained('loyalty_customers')
                ->cascadeOnDelete();
            $table->boolean('is_expire')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('expired_at')->nullable();
            $table->dateTime('expires_at');
            $table->index(
                ['customer_id', 'fuel_discount_id', 'is_expire', 'expires_at'],
                'request_for_discount_customer_active_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_for_discount');
    }
};
