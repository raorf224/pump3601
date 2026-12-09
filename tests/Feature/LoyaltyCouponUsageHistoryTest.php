<?php

namespace Tests\Feature;

use App\Http\Controllers\LubeController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class LoyaltyCouponUsageHistoryTest extends TestCase
{
    private string $plainTextToken = 'customer-usage-history-test-token';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('status');
        });

        Schema::create('loyalty_customer_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->char('token_hash', 64)->unique();
            $table->string('name')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('coupon_type');
            $table->decimal('value', 10, 2);
        });

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('city')->nullable();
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
            $table->id();
            $table->unsignedInteger('usage_log_id');
            $table->unsignedInteger('document_id');
            $table->unsignedInteger('coupon_id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('station_id');
            $table->string('previous_payment_status')->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('inventory_changes');
            $table->timestamp('reverted_at');
            $table->timestamps();
        });
        Schema::create('lube_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->string('payment_status')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_coupon_revert_logs');
        Schema::dropIfExists('lube_documents');
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_can_only_view_their_coupon_usage_history(): void
    {
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Current Customer',
            'status' => 'active',
        ]);
        $otherCustomerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Other Customer',
            'status' => 'active',
        ]);
        $couponId = DB::table('coupons')->insertGetId([
            'name' => 'Welcome Discount',
            'coupon_type' => 'percent',
            'value' => 10,
        ]);
        $stationId = DB::table('stations')->insertGetId([
            'name' => 'Central Station',
            'location' => 'Main Road',
            'city' => 'Lahore',
        ]);

        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $this->plainTextToken),
            'name' => 'test',
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('loyalty_coupon_usage_logs')->insert([
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $customerId,
                'document_id' => 101,
                'original_amount' => 1000,
                'discount_amount' => 100,
                'paid_amount' => 900,
                'used_at' => '2026-12-01 10:00:00',
                'created_at' => '2026-12-01 08:00:00',
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $customerId,
                'document_id' => 102,
                'original_amount' => 2000,
                'discount_amount' => 200,
                'paid_amount' => 1800,
                'used_at' => '2026-12-05 10:00:00',
                'created_at' => '2026-11-30 23:59:00',
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $customerId,
                'document_id' => 103,
                'original_amount' => 3000,
                'discount_amount' => 300,
                'paid_amount' => 2700,
                'used_at' => '2026-11-30 10:00:00',
                'created_at' => '2026-12-02 00:00:00',
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $otherCustomerId,
                'document_id' => null,
                'original_amount' => null,
                'discount_amount' => null,
                'paid_amount' => null,
                'used_at' => '2026-12-01 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('lube_documents')->insert([
            ['id' => 101, 'payment_status' => 'reverted'],
        ]);
        $revertedUsageId = DB::table('loyalty_coupon_usage_logs')
            ->where('document_id', 101)
            ->value('id');
        DB::table('loyalty_coupon_revert_logs')->insert([
            'usage_log_id' => $revertedUsageId,
            'document_id' => 101,
            'coupon_id' => $couponId,
            'customer_id' => $customerId,
            'station_id' => $stationId,
            'previous_payment_status' => 'not_paid',
            'reason' => 'Order cancelled',
            'inventory_changes' => json_encode([]),
            'reverted_at' => '2026-12-01 09:00:00',
            'created_at' => '2026-12-01 09:00:00',
            'updated_at' => '2026-12-01 09:00:00',
        ]);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}/coupon-usage-history")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.customer_id', $customerId)
            ->assertJsonPath('data.0.customer_name', 'Current Customer')
            ->assertJsonPath('data.0.coupon_name', 'Welcome Discount')
            ->assertJsonPath('data.0.station_name', 'Central Station')
            ->assertJsonPath('data.0.station_address', 'Main Road')
            ->assertJsonPath('data.0.original_amount', 3000)
            ->assertJsonPath('data.0.discount_amount', 300)
            ->assertJsonPath('data.0.paid_amount', 2700)
            ->assertJsonPath('data.0.is_used', 1);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}/coupon-usage-history?from=2026-12-01&to=2026-12-01")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.created_at', '2026-12-01 08:00:00')
            ->assertJsonPath('data.0.original_amount', 1000)
            ->assertJsonPath('data.0.discount_amount', 100)
            ->assertJsonPath('data.0.paid_amount', 900)
            ->assertJsonPath('data.0.is_used', 0)
            ->assertJsonPath('data.0.is_reverted', 1)
            ->assertJsonPath('data.0.status', 'reverted')
            ->assertJsonPath('data.0.payment_status', 'reverted')
            ->assertJsonPath('data.0.revert_reason', 'Order cancelled');

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}/coupon-usage-history?from=2026-12-02&to=2026-12-01")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$otherCustomerId}/coupon-usage-history")
            ->assertUnauthorized();
    }

    public function test_loyalty_lube_payment_uses_existing_lube_payment_logic(): void
    {
        $documentId = 321;
        DB::table('loyalty_coupon_usage_logs')->insert([
            'coupon_id' => 1,
            'station_id' => 1,
            'customer_id' => 1,
            'document_id' => $documentId,
            'used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lubeController = Mockery::mock(LubeController::class);
        $lubeController->shouldReceive('updatePaymentStatus')
            ->once()
            ->with(Mockery::type(Request::class), $documentId)
            ->andReturn(response()->json([
                'message' => 'Payment status updated successfully',
                'payment_status' => 'paid',
            ]));
        $this->app->instance(LubeController::class, $lubeController);

        $this->putJson("/api/loyalty/lubes/{$documentId}/payment-status", [
            'payment_status' => 'paid',
            'shift_id' => 12,
            'payment_method' => 'cash',
        ])
            ->assertOk()
            ->assertJsonPath('payment_status', 'paid');

        $this->putJson('/api/loyalty/lubes/999/payment-status', [
            'payment_status' => 'paid',
            'shift_id' => 12,
            'payment_method' => 'cash',
        ])->assertNotFound();
    }
}
