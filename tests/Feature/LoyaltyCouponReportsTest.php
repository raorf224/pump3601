<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyCouponReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('status');
        });
        Schema::create('coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('coupon_for');
            $table->string('coupon_type');
            $table->decimal('value', 10, 2);
            $table->string('status');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamps();
        });
        Schema::create('loyalty_customer_coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('coupon_id');
            $table->string('is_used', 45)->default('0');
            $table->timestamp('assigned_at');
            $table->timestamps();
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
        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('guard_name');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->unsignedInteger('permission_id');
            $table->boolean('create')->default(false);
            $table->boolean('read')->default(false);
            $table->boolean('update')->default(false);
            $table->boolean('delete')->default(false);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('loyalty_customer_coupons');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_coupon_page_and_filtered_assigned_and_used_reports(): void
    {
        $this->authenticateAdmin();

        $customerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Report Customer',
            'phone' => '03000000001',
            'status' => 'active',
        ]);
        $otherCustomerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Other Customer',
            'phone' => '03000000002',
            'status' => 'inactive',
        ]);
        $couponId = DB::table('coupons')->insertGetId([
            'name' => 'Welcome Discount',
            'coupon_for' => 'welcome',
            'coupon_type' => 'percent',
            'value' => 10,
            'status' => 'active',
            'valid_from' => '2026-12-01',
            'valid_to' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $olderCouponId = DB::table('coupons')->insertGetId([
            'name' => 'Older Discount',
            'coupon_for' => 'specific',
            'coupon_type' => 'flat',
            'value' => 100,
            'status' => 'active',
            'valid_from' => '2026-12-01',
            'valid_to' => '2026-12-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $stationId = DB::table('stations')->insertGetId([
            'name' => 'Central Station',
            'location' => 'Main Road',
            'city' => 'Lahore',
        ]);

        DB::table('loyalty_customer_coupons')->insert([
            [
                'customer_id' => $customerId,
                'coupon_id' => $couponId,
                'is_used' => '1',
                'assigned_at' => '2026-12-02 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $customerId,
                'coupon_id' => $olderCouponId,
                'is_used' => '0',
                'assigned_at' => '2026-12-05 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $otherCustomerId,
                'coupon_id' => $couponId,
                'is_used' => '0',
                'assigned_at' => '2026-12-02 10:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('loyalty_coupon_usage_logs')->insert([
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $customerId,
                'original_amount' => 1000,
                'discount_amount' => 100,
                'paid_amount' => 900,
                'used_at' => '2026-12-02 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $olderCouponId,
                'station_id' => $stationId,
                'customer_id' => $customerId,
                'original_amount' => 2000,
                'discount_amount' => 100,
                'paid_amount' => 1900,
                'used_at' => '2026-12-05 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'coupon_id' => $couponId,
                'station_id' => $stationId,
                'customer_id' => $otherCustomerId,
                'original_amount' => 1000,
                'discount_amount' => 100,
                'paid_amount' => 900,
                'used_at' => '2026-12-02 11:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->get('/coupons-used')
            ->assertOk()
            ->assertSee('Coupons Assigned to Customer')
            ->assertSee('Coupons Used by Customer');

        $this->getJson('/api/loyalty/coupons-used/options')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Other Customer');

        $this->postJson('/api/loyalty/coupons-used/data', [
            'report_type' => 'assigned',
            'customer_id' => $customerId,
            'from' => '2026-12-01',
            'to' => '2026-12-03',
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'Report Customer')
            ->assertJsonPath('data.0.name', 'Welcome Discount')
            ->assertJsonPath('data.0.is_used', true);

        $this->postJson('/api/loyalty/coupons-used/data', [
            'report_type' => 'used',
            'customer_id' => $customerId,
            'from' => '2026-12-01',
            'to' => '2026-12-03',
        ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'Report Customer')
            ->assertJsonPath('data.0.coupon_name', 'Welcome Discount')
            ->assertJsonPath('data.0.station_name', 'Central Station')
            ->assertJsonPath('data.0.discount_amount', 100);

        $this->postJson('/api/loyalty/coupons-used/data', [
            'report_type' => 'assigned',
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['customer_name' => 'Report Customer'])
            ->assertJsonFragment(['customer_name' => 'Other Customer']);

        $this->postJson('/api/loyalty/coupons-used/data', [
            'report_type' => 'used',
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['customer_name' => 'Report Customer'])
            ->assertJsonFragment(['customer_name' => 'Other Customer']);
    }

    private function authenticateAdmin(): void
    {
        DB::table('roles')->insert([
            'id' => 1,
            'name' => 'admin',
            'guard_name' => 'web',
        ]);
        DB::table('permissions')->insert([
            'id' => 1,
            'name' => 'loyalty_coupon_assignments',
            'guard_name' => 'web',
        ]);
        DB::table('role_has_permissions')->insert([
            'role_id' => 1,
            'permission_id' => 1,
            'read' => true,
        ]);

        $user = new User();
        $user->forceFill([
            'id' => 1,
            'email' => 'coupon-report-admin@example.com',
            'full_name' => 'Coupon Report Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;

        $this->actingAs($user);
    }
}
