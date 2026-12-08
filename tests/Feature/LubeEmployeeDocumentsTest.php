<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LubeEmployeeDocumentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('stationrow_id')->nullable();
            $table->string('name');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('station_id');
        });
        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('lube_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedInteger('customer_id')->nullable();
            $table->date('date')->nullable();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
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
            $table->unsignedInteger('document_id');
            $table->decimal('discount_amount', 14, 2)->nullable();
            $table->decimal('original_amount', 14, 2)->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('lube_lines');
        Schema::dropIfExists('products');
        Schema::dropIfExists('lube_documents');
        Schema::dropIfExists('loyalty_customers');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('stations');

        parent::tearDown();
    }

    public function test_employee_lube_documents_include_product_prices_and_correct_party_name(): void
    {
        DB::table('stations')->insert(['id' => 42, 'name' => 'P2P-Demo']);
        DB::table('employees')->insert(['user_id' => 134, 'station_id' => 42]);
        DB::table('accounts')->insert(['id' => 40, 'name' => 'NHA']);
        DB::table('loyalty_customers')->insert(['id' => 22, 'name' => 'Customer One']);
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'Lube Oil'],
            ['id' => 12, 'name' => 'Engine Oil'],
        ]);
        DB::table('lube_documents')->insert([
            [
                'id' => 9,
                'station_id' => 42,
                'account_id' => 40,
                'customer_id' => null,
                'date' => '2026-11-01',
            ],
            [
                'id' => 10,
                'station_id' => 42,
                'account_id' => null,
                'customer_id' => 22,
                'date' => '2026-11-26',
            ],
        ]);
        DB::table('lube_lines')->insert([
            ['document_id' => 9, 'product_id' => 11, 'line_amount' => 165000, 'tax_amount' => 0],
            ['document_id' => 10, 'product_id' => 12, 'line_amount' => 165000, 'tax_amount' => 0],
        ]);
        DB::table('loyalty_coupon_usage_logs')->insert([
            'document_id' => 10,
            'discount_amount' => 35000,
            'original_amount' => 200000,
        ]);

        $response = $this->getJson('/api/lubes/employee/134')->assertOk();
        $documents = collect($response->json())->keyBy('id');

        $this->assertSame('Lube Oil', $documents[9]['product_name']);
        $this->assertSame('NHA', $documents[9]['account_name']);
        $this->assertSame('P2P-Demo', $documents[9]['station_name']);
        $this->assertEquals(0, (float) $documents[9]['total_discount']);
        $this->assertEquals(165000, (float) $documents[9]['original_price']);
        $this->assertEquals(165000, (float) $documents[9]['total_amount']);

        $this->assertSame('Engine Oil', $documents[10]['product_name']);
        $this->assertNull($documents[10]['account_name']);
        $this->assertSame('Customer One', $documents[10]['customer_name']);
        $this->assertEquals(35000, (float) $documents[10]['total_discount']);
        $this->assertEquals(200000, (float) $documents[10]['original_price']);
        $this->assertEquals(165000, (float) $documents[10]['total_amount']);
    }

    public function test_employee_lube_documents_accept_inclusive_from_and_to_filters(): void
    {
        DB::table('stations')->insert(['id' => 42, 'name' => 'P2P-Demo']);
        DB::table('employees')->insert(['user_id' => 134, 'station_id' => 42]);
        DB::table('lube_documents')->insert([
            [
                'id' => 9,
                'station_id' => 42,
                'date' => '2026-11-01',
            ],
            [
                'id' => 10,
                'station_id' => 42,
                'date' => '2026-11-26',
            ],
        ]);

        $this->getJson('/api/lubes/employee/134?from=2026-11-26&to=2026-11-26')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', 10);

        $this->getJson('/api/lubes/employee/134?from=2026-11-26')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', 10);
    }

    public function test_employee_lube_documents_rejects_reversed_date_range(): void
    {
        $this->getJson('/api/lubes/employee/134?from=2026-11-27&to=2026-11-26')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
