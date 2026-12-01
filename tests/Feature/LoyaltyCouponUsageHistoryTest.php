<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
            $table->timestamp('used_at');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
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
                'used_at' => '2026-12-01 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $otherCustomerId,
                'used_at' => '2026-12-01 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}/coupon-usage-history")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_id', $customerId)
            ->assertJsonPath('data.0.customer_name', 'Current Customer')
            ->assertJsonPath('data.0.coupon_name', 'Welcome Discount')
            ->assertJsonPath('data.0.station_name', 'Central Station')
            ->assertJsonPath('data.0.station_address', 'Main Road')
            ->assertJsonPath('data.0.is_used', 1);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$otherCustomerId}/coupon-usage-history")
            ->assertUnauthorized();
    }
}
