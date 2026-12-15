<?php

namespace Tests\Feature;

use App\Http\Controllers\ShiftReportController;
use App\Models\ShiftNozzleReading;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class ShiftReportInactiveTankTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('tanks', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id')->nullable();
            $table->string('name');
            $table->string('status');
        });
        Schema::create('tanks_dip', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('tank_id');
            $table->unsignedInteger('shift_id');
            $table->decimal('old_dip_liters', 12, 2)->nullable();
            $table->decimal('dip_in_liters', 12, 2)->nullable();
            $table->string('tanks_dip_image')->nullable();
            $table->dateTime('to_date')->nullable();
        });
        Schema::create('nozzles', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('tank_id')->nullable();
        });
        Schema::create('shift_nozzle_readings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('shift_id');
            $table->unsignedInteger('nozzle_id');
            $table->decimal('total_dispensed', 12, 2)->default(0);
        });
        Schema::create('oil_purchase', function (Blueprint $table) {
            $table->increments('id');
        });
        Schema::create('oil_recived_tanks', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('oil_purchase_id');
            $table->unsignedInteger('tanks_id');
            $table->unsignedInteger('shift_id');
            $table->decimal('recived_qty', 12, 2)->default(0);
        });

        DB::table('products')->insert(['id' => 1, 'name' => 'Petrol']);
        DB::table('tanks')->insert([
            ['id' => 1, 'station_id' => 9, 'product_id' => 1, 'name' => 'Old Tank', 'status' => 'inactive'],
            ['id' => 2, 'station_id' => 9, 'product_id' => 1, 'name' => 'Active Tank', 'status' => 'active'],
            ['id' => 3, 'station_id' => 9, 'product_id' => 1, 'name' => 'Unused Inactive Tank', 'status' => 'inactive'],
        ]);
        DB::table('tanks_dip')->insert([
            'tank_id' => 1,
            'shift_id' => 50,
            'old_dip_liters' => 1000,
            'dip_in_liters' => 800,
        ]);
        DB::table('nozzles')->insert(['id' => 101, 'tank_id' => 1]);
        DB::table('shift_nozzle_readings')->insert([
            'shift_id' => 50,
            'nozzle_id' => 101,
            'total_dispensed' => 200,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('oil_recived_tanks');
        Schema::dropIfExists('oil_purchase');
        Schema::dropIfExists('shift_nozzle_readings');
        Schema::dropIfExists('nozzles');
        Schema::dropIfExists('tanks_dip');
        Schema::dropIfExists('tanks');
        Schema::dropIfExists('products');

        parent::tearDown();
    }

    public function test_shift_report_includes_inactive_tanks_with_shift_records_only(): void
    {
        $nozzleReadings = ShiftNozzleReading::with('nozzle')
            ->where('shift_id', 50)
            ->get();
        $method = new ReflectionMethod(ShiftReportController::class, 'calculateTankGainLoss');
        $method->setAccessible(true);

        $calculations = $method->invoke(
            new ShiftReportController(),
            collect(),
            $nozzleReadings,
            collect(),
            9,
            '2026-12-15 06:00:00',
            50
        );

        $this->assertArrayHasKey(1, $calculations);
        $this->assertArrayHasKey(2, $calculations);
        $this->assertArrayNotHasKey(3, $calculations);
        $this->assertSame('Old Tank', $calculations[1]['tank_name']);
        $this->assertEquals(200, $calculations[1]['total_nozzle_sales']);
    }
}
