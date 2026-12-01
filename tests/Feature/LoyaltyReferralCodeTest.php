<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyReferralCodeTest extends TestCase
{
    private string $plainTextToken = 'customer-referral-code-test-token';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('player_id')->unique();
            $table->string('name');
            $table->string('phone')->unique();
            $table->string('email')->unique();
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
            $table->unsignedBigInteger('customer_id');
            $table->char('token_hash', 64)->unique();
            $table->string('name')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loyalty_customer_referral_codes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('referral_number', 100)->unique();
            $table->boolean('is_used')->default(false);
            $table->timestamps();
        });

        Schema::create('loyalty_customer_referral_code_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referral_code_id')->unique();
            $table->unsignedBigInteger('referrer_customer_id');
            $table->unsignedBigInteger('referred_customer_id')->unique();
            $table->timestamp('used_at');
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->string('status');
            $table->date('valid_to')->nullable();
            $table->string('coupon_for');
        });

        Schema::create('loyalty_customer_coupons', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('customer_id');
            $table->unsignedInteger('coupon_id');
            $table->string('is_used');
            $table->timestamp('assigned_at');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_customer_coupons');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('loyalty_customer_referral_code_usage_logs');
        Schema::dropIfExists('loyalty_customer_referral_codes');
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_each_referral_gets_a_new_single_use_code_and_usage_is_logged(): void
    {
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'player_id' => 'sponsor-player',
            'name' => 'Sponsor Customer',
            'phone' => '03000000001',
            'email' => 'sponsor@example.test',
            'password' => 'hashed-password',
            'device_id' => 'sponsor-device',
            'type' => 'new',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $this->plainTextToken),
            'name' => 'test',
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $firstResponse = $this->withToken($this->plainTextToken)
            ->postJson("/api/loyalty/customers/{$customerId}/referral-code");
        $firstResponse->assertCreated()
            ->assertJsonPath('data.customer_id', $customerId)
            ->assertJsonPath('data.is_used', false);
        $referralNumber = $firstResponse->json('data.referral_number');

        $secondResponse = $this->withToken($this->plainTextToken)
            ->postJson("/api/loyalty/customers/{$customerId}/referral-code")
            ->assertCreated()
            ->assertJsonPath('data.is_used', false);
        $secondReferralNumber = $secondResponse->json('data.referral_number');
        $this->assertNotSame($referralNumber, $secondReferralNumber);
        $this->assertSame(
            2,
            DB::table('loyalty_customer_referral_codes')
                ->where('customer_id', $customerId)
                ->count()
        );

        $registrationPayload = [
            'player_id' => 'referred-player-1',
            'name' => 'Referred Customer One',
            'phone' => '03000000002',
            'email' => 'referred1@example.test',
            'password' => 'secret123',
            'device_id' => 'referred-device-1',
            'type' => 'referral',
            'referral_number' => $referralNumber,
        ];

        $this->postJson('/api/loyalty/customers/register', $registrationPayload)
            ->assertCreated();
        $this->assertDatabaseHas('loyalty_customer_referral_codes', [
            'customer_id' => $customerId,
            'referral_number' => $referralNumber,
            'is_used' => true,
        ]);

        $registrationPayload['player_id'] = 'referred-player-2';
        $registrationPayload['name'] = 'Referred Customer Two';
        $registrationPayload['phone'] = '03000000003';
        $registrationPayload['email'] = 'referred2@example.test';
        $registrationPayload['device_id'] = 'referred-device-2';

        $this->postJson('/api/loyalty/customers/register', $registrationPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('referral_number');

        $registrationPayload['referral_number'] = $secondReferralNumber;

        $this->postJson('/api/loyalty/customers/register', $registrationPayload)
            ->assertCreated();

        $this->assertDatabaseHas('loyalty_customer_referral_code_usage_logs', [
            'referral_code_id' => DB::table('loyalty_customer_referral_codes')
                ->where('referral_number', $referralNumber)
                ->value('id'),
            'referrer_customer_id' => $customerId,
            'referred_customer_id' => 2,
        ]);
        $this->assertDatabaseHas('loyalty_customer_referral_code_usage_logs', [
            'referral_code_id' => DB::table('loyalty_customer_referral_codes')
                ->where('referral_number', $secondReferralNumber)
                ->value('id'),
            'referrer_customer_id' => $customerId,
            'referred_customer_id' => 3,
        ]);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}/referral-history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'referred_customer_id' => 2,
                'referred_customer_name' => 'Referred Customer One',
                'referral_number' => $referralNumber,
            ])
            ->assertJsonFragment([
                'referred_customer_id' => 3,
                'referred_customer_name' => 'Referred Customer Two',
                'referral_number' => $secondReferralNumber,
            ]);
    }
}
