<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyCustomerDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->id();
            $table->string('player_id')->unique();
            $table->string('name');
            $table->string('phone')->unique();
            $table->string('email')->unique();
            $table->boolean('is_verified')->default(true);
            $table->string('company')->nullable();
            $table->string('password');
            $table->string('device_id')->unique();
            $table->string('type');
            $table->string('referral_number')->nullable();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('loyalty_customer_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->char('token_hash', 64)->unique();
            $table->string('name')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('loyalty_customer_email_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->char('otp', 4);
            $table->string('purpose')->default('email_verification');
            $table->boolean('is_used')->default(false);
            $table->boolean('is_expired')->default(false);
            $table->longText('registration_data')->nullable();
            $table->timestamps();
        });
        Schema::create('loyalty_coupon_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->timestamps();
        });
        Schema::create('loyalty_customer_coupons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('coupon_id');
            $table->string('is_used')->default('0');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
        });
        Schema::create('loyalty_customer_referral_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('referral_number')->unique();
            $table->boolean('is_used')->default(false);
            $table->timestamps();
        });
        Schema::create('loyalty_customer_referral_code_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_code_id');
            $table->unsignedBigInteger('referrer_customer_id');
            $table->unsignedBigInteger('referred_customer_id');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
        Schema::create('fuel_used', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->integer('product_id');
            $table->decimal('liters_consumed', 12, 2);
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('fuel_discount_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('fuel_discount_id');
        });
        Schema::create('request_for_discount', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('fuel_discount_id');
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_expire')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('expires_at')->nullable();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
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
        Schema::dropIfExists('request_for_discount');
        Schema::dropIfExists('fuel_discount_assignments');
        Schema::dropIfExists('fuel_used');
        Schema::dropIfExists('loyalty_customer_referral_code_usage_logs');
        Schema::dropIfExists('loyalty_customer_referral_codes');
        Schema::dropIfExists('loyalty_customer_coupons');
        Schema::dropIfExists('loyalty_coupon_usage_logs');
        Schema::dropIfExists('loyalty_customer_email_otps');
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_admin_can_delete_customer_and_revoke_customer_credentials(): void
    {
        $this->authenticateAdmin();
        $customerId = $this->createCustomer();
        DB::table('fuel_used')->insert([
            'customer_id' => $customerId,
            'product_id' => 1,
            'liters_consumed' => 10,
            'created_at' => now(),
        ]);
        DB::table('fuel_discount_assignments')->insert([
            'customer_id' => $customerId,
            'fuel_discount_id' => 1,
        ]);
        DB::table('request_for_discount')->insert([
            'fuel_discount_id' => 1,
            'customer_id' => $customerId,
            'is_expire' => false,
            'created_at' => now(),
            'expires_at' => now()->addMinutes(5),
        ]);
        DB::table('loyalty_customer_coupons')->insert([
            'customer_id' => $customerId,
            'coupon_id' => 1,
            'is_used' => '0',
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_referral_codes')->insert([
            'customer_id' => $customerId,
            'referral_number' => 'DELETE-CUSTOMER-CODE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', 'customer-delete-token'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_email_otps')->insert([
            'email' => 'delete-customer@example.test',
            'otp' => '1234',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/loyalty/customers')
            ->assertOk()
            ->assertJsonPath('can_delete', true);

        $this->deleteJson("/api/loyalty/customers/{$customerId}")
            ->assertOk()
            ->assertJsonPath('message', 'Loyalty customer and related history deleted successfully.');

        $this->assertDatabaseMissing('loyalty_customers', ['id' => $customerId]);
        $this->assertDatabaseMissing('loyalty_customer_coupons', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('loyalty_customer_referral_codes', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('fuel_used', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('fuel_discount_assignments', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('request_for_discount', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('loyalty_customer_access_tokens', ['customer_id' => $customerId]);
        $this->assertDatabaseMissing('loyalty_customer_email_otps', [
            'email' => 'delete-customer@example.test',
        ]);
    }

    public function test_coupon_usage_history_is_deleted_with_customer(): void
    {
        $this->authenticateAdmin();
        $customerId = $this->createCustomer();
        $usageId = DB::table('loyalty_coupon_usage_logs')->insertGetId([
            'customer_id' => $customerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->deleteJson("/api/loyalty/customers/{$customerId}")
            ->assertOk()
            ->assertJsonPath('message', 'Loyalty customer and related history deleted successfully.');

        $this->assertDatabaseMissing('loyalty_coupon_usage_logs', ['id' => $usageId]);
        $this->assertDatabaseMissing('loyalty_customers', ['id' => $customerId]);
    }

    public function test_referral_usage_history_is_deleted_with_customer(): void
    {
        $this->authenticateAdmin();
        $customerId = $this->createCustomer();
        $referralCodeId = DB::table('loyalty_customer_referral_codes')->insertGetId([
            'customer_id' => $customerId,
            'referral_number' => 'USED-DELETE-CODE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $usageId = DB::table('loyalty_customer_referral_code_usage_logs')->insertGetId([
            'referral_code_id' => $referralCodeId,
            'referrer_customer_id' => $customerId,
            'referred_customer_id' => 999,
            'used_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->deleteJson("/api/loyalty/customers/{$customerId}")
            ->assertOk()
            ->assertJsonPath('message', 'Loyalty customer and related history deleted successfully.');

        $this->assertDatabaseMissing('loyalty_customer_referral_code_usage_logs', ['id' => $usageId]);
        $this->assertDatabaseMissing('loyalty_customer_referral_codes', ['id' => $referralCodeId]);
        $this->assertDatabaseMissing('loyalty_customers', ['id' => $customerId]);
    }

    public function test_delete_requires_customer_delete_permission(): void
    {
        $this->authenticateAdmin(false);
        $customerId = $this->createCustomer();

        $this->deleteJson("/api/loyalty/customers/{$customerId}")
            ->assertForbidden();

        $this->assertDatabaseHas('loyalty_customers', ['id' => $customerId]);
    }

    private function createCustomer(): int
    {
        return DB::table('loyalty_customers')->insertGetId([
            'player_id' => 'delete-player',
            'name' => 'Delete Customer',
            'phone' => '03000000000',
            'email' => 'delete-customer@example.test',
            'password' => 'hashed-password',
            'device_id' => 'delete-device',
            'type' => 'new',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authenticateAdmin(bool $canDelete = true): void
    {
        DB::table('roles')->insert([
            'id' => 1,
            'name' => 'admin',
            'guard_name' => 'web',
        ]);
        DB::table('permissions')->insert([
            'id' => 1,
            'name' => 'loyalty_customers',
            'guard_name' => 'web',
        ]);
        DB::table('role_has_permissions')->insert([
            'role_id' => 1,
            'permission_id' => 1,
            'create' => true,
            'read' => true,
            'update' => true,
            'delete' => $canDelete,
        ]);

        $user = new User();
        $user->forceFill([
            'id' => 1,
            'email' => 'customer-delete-admin@example.test',
            'full_name' => 'Customer Delete Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;

        $this->actingAs($user);
    }
}
