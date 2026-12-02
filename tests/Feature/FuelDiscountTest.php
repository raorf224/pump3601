<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FuelDiscountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('fuel_discount', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('discountqty', 12, 2);
            $table->decimal('discount_rate_per_liter', 12, 2);
            $table->string('status')->default('active');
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
        Schema::dropIfExists('fuel_discount');

        parent::tearDown();
    }

    public function test_admin_can_create_update_and_toggle_fuel_coupon(): void
    {
        $this->authenticateAdmin();

        $this->postJson('/api/loyalty/fuel-discounts', [
            'discountqty' => 10,
            'discount_rate_per_liter' => 2.5,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active');

        $discountId = DB::table('fuel_discount')->value('id');
        $this->assertDatabaseHas('fuel_discount', [
            'id' => $discountId,
            'discountqty' => 10,
            'discount_rate_per_liter' => 2.5,
            'status' => 'active',
        ]);

        $this->putJson("/api/loyalty/fuel-discounts/{$discountId}", [
            'discountqty' => 20,
            'discount_rate_per_liter' => 3.75,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Fuel coupon updated successfully.');

        $this->patchJson("/api/loyalty/fuel-discounts/{$discountId}/status", [
            'status' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Fuel coupon status updated successfully.');

        $response = $this->getJson('/api/loyalty/fuel-discounts');
        $response
            ->assertOk()
            ->assertJsonPath('can_create', true)
            ->assertJsonPath('can_update', true)
            ->assertJsonPath('data.0.status', 'inactive');

        $this->assertEquals(20, (float) $response->json('data.0.discountqty'));
    }

    public function test_fuel_coupon_page_keeps_existing_coupon_tab_and_adds_fuel_tab(): void
    {
        $this->authenticateAdmin();

        $this->get('/loyalty-coupons')
            ->assertOk()
            ->assertSee('Lubricants Coupons')
            ->assertSee('Fuel Coupon')
            ->assertSee('couponsTableBody')
            ->assertSee('fuelDiscountsTableBody');
    }

    public function test_fuel_coupon_requires_positive_quantity_and_rate(): void
    {
        $this->authenticateAdmin();

        $this->postJson('/api/loyalty/fuel-discounts', [
            'discountqty' => 0,
            'discount_rate_per_liter' => -1,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('fuel_discount', 0);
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
            'name' => 'loyalty_coupons',
            'guard_name' => 'web',
        ]);
        DB::table('role_has_permissions')->insert([
            'role_id' => 1,
            'permission_id' => 1,
            'create' => true,
            'read' => true,
            'update' => true,
            'delete' => false,
        ]);

        $user = new User();
        $user->forceFill([
            'id' => 1,
            'email' => 'fuel-coupon-admin@example.com',
            'full_name' => 'Fuel Coupon Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;

        $this->actingAs($user);
    }
}
