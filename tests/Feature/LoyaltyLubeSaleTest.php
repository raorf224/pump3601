<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyLubeSaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->increments('id');
        });
        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('status');
        });
        Schema::create('coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('coupon_type');
            $table->decimal('value', 10, 2);
            $table->string('status');
            $table->date('valid_from');
            $table->date('valid_to');
        });
        Schema::create('loyalty_customer_coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('coupon_id');
            $table->string('is_used');
            $table->timestamps();
        });
        Schema::create('lube_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('shift_id');
            $table->string('doc_type');
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedInteger('customer_id')->nullable();
            $table->string('invoice_no')->nullable();
            $table->date('date');
            $table->string('payment_status');
            $table->text('remarks')->nullable();
            $table->unsignedInteger('created_by');
            $table->timestamps();
        });
        Schema::create('lube_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id');
            $table->unsignedInteger('product_id');
            $table->decimal('qty', 10, 2);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('tax_percent', 5, 2);
            $table->decimal('line_amount', 14, 2)->nullable();
            $table->decimal('tax_amount', 14, 2)->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('lube_inventory', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('total_sold', 12, 2)->default(0);
            $table->date('last_updated')->nullable();
            $table->timestamps();
        });
        Schema::create('loyalty_coupon_usage_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('coupon_id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('document_id')->nullable();
            $table->decimal('original_amount', 14, 2)->nullable();
            $table->decimal('discount_amount', 14, 2)->nullable();
            $table->decimal('paid_amount', 14, 2)->nullable();
            $table->timestamp('used_at');
            $table->timestamps();
        });
        Schema::create('loyalty_coupon_revert_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('usage_log_id');
            $table->unsignedInteger('document_id')->unique();
            $table->unsignedInteger('coupon_id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('station_id');
            $table->string('previous_payment_status')->nullable();
            $table->string('reason', 500)->nullable();
            $table->text('inventory_changes');
            $table->dateTime('reverted_at');
            $table->timestamps();
        });
        Schema::create('ammount_paid', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('lube_id');
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedInteger('shift_id');
            $table->string('type');
            $table->string('method');
            $table->decimal('ammount', 14, 2);
            $table->dateTime('date');
            $table->decimal('total_ammount', 14, 2);
            $table->timestamp('created_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('loyalty_coupon_revert_logs');
        Schema::dropIfExists('ammount_paid');
        Schema::dropIfExists('lube_inventory');
        Schema::dropIfExists('lube_lines');
        Schema::dropIfExists('lube_documents');
        Schema::dropIfExists('loyalty_customer_coupons');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('loyalty_customers');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('shifts');

        parent::tearDown();
    }

    public function test_coupon_lube_sale_accepts_missing_account_id(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('loyalty_customers')->insert([
            'id' => 15,
            'status' => 'active',
        ]);
        DB::table('coupons')->insert([
            'id' => 3,
            'name' => 'Lube discount',
            'coupon_type' => 'percent',
            'value' => 10,
            'status' => 'active',
            'valid_from' => now()->toDateString(),
            'valid_to' => now()->addDay()->toDateString(),
        ]);
        DB::table('loyalty_customer_coupons')->insert([
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/lubes', [
            'customer_id' => 15,
            'coupon_id' => 3,
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'invoice_no' => '11222',
            'date' => now()->toDateString(),
            'payment_status' => 'not_paid',
            'created_by' => 105,
            'lines' => [[
                'product_id' => 11,
                'qty' => 15,
                'unit_price' => 3000,
                'tax_percent' => 0,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('id', 1);

        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'account_id' => null,
            'customer_id' => 15,
        ]);
    }

    public function test_coupon_lube_sale_separates_document_customer_from_loyalty_customer(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('loyalty_customers')->insert([
            'id' => 15,
            'status' => 'active',
        ]);
        DB::table('coupons')->insert([
            'id' => 3,
            'name' => 'Lube discount',
            'coupon_type' => 'percent',
            'value' => 10,
            'status' => 'active',
            'valid_from' => now()->toDateString(),
            'valid_to' => now()->addDay()->toDateString(),
        ]);
        DB::table('loyalty_customer_coupons')->insert([
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/lubes', [
            'loyalty_customer_id' => 15,
            'customer_id' => 6,
            'coupon_id' => 3,
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'invoice_no' => '11222',
            'date' => now()->toDateString(),
            'payment_status' => 'not_paid',
            'created_by' => 105,
            'lines' => [[
                'product_id' => 11,
                'qty' => 15,
                'unit_price' => 3000,
                'tax_percent' => 0,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('id', 1);

        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'customer_id' => 6,
        ]);
        $this->assertDatabaseHas('loyalty_coupon_usage_logs', [
            'document_id' => 1,
            'customer_id' => 15,
        ]);
    }

    public function test_loyalty_lube_payment_route_updates_sale_without_authentication(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('shifts')->insert(['id' => 476]);
        DB::table('lube_documents')->insert([
            'id' => 1,
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'account_id' => null,
            'customer_id' => 6,
            'invoice_no' => '11222',
            'date' => now()->toDateString(),
            'payment_status' => 'not_paid',
            'created_by' => 105,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lube_lines')->insert([
            'document_id' => 1,
            'product_id' => 11,
            'qty' => 15,
            'unit_price' => 3000,
            'tax_percent' => 0,
            'line_amount' => 45000,
            'tax_amount' => 0,
            'created_at' => now(),
        ]);
        DB::table('loyalty_coupon_usage_logs')->insert([
            'coupon_id' => 3,
            'station_id' => 42,
            'customer_id' => 15,
            'document_id' => 1,
            'original_amount' => 45000,
            'discount_amount' => 0,
            'paid_amount' => 45000,
            'used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->putJson('/api/loyalty/lubes/1/payment-status', [
            'payment_status' => 'paid',
            'shift_id' => 476,
        ])
            ->assertOk()
            ->assertJsonPath('payment_status', 'paid')
            ->assertJsonPath('total_amount', 45000);

        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('ammount_paid', [
            'lube_id' => 1,
            'shift_id' => 476,
            'type' => 'debit',
            'method' => 'cash',
            'ammount' => 45000,
        ]);
    }

    public function test_reverting_unpaid_coupon_sale_restores_coupon_and_inventory_and_logs_reversal(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('shifts')->insert(['id' => 476]);
        DB::table('loyalty_customer_coupons')->insert([
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lube_documents')->insert([
            'id' => 1,
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'customer_id' => 6,
            'date' => now()->toDateString(),
            'payment_status' => 'not_paid',
            'created_by' => 105,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lube_lines')->insert([
            'document_id' => 1,
            'product_id' => 11,
            'qty' => 2,
            'unit_price' => 3000,
            'tax_percent' => 0,
            'line_amount' => 6000,
            'tax_amount' => 0,
            'created_at' => now(),
        ]);
        DB::table('lube_inventory')->insert([
            'id' => 10,
            'station_id' => 42,
            'product_id' => 11,
            'quantity' => 8,
            'total_sold' => 2,
            'last_updated' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_coupon_usage_logs')->insert([
            'coupon_id' => 3,
            'station_id' => 42,
            'customer_id' => 15,
            'document_id' => 1,
            'original_amount' => 6000,
            'discount_amount' => 600,
            'paid_amount' => 5400,
            'used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/lubes/1/revert', ['reason' => 'Order cancelled'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.payment_status', 'reverted')
            ->assertJsonPath('data.coupon_is_used', false)
            ->assertJsonPath('data.inventory_changes.0.quantity_restored', 2);

        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'payment_status' => 'reverted',
        ]);
        $this->assertDatabaseHas('loyalty_customer_coupons', [
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '0',
        ]);
        $this->assertDatabaseHas('lube_inventory', [
            'id' => 10,
            'quantity' => 10,
            'total_sold' => 0,
        ]);
        $this->assertDatabaseHas('loyalty_coupon_usage_logs', [
            'document_id' => 1,
            'customer_id' => 15,
        ]);
        $this->assertDatabaseHas('loyalty_coupon_revert_logs', [
            'document_id' => 1,
            'reason' => 'Order cancelled',
        ]);

        $this->postJson('/api/loyalty/lubes/1/revert')
            ->assertStatus(409);
        $this->putJson('/api/loyalty/lubes/1/payment-status', [
            'payment_status' => 'paid',
            'shift_id' => 476,
        ])->assertStatus(409);
        $this->putJson('/api/lubes/mark-paid/1')->assertStatus(409);
        $this->postJson('/api/lubes/1/partial-payment', [
            'shift_id' => 476,
            'payment_amount' => 1,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'type' => 'debit',
        ])->assertStatus(409);
        $this->assertDatabaseHas('lube_inventory', [
            'id' => 10,
            'quantity' => 10,
            'total_sold' => 0,
        ]);
        $this->assertSame(1, DB::table('loyalty_coupon_revert_logs')->count());
    }

    public function test_paid_coupon_sale_cannot_be_reverted(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('loyalty_customer_coupons')->insert([
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('lube_documents')->insert([
            'id' => 1,
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'date' => now()->toDateString(),
            'payment_status' => 'paid',
            'created_by' => 105,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_coupon_usage_logs')->insert([
            'coupon_id' => 3,
            'station_id' => 42,
            'customer_id' => 15,
            'document_id' => 1,
            'used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/lubes/1/revert')
            ->assertStatus(409);

        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('loyalty_customer_coupons', [
            'customer_id' => 15,
            'coupon_id' => 3,
            'is_used' => '1',
        ]);
        $this->assertDatabaseCount('loyalty_coupon_revert_logs', 0);
    }
}
