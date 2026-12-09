<?php

namespace Tests\Feature;

use App\Mail\LoyaltyCustomerEmailOtp;
use App\Mail\LoyaltyCustomerPasswordResetOtp;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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
            $table->boolean('is_verified')->default(true);
            $table->string('company')->nullable();
            $table->string('profile')->nullable();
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

        Schema::create('loyalty_customer_email_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191);
            $table->char('otp', 4);
            $table->string('purpose', 32)->default('email_verification');
            $table->boolean('is_used')->default(false);
            $table->boolean('is_expired')->default(false);
            $table->longText('registration_data')->nullable();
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
        Schema::create('fuel_discount', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('discountqty', 12, 2);
            $table->decimal('discount_rate_per_liter', 12, 2);
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('fuel_discount_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('fuel_discount_id');
            $table->decimal('qty_assigned', 12, 2);
            $table->decimal('qty_used', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['customer_id', 'fuel_discount_id']);
        });

        Mail::fake();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('loyalty_customer_coupons');
        Schema::dropIfExists('fuel_discount_assignments');
        Schema::dropIfExists('fuel_discount');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('loyalty_customer_referral_code_usage_logs');
        Schema::dropIfExists('loyalty_customer_referral_codes');
        Schema::dropIfExists('loyalty_customer_email_otps');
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

        $unusedResponse = $this->withToken($this->plainTextToken)
            ->postJson("/api/loyalty/customers/{$customerId}/referral-code")
            ->assertCreated()
            ->assertJsonPath('data.is_used', false);
        $unusedReferralNumber = $unusedResponse->json('data.referral_number');

        $this->assertSame(
            3,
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

        $this->registerAndVerifyCustomer($registrationPayload);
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

        $this->registerAndVerifyCustomer($registrationPayload);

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
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment([
                'referred_customer_id' => 2,
                'referred_customer_name' => 'Referred Customer One',
                'referral_number' => $referralNumber,
            ])
            ->assertJsonFragment([
                'referred_customer_id' => 3,
                'referred_customer_name' => 'Referred Customer Two',
                'referral_number' => $secondReferralNumber,
            ])
            ->assertJsonFragment([
                'referred_customer_id' => null,
                'referral_number' => $unusedReferralNumber,
                'is_used' => false,
            ]);
    }

    public function test_resending_expires_old_otp_and_customer_must_verify_before_login(): void
    {
        $email = 'otp-customer@example.test';
        $password = 'secret123';
        $deviceId = 'otp-device';

        $this->postJson('/api/loyalty/customers/register', [
            'player_id' => 'otp-player',
            'name' => 'OTP Customer',
            'phone' => '03000000004',
            'email' => $email,
            'password' => $password,
            'device_id' => $deviceId,
            'type' => 'new',
        ])
            ->assertAccepted()
            ->assertJsonPath('email_verification_required', true)
            ->assertJsonPath('email', $email);

        $this->assertDatabaseMissing('loyalty_customers', ['email' => $email]);
        $oldOtp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->value('otp');

        $this->postJson('/api/loyalty/customers/login', [
            'identifier' => $email,
            'password' => $password,
            'device_id' => $deviceId,
        ])
            ->assertUnauthorized();

        $this->postJson('/api/loyalty/customers/resend-otp', ['email' => $email])
            ->assertOk();
        $this->assertDatabaseHas('loyalty_customer_email_otps', [
            'email' => $email,
            'otp' => $oldOtp,
            'is_expired' => true,
        ]);

        $this->postJson('/api/loyalty/customers/verify-email', [
            'email' => $email,
            'otp' => $oldOtp,
        ])->assertUnprocessable();

        $currentOtp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('is_expired', false)
            ->value('otp');
        DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('otp', $currentOtp)
            ->update(['created_at' => now()->subMinutes(11)]);

        $this->postJson('/api/loyalty/customers/verify-email', [
            'email' => $email,
            'otp' => $currentOtp,
        ])->assertUnprocessable();
        $this->assertDatabaseHas('loyalty_customer_email_otps', [
            'email' => $email,
            'otp' => $currentOtp,
            'is_expired' => true,
        ]);

        $this->postJson('/api/loyalty/customers/resend-otp', ['email' => $email])
            ->assertOk();
        $validOtp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('is_expired', false)
            ->value('otp');

        $this->postJson('/api/loyalty/customers/verify-email', [
            'email' => $email,
            'otp' => $validOtp,
        ])
            ->assertOk()
            ->assertJsonPath('is_verified', true);

        $customerId = DB::table('loyalty_customers')->where('email', $email)->value('id');
        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'is_verified' => true,
        ]);

        $this->postJson('/api/loyalty/customers/login', [
            'identifier' => $email,
            'password' => $password,
            'device_id' => $deviceId,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        Mail::assertSent(LoyaltyCustomerEmailOtp::class, 3);
    }

    public function test_dashboard_customer_creation_waits_for_email_verification(): void
    {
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
            $table->boolean('create');
            $table->boolean('read');
            $table->boolean('update');
            $table->boolean('delete');
        });
        DB::table('roles')->insert(['id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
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
            'delete' => false,
        ]);

        $user = new User();
        $user->forceFill([
            'id' => 1,
            'email' => 'customer-admin@example.test',
            'full_name' => 'Customer Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;
        $this->actingAs($user);

        $activeFuelDiscountId = DB::table('fuel_discount')->insertGetId([
            'discountqty' => 15,
            'discount_rate_per_liter' => 2,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fuel_discount')->insert([
            'discountqty' => 25,
            'discount_rate_per_liter' => 3,
            'status' => 'inactive',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $email = 'dashboard-customer@example.test';
        $this->postJson('/api/loyalty/customers', [
            'player_id' => 'dashboard-player',
            'name' => 'Dashboard Customer',
            'phone' => '03000000005',
            'email' => $email,
            'password' => 'secret123',
            'device_id' => 'dashboard-device',
            'type' => 'new',
        ])
            ->assertAccepted()
            ->assertJsonPath('email_verification_required', true);

        Mail::assertSent(LoyaltyCustomerEmailOtp::class, 1);
        $this->assertDatabaseMissing('loyalty_customers', ['email' => $email]);
        $otp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('is_expired', false)
            ->value('otp');

        $this->postJson('/api/loyalty/customers/verify-email', [
            'email' => $email,
            'otp' => $otp,
        ])->assertOk();

        $this->assertDatabaseHas('loyalty_customers', [
            'email' => $email,
            'is_verified' => true,
        ]);
        $customerId = DB::table('loyalty_customers')->where('email', $email)->value('id');
        $this->assertDatabaseHas('fuel_discount_assignments', [
            'customer_id' => $customerId,
            'fuel_discount_id' => $activeFuelDiscountId,
            'qty_assigned' => 15,
            'qty_used' => 0,
        ]);
        $this->assertDatabaseCount('fuel_discount_assignments', 1);
    }

    public function test_device_less_customer_can_login_with_empty_id_or_bind_a_device_on_login(): void
    {
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'player_id' => 'google-play-test',
            'name' => 'Google Play',
            'phone' => '',
            'email' => 'test@gmail.com',
            'is_verified' => true,
            'company' => 'Google Play',
            'profile' => null,
            'password' => Hash::make('11223344'),
            'device_id' => '',
            'type' => 'new',
            'referral_number' => null,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/customers/login', [
            'identifier' => 'test@gmail.com',
            'password' => '11223344',
            'device_id' => '',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson('/api/loyalty/customers/login', [
            'identifier' => 'test@gmail.com',
            'password' => '11223344',
            'device_id' => 'google-play-test-device',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'device_id' => 'google-play-test-device',
        ]);
    }

    public function test_customer_can_reset_password_with_email_phone_and_otp(): void
    {
        $email = 'password-reset@example.test';
        $phone = '03000000006';
        $deviceId = 'password-reset-device';

        DB::table('loyalty_customers')->insert([
            'player_id' => 'password-reset-player',
            'name' => 'Password Reset Customer',
            'phone' => $phone,
            'email' => $email,
            'is_verified' => true,
            'password' => Hash::make('old-password'),
            'device_id' => $deviceId,
            'type' => 'new',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/customers/forgot-password', [
            'email' => $email,
            'phone' => '03000000099',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('loyalty_customer_email_otps', [
            'email' => $email,
            'purpose' => 'password_reset',
        ]);

        $this->postJson('/api/loyalty/customers/forgot-password', [
            'email' => $email,
            'phone' => $phone,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'password_reset')
            ->where('is_expired', false)
            ->value('otp');

        DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'password_reset')
            ->update(['created_at' => now()->subMinutes(11)]);

        $this->postJson('/api/loyalty/customers/reset-password', [
            'email' => $email,
            'phone' => $phone,
            'otp' => $otp,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnprocessable();

        $this->postJson('/api/loyalty/customers/forgot-password', [
            'email' => $email,
            'phone' => $phone,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'password_reset')
            ->where('is_expired', false)
            ->value('otp');

        Mail::assertSent(LoyaltyCustomerPasswordResetOtp::class, 2);
        Mail::assertSent(LoyaltyCustomerPasswordResetOtp::class, function ($mail) use ($otp) {
            return $mail->otp === $otp && strpos($mail->render(), $otp) !== false;
        });

        $wrongOtp = $otp === '0000' ? '0001' : '0000';
        $this->postJson('/api/loyalty/customers/reset-password', [
            'email' => $email,
            'phone' => $phone,
            'otp' => $wrongOtp,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnprocessable();

        $this->postJson('/api/loyalty/customers/reset-password', [
            'email' => $email,
            'phone' => $phone,
            'otp' => $otp,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson('/api/loyalty/customers/login', [
            'identifier' => $email,
            'password' => 'new-password',
            'device_id' => $deviceId,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('loyalty_customer_email_otps', [
            'email' => $email,
            'purpose' => 'password_reset',
            'is_used' => true,
        ]);
    }

    private function registerAndVerifyCustomer(array $payload): void
    {
        $this->postJson('/api/loyalty/customers/register', $payload)
            ->assertAccepted();

        $otp = DB::table('loyalty_customer_email_otps')
            ->where('email', $payload['email'])
            ->where('is_expired', false)
            ->value('otp');

        $this->postJson('/api/loyalty/customers/verify-email', [
            'email' => $payload['email'],
            'otp' => $otp,
        ])->assertOk();
    }
}
