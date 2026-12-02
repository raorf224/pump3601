<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fuel_used')) {
            return;
        }

        Schema::create('fuel_used', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')
                ->constrained('loyalty_customers')
                ->cascadeOnDelete();
            $table->integer('product_id');
            $table->decimal('liters_consumed', 12, 2);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_used');
    }
};
