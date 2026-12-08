<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FuelDiscountRequestTest extends TestCase
{
    private string $plainTextToken = 'fuel-discount-request-test-token';
    private int $customerId;
    private int $fuelDiscountId;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
        });
        Schema::create('loyalty_customer_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->char('token_hash', 64)->unique();
            $table->string('name')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('fuel_discount', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('discountqty', 12, 2);
            $table->decimal('discount_rate_per_liter', 12, 2);
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('fuel_discount_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('fuel_discount_id');
            $table->decimal('qty_assigned', 12, 2);
            $table->decimal('qty_used', 12, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('category');
        });
        Schema::create('request_for_discount', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('fuel_discount_id');
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_expire')->default(false);
            $table->timestamp('created_at');
            $table->timestamp('expired_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('redeemed_at')->nullable();
        });
        Schema::create('fuel_used', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->integer('product_id');
            $table->unsignedInteger('station_id')->nullable();
            $table->decimal('liters_consumed', 12, 2);
            $table->unsignedBigInteger('request_id')->nullable()->unique();
            $table->decimal('discount_rate_per_liter', 12, 2)->nullable();
            $table->decimal('discount_amount', 12, 2)->nullable();
            $table->string('fuel_price', 45)->nullable();
            $table->string('after_discount', 45)->nullable();
            $table->timestamp('created_at');
        });

        $this->customerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Test Customer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $this->customerId,
            'token_hash' => hash('sha256', $this->plainTextToken),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->fuelDiscountId = DB::table('fuel_discount')->insertGetId([
            'discountqty' => 20,
            'discount_rate_per_liter' => 5,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fuel_discount_assignments')->insert([
            'customer_id' => $this->customerId,
            'fuel_discount_id' => $this->fuelDiscountId,
            'qty_assigned' => 20,
            'qty_used' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('fuel_used');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('request_for_discount');
        Schema::dropIfExists('products');
        Schema::dropIfExists('fuel_discount_assignments');
        Schema::dropIfExists('fuel_discount');
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_can_generate_signed_five_minute_fuel_discount_qr_request(): void
    {
        $this->travelTo(now()->startOfSecond());

        $response = $this->postJson(
            "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests",
            [],
            ['Authorization' => "Bearer {$this->plainTextToken}"]
        );

        $response
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_name', 'Test Customer')
            ->assertJsonPath('data.qty_assigned', 20)
            ->assertJsonPath('data.qty_used', 3)
            ->assertJsonPath('data.qty_remaining', 17)
            ->assertJsonPath('data.discount_rate_per_liter', 5)
            ->assertJsonPath('data.fuel_discount_id', $this->fuelDiscountId)
            ->assertJsonPath('data.is_expire', false);

        $qrPayload = json_decode($response->json('data.qr_payload'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals($this->customerId, $qrPayload['customer_id']);
        $this->assertEquals($this->fuelDiscountId, $qrPayload['fuel_discount_id']);
        $this->assertEquals(
            now()->addMinutes(5)->timestamp,
            strtotime($response->json('data.expires_at'))
        );
        $this->assertEquals(
            hash_hmac(
                'sha256',
                implode('|', [
                    $qrPayload['request_id'],
                    $qrPayload['customer_id'],
                    $qrPayload['fuel_discount_id'],
                    $qrPayload['expires_at'],
                ]),
                (string) config('app.key')
            ),
            $qrPayload['signature']
        );
        $this->assertDatabaseHas('request_for_discount', [
            'id' => $qrPayload['request_id'],
            'customer_id' => $this->customerId,
            'fuel_discount_id' => $this->fuelDiscountId,
            'is_expire' => false,
        ]);
    }

    public function test_request_requires_authenticated_customer_and_active_assignment_with_quantity_left(): void
    {
        $url = "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests";

        $this->postJson($url, [])->assertUnauthorized();

        $this->postJson(
            '/api/loyalty/customers/999/fuel-discount-requests',
            [],
            ['Authorization' => "Bearer {$this->plainTextToken}"]
        )->assertUnauthorized();

        DB::table('fuel_discount')->where('id', $this->fuelDiscountId)->update(['status' => 'inactive']);
        $this->postJson($url, [], ['Authorization' => "Bearer {$this->plainTextToken}"])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'No active assigned fuel discount with remaining quantity was found.'
            );

        DB::table('fuel_discount')->where('id', $this->fuelDiscountId)->update(['status' => 'active']);
        DB::table('fuel_discount_assignments')
            ->where('customer_id', $this->customerId)
            ->update(['qty_used' => 20]);

        $this->postJson($url, [], ['Authorization' => "Bearer {$this->plainTextToken}"])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'No active assigned fuel discount with remaining quantity was found.'
            );

        $this->assertDatabaseCount('request_for_discount', 0);
    }

    public function test_request_automatically_uses_an_assigned_discount_with_remaining_quantity(): void
    {
        DB::table('fuel_discount_assignments')
            ->where('customer_id', $this->customerId)
            ->update(['qty_used' => 20]);

        $nextFuelDiscountId = DB::table('fuel_discount')->insertGetId([
            'discountqty' => 10,
            'discount_rate_per_liter' => 2,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fuel_discount_assignments')->insert([
            'customer_id' => $this->customerId,
            'fuel_discount_id' => $nextFuelDiscountId,
            'qty_assigned' => 10,
            'qty_used' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson(
            "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests",
            [],
            ['Authorization' => "Bearer {$this->plainTextToken}"]
        )
            ->assertCreated()
            ->assertJsonPath('data.fuel_discount_id', $nextFuelDiscountId)
            ->assertJsonPath('data.qty_remaining', 10);
    }

    public function test_active_request_is_reused_and_expired_request_is_marked_before_regeneration(): void
    {
        $this->travelTo(now()->startOfSecond());
        $headers = ['Authorization' => "Bearer {$this->plainTextToken}"];
        $url = "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests";

        $firstResponse = $this->postJson($url, [], $headers)
            ->assertCreated();
        $firstRequestId = $firstResponse->json('data.request_id');

        $this->postJson($url, [], $headers)
            ->assertOk()
            ->assertJsonPath('data.request_id', $firstRequestId);
        $this->assertDatabaseCount('request_for_discount', 1);

        $this->travel(6)->minutes();
        $this->postJson($url, [], $headers)
            ->assertCreated();

        $this->assertDatabaseHas('request_for_discount', [
            'id' => $firstRequestId,
            'is_expire' => true,
            'expired_at' => $firstResponse->json('data.expires_at'),
        ]);
        $this->assertDatabaseCount('request_for_discount', 2);
    }

    public function test_scheduled_expiry_command_marks_requests_expired(): void
    {
        $this->travelTo(now()->startOfSecond());
        $response = $this->postJson(
            "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests",
            [],
            ['Authorization' => "Bearer {$this->plainTextToken}"]
        )->assertCreated();

        $this->travel(6)->minutes();
        $this->artisan('fuel-discounts:expire-requests')->assertExitCode(0);

        $this->assertDatabaseHas('request_for_discount', [
            'id' => $response->json('data.request_id'),
            'is_expire' => true,
            'expired_at' => $response->json('data.expires_at'),
        ]);
    }

    public function test_signed_request_can_be_redeemed_once_and_updates_used_quantity_and_history(): void
    {
        $this->travelTo(now()->startOfSecond());
        $headers = ['Authorization' => "Bearer {$this->plainTextToken}"];
        $qrResponse = $this->postJson(
            "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests",
            [],
            $headers
        )->assertCreated();
        $productId = DB::table('products')->insertGetId([
            'name' => 'Petrol',
            'category' => 'fuel',
        ]);
        DB::table('stations')->insert(['id' => 42, 'name' => 'Test Station']);
        $qrPayload = $qrResponse->json('data.qr_payload');

        $response = $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => $qrPayload,
            'product_id' => $productId,
            'station_id' => 42,
            'liters_consumed' => 4.5,
            'fuel_price' => 250,
        ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $this->customerId)
            ->assertJsonPath('data.product_name', 'Petrol')
            ->assertJsonPath('data.liters_consumed', 4.5)
            ->assertJsonPath('data.discount_rate_per_liter', 5)
            ->assertJsonPath('data.discount_amount', 22.5)
            ->assertJsonPath('data.fuel_price', 250)
            ->assertJsonPath('data.after_discount', 245)
            ->assertJsonPath('data.original_total', 1125)
            ->assertJsonPath('data.after_discount_total', 1102.5)
            ->assertJsonPath('data.qty_remaining', 12.5);

        $this->assertDatabaseHas('fuel_used', [
            'id' => $response->json('data.transaction_id'),
            'station_id' => 42,
            'fuel_price' => '250.00',
            'after_discount' => '245.00',
        ]);
        $this->assertDatabaseHas('fuel_discount_assignments', [
            'customer_id' => $this->customerId,
            'fuel_discount_id' => $this->fuelDiscountId,
            'qty_used' => 7.5,
        ]);
        $this->assertDatabaseHas('request_for_discount', [
            'id' => $qrResponse->json('data.request_id'),
            'is_expire' => true,
        ]);

        $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => $qrPayload,
            'product_id' => $productId,
            'liters_consumed' => 4.5,
            'fuel_price' => 250,
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'The fuel discount QR is invalid, expired, or already used.'
            );
        $this->assertDatabaseCount('fuel_used', 1);

        $this->withToken($this->plainTextToken)
            ->getJson('/api/loyalty/customers/fuel-transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.transaction_id', $response->json('data.transaction_id'))
            ->assertJsonPath('data.0.request_id', $qrResponse->json('data.request_id'))
            ->assertJsonPath('data.0.product_name', 'Petrol')
            ->assertJsonPath('data.0.liters_consumed', 4.5)
            ->assertJsonPath('data.0.discount_amount', 22.5);
    }

    public function test_fuel_transaction_rejects_bad_signatures_non_fuel_products_and_excess_quantity(): void
    {
        $qrResponse = $this->postJson(
            "/api/loyalty/customers/{$this->customerId}/fuel-discount-requests",
            [],
            ['Authorization' => "Bearer {$this->plainTextToken}"]
        )->assertCreated();
        $productId = DB::table('products')->insertGetId([
            'name' => 'Petrol',
            'category' => 'fuel',
        ]);
        $lubricantId = DB::table('products')->insertGetId([
            'name' => 'Engine Oil',
            'category' => 'lubricants',
        ]);
        $qrPayload = $qrResponse->json('data.qr_payload');
        $tamperedPayload = json_decode($qrPayload, true, 512, JSON_THROW_ON_ERROR);
        $tamperedPayload['customer_id']++;

        $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => json_encode($tamperedPayload, JSON_THROW_ON_ERROR),
            'product_id' => $productId,
            'liters_consumed' => 1,
            'fuel_price' => 250,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('qr_payload');

        $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => $qrPayload,
            'product_id' => $lubricantId,
            'liters_consumed' => 1,
            'fuel_price' => 250,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => $qrPayload,
            'product_id' => $productId,
            'liters_consumed' => 18,
            'fuel_price' => 250,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('liters_consumed');

        $this->postJson('/api/loyalty/fuel-transactions', [
            'qr_payload' => $qrPayload,
            'product_id' => $productId,
            'liters_consumed' => 1,
            'fuel_price' => 4,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fuel_price');

        $this->assertDatabaseCount('fuel_used', 0);
        $this->assertDatabaseHas('fuel_discount_assignments', [
            'customer_id' => $this->customerId,
            'fuel_discount_id' => $this->fuelDiscountId,
            'qty_used' => 3,
        ]);
    }

    public function test_fuel_transaction_history_requires_customer_token_and_only_returns_that_customers_records(): void
    {
        $this->getJson('/api/loyalty/customers/fuel-transactions')->assertUnauthorized();

        $otherCustomerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Another Customer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fuel_used')->insert([
            [
                'customer_id' => $this->customerId,
                'product_id' => 1,
                'liters_consumed' => 2,
                'fuel_price' => '100',
                'after_discount' => '95',
                'created_at' => now()->subDay(),
            ],
            [
                'customer_id' => $this->customerId,
                'product_id' => 1,
                'liters_consumed' => 3,
                'fuel_price' => '150',
                'after_discount' => '145',
                'created_at' => now(),
            ],
            [
                'customer_id' => $otherCustomerId,
                'product_id' => 1,
                'liters_consumed' => 9,
                'fuel_price' => '200',
                'after_discount' => '195',
                'created_at' => now(),
            ],
        ]);

        $historyResponse = $this->withToken($this->plainTextToken)
            ->getJson('/api/loyalty/customers/fuel-transactions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.customer_id', $this->customerId)
            ->assertJsonPath('data.0.liters_consumed', 3);
        $historyResponse
            ->assertJsonPath('header.customer_name', 'Test Customer')
            ->assertJsonPath('header.total_discount_count', 2)
            ->assertJsonPath('header.total_liters_consumed', 5)
            ->assertJsonPath('header.total_original_price', 650)
            ->assertJsonPath('header.total_after_discount', 625)
            ->assertJsonPath('header.total_discount_amount', 25)
            ->assertJsonPath('data.0.fuel_price', 150)
            ->assertJsonPath('data.0.after_discount', 145)
            ->assertJsonPath('data.0.original_total', 450)
            ->assertJsonPath('data.0.after_discount_total', 435);

        $today = now()->toDateString();
        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/fuel-transactions?from={$today}&to={$today}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.liters_consumed', 3)
            ->assertJsonPath('header.total_original_price', 450)
            ->assertJsonPath('header.total_after_discount', 435);

        $this->withToken($this->plainTextToken)
            ->getJson('/api/loyalty/customers/fuel-transactions?from=2026-12-05&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_dealer_fuel_transaction_history_needs_no_token_and_filters_all_customers_by_date(): void
    {
        DB::table('stations')->insert([
            ['id' => 42, 'name' => 'Station 42'],
            ['id' => 43, 'name' => 'Station 43'],
        ]);
        $otherCustomerId = DB::table('loyalty_customers')->insertGetId([
            'name' => 'Another Customer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('products')->insert([
            'id' => 1,
            'name' => 'Petrol',
            'category' => 'fuel',
        ]);
        DB::table('fuel_used')->insert([
            [
                'customer_id' => $this->customerId,
                'product_id' => 1,
                'station_id' => 42,
                'liters_consumed' => 2,
                'discount_rate_per_liter' => 5,
                'discount_amount' => 10,
                'fuel_price' => '100',
                'after_discount' => '95',
                'created_at' => '2026-12-01 10:00:00',
            ],
            [
                'customer_id' => $otherCustomerId,
                'product_id' => 1,
                'station_id' => 42,
                'liters_consumed' => 3,
                'discount_rate_per_liter' => 5,
                'discount_amount' => 15,
                'fuel_price' => '150',
                'after_discount' => '145',
                'created_at' => '2026-12-02 10:00:00',
            ],
            [
                'customer_id' => $this->customerId,
                'product_id' => 1,
                'station_id' => 43,
                'liters_consumed' => 4,
                'discount_rate_per_liter' => 5,
                'discount_amount' => 20,
                'fuel_price' => '200',
                'after_discount' => '195',
                'created_at' => '2026-12-03 10:00:00',
            ],
        ]);

        $this->getJson('/api/loyalty/fuel-transactions?station_id=42&from=2026-12-01&to=2026-12-02')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.station_id', 42)
            ->assertJsonPath('data.0.station_name', 'Station 42')
            ->assertJsonPath('data.0.customer_name', 'Another Customer')
            ->assertJsonPath('data.0.product_name', 'Petrol')
            ->assertJsonPath('data.0.original_total', 450)
            ->assertJsonPath('data.0.after_discount_total', 435)
            ->assertJsonPath('header.total_discount_count', 2)
            ->assertJsonPath('header.total_liters_consumed', 5)
            ->assertJsonPath('header.total_original_price', 650)
            ->assertJsonPath('header.total_after_discount', 625)
            ->assertJsonPath('header.total_discount_amount', 25);

        $this->getJson('/api/loyalty/fuel-transactions?station_id=43&from=2026-12-01&to=2026-12-03')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.station_id', 43)
            ->assertJsonPath('header.total_liters_consumed', 4);

        $this->getJson('/api/loyalty/fuel-transactions')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('station_id');

        $this->getJson('/api/loyalty/fuel-transactions?station_id=42&from=2026-12-03&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
