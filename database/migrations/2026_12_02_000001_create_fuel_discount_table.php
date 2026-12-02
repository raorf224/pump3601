<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fuel_discount')) {
            return;
        }

        Schema::create('fuel_discount', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('discountqty', 12, 2);
            $table->decimal('discount_rate_per_liter', 12, 2);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_discount');
    }
};
