<?php

namespace Tests\Feature;

use App\Mail\LoyaltyCustomerDeviceRegistrationOtp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyCustomerDeviceRegistrationTest extends TestCase
{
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

        Mail::fake();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_customer_email_otps');
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_can_register_new_device_after_email_otp_and_old_tokens_are_revoked(): void
    {
        $customerId = $this->createCustomer();
        $email = 'device-customer@example.test';
        $phone = '03000000001';
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', 'old-device-session-token'),
            'name' => 'old device',
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/loyalty/customers/device-registration-otp', [
            'email' => $email,
            'phone' => $phone,
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $otpRecord = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'device_registration')
            ->first();
        $this->assertNotNull($otpRecord);
        Mail::assertSent(
            LoyaltyCustomerDeviceRegistrationOtp::class,
            fn (LoyaltyCustomerDeviceRegistrationOtp $mail) => $mail->otp === $otpRecord->otp
        );

        $this->putJson('/api/loyalty/customers/register-device', [
            'device_id' => 'new-customer-device',
            'otp' => $otpRecord->otp,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $customerId)
            ->assertJsonPath('data.device_id', 'new-customer-device');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'device_id' => 'new-customer-device',
        ]);
        $this->assertDatabaseMissing('loyalty_customer_access_tokens', [
            'customer_id' => $customerId,
        ]);
        $this->assertDatabaseHas('loyalty_customer_email_otps', [
            'id' => $otpRecord->id,
            'is_used' => true,
        ]);
    }

    public function test_otp_is_only_sent_for_matching_customer_details_without_disclosing_account_existence(): void
    {
        $this->createCustomer();

        $this->postJson('/api/loyalty/customers/device-registration-otp', [
            'email' => 'device-customer@example.test',
            'phone' => 'wrong-phone',
        ])
            ->assertOk()
            ->assertJsonPath(
                'message',
                'If an active verified customer matches these details, a device registration OTP has been sent.'
            );

        $this->assertDatabaseCount('loyalty_customer_email_otps', 0);
        Mail::assertNothingSent();
    }

    public function test_wrong_expired_and_already_registered_device_ids_cannot_be_used(): void
    {
        $customerId = $this->createCustomer();
        $this->createCustomer([
            'player_id' => 'other-player',
            'name' => 'Other Customer',
            'phone' => '03000000002',
            'email' => 'other-device-customer@example.test',
            'device_id' => 'already-registered-device',
        ]);

        $email = 'device-customer@example.test';
        $phone = '03000000001';
        $this->postJson('/api/loyalty/customers/device-registration-otp', [
            'email' => $email,
            'phone' => $phone,
        ])->assertOk();
        $otpRecord = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'device_registration')
            ->first();

        $payload = [
            'device_id' => 'new-customer-device',
            'otp' => '0000' === $otpRecord->otp ? '0001' : '0000',
        ];
        $this->putJson('/api/loyalty/customers/register-device', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The OTP is invalid or expired.');

        DB::table('loyalty_customer_email_otps')
            ->where('id', $otpRecord->id)
            ->update(['created_at' => now()->subMinutes(11)]);
        $payload['otp'] = $otpRecord->otp;
        $this->putJson('/api/loyalty/customers/register-device', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The OTP is invalid or expired.');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'device_id' => 'old-customer-device',
        ]);
    }

    public function test_new_device_id_must_not_be_registered_to_another_customer(): void
    {
        $customerId = $this->createCustomer();
        $this->createCustomer([
            'player_id' => 'other-player',
            'name' => 'Other Customer',
            'phone' => '03000000002',
            'email' => 'other-device-customer@example.test',
            'device_id' => 'already-registered-device',
        ]);

        $email = 'device-customer@example.test';
        $phone = '03000000001';
        $this->postJson('/api/loyalty/customers/device-registration-otp', [
            'email' => $email,
            'phone' => $phone,
        ])->assertOk();
        $otp = DB::table('loyalty_customer_email_otps')
            ->where('email', $email)
            ->where('purpose', 'device_registration')
            ->value('otp');

        $this->putJson('/api/loyalty/customers/register-device', [
            'device_id' => 'already-registered-device',
            'otp' => $otp,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('device_id');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'device_id' => 'old-customer-device',
        ]);
    }

    private function createCustomer(array $overrides = []): int
    {
        return DB::table('loyalty_customers')->insertGetId(array_merge([
            'player_id' => 'device-player',
            'name' => 'Device Customer',
            'phone' => '03000000001',
            'email' => 'device-customer@example.test',
            'is_verified' => true,
            'company' => null,
            'password' => 'hashed-password',
            'device_id' => 'old-customer-device',
            'type' => 'new',
            'referral_number' => null,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
