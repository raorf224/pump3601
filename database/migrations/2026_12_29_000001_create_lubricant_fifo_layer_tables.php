<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lubricant_layer', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id');
            $table->decimal('buying_price', 14, 2);
            $table->decimal('qty', 14, 2);
            $table->decimal('remaining_qty', 14, 2);
            $table->date('purchase_date')->index();
            $table->unsignedInteger('purchase_line_id')->nullable()->unique();
            $table->timestamps();

            $table->index(['station_id', 'product_id', 'remaining_qty']);
        });

        Schema::create('lubricant_sales_layer', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('lubricant_layer_id')->index();
            $table->unsignedInteger('lube_line_id')->index();
            $table->decimal('qty', 14, 2);
            $table->decimal('ammount', 14, 2);
            $table->timestamps();
        });

        if (Schema::hasTable('lube_inventory')) {
            foreach (DB::table('lube_inventory')->where('quantity', '>', 0)->orderBy('id')->get() as $inventory) {
                DB::table('lubricant_layer')->insert([
                    'station_id' => $inventory->station_id,
                    'product_id' => $inventory->product_id,
                    'buying_price' => $inventory->avg_buying_price,
                    'qty' => $inventory->quantity,
                    'remaining_qty' => $inventory->quantity,
                    'purchase_date' => $inventory->last_updated ?: now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lubricant_sales_layer');
        Schema::dropIfExists('lubricant_layer');
    }
};
