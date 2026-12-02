<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FuelUsedReportsTest extends TestCase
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
        Schema::create('fuel_discount', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('discountqty', 12, 2);
            $table->decimal('discount_rate_per_liter', 12, 2);
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('fuel_discount_assignments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('fuel_discount_id');
            $table->decimal('qty_assigned', 12, 2);
            $table->decimal('qty_used', 12, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('fuel_used', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->integer('product_id');
            $table->decimal('liters_consumed', 12, 2);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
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
        Schema::dropIfExists('fuel_used');
        Schema::dropIfExists('fuel_discount_assignments');
        Schema::dropIfExists('fuel_discount');
        Schema::dropIfExists('products');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_fuel_used_page_has_assigned_and_used_tabs(): void
    {
        $this->authenticateAdmin();

        $this->get('/fuel-used')
            ->assertOk()
            ->assertSee('Fuel Coupons Assigned')
            ->assertSee('Fuel Coupons Used So Far')
            ->assertSee('fuelAssignedBody')
            ->assertSee('fuelUsedBody');
    }

    public function test_assigned_and_used_fuel_reports_filter_by_customer_and_date(): void
    {
        $this->authenticateAdmin();
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Fuel Report Customer',
            'phone' => '03000000001',
            'status' => 'active',
        ]);
        $otherCustomerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Other Fuel Customer',
            'phone' => '03000000002',
            'status' => 'inactive',
        ]);
        $discountId = DB::table('fuel_discount')->insertGetId([
            'discountqty' => 20,
            'discount_rate_per_liter' => 2.5,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fuel_discount_assignments')->insert([
            [
                'customer_id' => $customerId,
                'fuel_discount_id' => $discountId,
                'qty_assigned' => 20,
                'qty_used' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $otherCustomerId,
                'fuel_discount_id' => $discountId,
                'qty_assigned' => 20,
                'qty_used' => 0,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
        ]);
        $productId = DB::table('products')->insertGetId(['name' => 'Petrol']);
        DB::table('fuel_used')->insert([
            [
                'customer_id' => $customerId,
                'product_id' => $productId,
                'liters_consumed' => 3,
                'created_at' => now(),
            ],
            [
                'customer_id' => $otherCustomerId,
                'product_id' => $productId,
                'liters_consumed' => 5,
                'created_at' => now()->subDay(),
            ],
        ]);

        $today = now()->toDateString();
        $assignedResponse = $this->postJson('/api/loyalty/fuel-used/data', [
            'report_type' => 'assigned',
            'customer_id' => $customerId,
            'from' => $today,
            'to' => $today,
        ]);
        $assignedResponse
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'Fuel Report Customer');
        $this->assertEquals(
            2.5,
            (float) $assignedResponse->json('data.0.discount_rate_per_liter')
        );

        $usedResponse = $this->postJson('/api/loyalty/fuel-used/data', [
            'report_type' => 'used',
            'customer_id' => $customerId,
            'from' => $today,
            'to' => $today,
        ]);
        $usedResponse
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_name', 'Fuel Report Customer')
            ->assertJsonPath('data.0.product_name', 'Petrol');
        $this->assertEquals(3, (float) $usedResponse->json('data.0.liters_consumed'));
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
            'email' => 'fuel-report-admin@example.test',
            'full_name' => 'Fuel Report Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;

        $this->actingAs($user);
    }
}
