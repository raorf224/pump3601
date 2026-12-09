<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltySalesDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('fuel_used', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('station_id')->nullable();
            $table->decimal('liters_consumed', 12, 2);
            $table->string('fuel_price', 45)->nullable();
            $table->string('after_discount', 45)->nullable();
            $table->decimal('discount_amount', 12, 2)->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('lube_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('customer_id')->nullable();
            $table->string('doc_type');
            $table->date('date');
            $table->string('payment_status')->nullable();
        });
        Schema::create('lube_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id');
            $table->unsignedInteger('product_id');
            $table->decimal('line_amount', 14, 2)->nullable();
            $table->decimal('tax_amount', 14, 2)->nullable();
        });
        Schema::create('loyalty_coupon_usage_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id')->nullable();
            $table->decimal('original_amount', 14, 2)->nullable();
            $table->decimal('paid_amount', 14, 2)->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('lube_lines');
        Schema::dropIfExists('lube_documents');
        Schema::dropIfExists('fuel_used');
        Schema::dropIfExists('products');
        Schema::dropIfExists('loyalty_customers');
        Schema::dropIfExists('stations');

        parent::tearDown();
    }

    public function test_dashboard_returns_station_filtered_fuel_and_lube_totals_and_daily_trend(): void
    {
        DB::table('stations')->insert([
            ['id' => 42, 'name' => 'Station 42'],
            ['id' => 43, 'name' => 'Station 43'],
        ]);
        DB::table('loyalty_customers')->insert([
            ['id' => 1, 'name' => 'Fuel Customer'],
            ['id' => 2, 'name' => 'Lube Customer'],
        ]);
        DB::table('products')->insert([
            ['id' => 1, 'name' => 'Petrol'],
            ['id' => 2, 'name' => 'Lube Oil'],
            ['id' => 3, 'name' => 'Engine Oil'],
        ]);
        DB::table('fuel_used')->insert([
            [
                'customer_id' => 1,
                'product_id' => 1,
                'station_id' => 42,
                'liters_consumed' => 2,
                'fuel_price' => '100.00',
                'after_discount' => '95.00',
                'discount_amount' => 10,
                'created_at' => '2026-12-01 10:00:00',
            ],
            [
                'customer_id' => 1,
                'product_id' => 1,
                'station_id' => 43,
                'liters_consumed' => 5,
                'fuel_price' => '110.00',
                'after_discount' => '100.00',
                'discount_amount' => 50,
                'created_at' => '2026-12-01 11:00:00',
            ],
        ]);
        DB::table('lube_documents')->insert([
            [
                'id' => 1,
                'station_id' => 42,
                'customer_id' => 2,
                'doc_type' => 'sale',
                'date' => '2026-12-01',
                'payment_status' => 'not_paid',
            ],
            [
                'id' => 2,
                'station_id' => 42,
                'customer_id' => 2,
                'doc_type' => 'sale',
                'date' => '2026-12-02',
                'payment_status' => 'not_paid',
            ],
            [
                'id' => 3,
                'station_id' => 42,
                'customer_id' => 2,
                'doc_type' => 'purchase',
                'date' => '2026-12-01',
                'payment_status' => 'not_paid',
            ],
            [
                'id' => 4,
                'station_id' => 43,
                'customer_id' => 2,
                'doc_type' => 'sale',
                'date' => '2026-12-01',
                'payment_status' => 'not_paid',
            ],
            [
                'id' => 5,
                'station_id' => 42,
                'customer_id' => 2,
                'doc_type' => 'sale',
                'date' => '2026-12-02',
                'payment_status' => 'reverted',
            ],
        ]);
        DB::table('lube_lines')->insert([
            ['document_id' => 1, 'product_id' => 2, 'line_amount' => 100, 'tax_amount' => 0],
            ['document_id' => 2, 'product_id' => 3, 'line_amount' => 50, 'tax_amount' => 0],
            ['document_id' => 3, 'product_id' => 2, 'line_amount' => 700, 'tax_amount' => 0],
            ['document_id' => 4, 'product_id' => 3, 'line_amount' => 900, 'tax_amount' => 0],
            ['document_id' => 5, 'product_id' => 3, 'line_amount' => 1000, 'tax_amount' => 0],
        ]);
        DB::table('loyalty_coupon_usage_logs')->insert([
            'document_id' => 1,
            'original_amount' => 100,
            'paid_amount' => 80,
        ]);

        $response = $this->getJson('/api/loyalty/dashboard?station_id=42&from=2026-12-01&to=2026-12-02')
            ->assertOk()
            ->assertJsonPath('station_id', 42)
            ->assertJsonPath('filters.from', '2026-12-01')
            ->assertJsonPath('filters.to', '2026-12-02')
            ->assertJsonPath('summary.fuel_sales_count', 1)
            ->assertJsonPath('summary.lube_sales_count', 2)
            ->assertJsonPath('summary.total_sales_count', 3)
            ->assertJsonPath('summary.total_unique_customers', 2)
            ->assertJsonPath('summary.fuel_after_discount_total', 190)
            ->assertJsonPath('summary.lube_after_discount_total', 130)
            ->assertJsonPath('summary.total_after_discount', 320)
            ->assertJsonPath('sales_trend.0.date', '2026-12-01')
            ->assertJsonPath('sales_trend.0.fuel_sales_count', 1)
            ->assertJsonPath('sales_trend.0.lube_sales_count', 1)
            ->assertJsonPath('sales_trend.0.total_after_discount', 270)
            ->assertJsonPath('sales_trend.1.date', '2026-12-02')
            ->assertJsonPath('sales_trend.1.fuel_sales_count', 0)
            ->assertJsonPath('sales_trend.1.lube_sales_count', 1)
            ->assertJsonPath('sales_trend.1.total_after_discount', 50)
            ->assertJsonCount(3, 'records');

        $records = collect($response->json('records'));
        $fuelRecord = $records->firstWhere('type', 'fuel');
        $couponLubeRecord = $records->first(function ($record) {
            return $record['type'] === 'lube' && $record['transaction_id'] === 1;
        });
        $this->assertSame('Station 42', $fuelRecord['station_name']);
        $this->assertSame('Fuel Customer', $fuelRecord['customer_name']);
        $this->assertSame('Petrol', $fuelRecord['product_name']);
        $this->assertEquals(190, $fuelRecord['after_discount_total']);
        $this->assertSame('Station 42', $couponLubeRecord['station_name']);
        $this->assertSame('Lube Customer', $couponLubeRecord['customer_name']);
        $this->assertSame('Lube Oil', $couponLubeRecord['product_name']);
        $this->assertEquals(80, $couponLubeRecord['after_discount_total']);
        $this->assertEquals(100, $couponLubeRecord['original_total']);
        $this->assertEquals(20, $couponLubeRecord['discount_amount']);
        $regularLubeRecord = $records->first(function ($record) {
            return $record['type'] === 'lube' && $record['transaction_id'] === 2;
        });
        $this->assertEquals(50, $regularLubeRecord['original_total']);
        $this->assertEquals(0, $regularLubeRecord['discount_amount']);

        $this->getJson('/api/loyalty/sales-trend?station_id=42&from=2026-12-01&to=2026-12-02')
            ->assertOk()
            ->assertJsonPath('station_id', 42)
            ->assertJsonPath('sales_trend.0.total_after_discount', 270)
            ->assertJsonPath('sales_trend.1.total_after_discount', 50)
            ->assertJsonMissingPath('summary')
            ->assertJsonMissingPath('records');
    }
}
