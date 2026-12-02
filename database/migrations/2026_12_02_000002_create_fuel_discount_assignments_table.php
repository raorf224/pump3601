<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fuel_discount_assignments')) {
            return;
        }

        Schema::create('fuel_discount_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')
                ->constrained('loyalty_customers')
                ->cascadeOnDelete();
            $table->unsignedInteger('fuel_discount_id');
            $table->foreign('fuel_discount_id')
                ->references('id')
                ->on('fuel_discount')
                ->cascadeOnDelete();
            $table->decimal('qty_assigned', 12, 2);
            $table->decimal('qty_used', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(
                ['customer_id', 'fuel_discount_id'],
                'fuel_discount_assignments_customer_discount_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_discount_assignments');
    }
};
