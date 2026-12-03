<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyCustomerProfileUpdateTest extends TestCase
{
    private string $plainTextToken = 'customer-profile-update-test-token';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('phone')->unique();
            $table->string('email')->unique();
            $table->boolean('is_verified')->default(true);
            $table->string('company')->nullable();
            $table->string('password');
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
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_can_update_own_name_phone_company_and_email_without_email_verification(): void
    {
        $customerId = $this->createCustomer();

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'password' => 'customer-password',
                'name' => 'Updated Customer',
                'phone' => '03009998877',
                'company' => 'New Company',
                'email' => 'updated@example.test',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Updated Customer')
            ->assertJsonPath('data.phone', '03009998877')
            ->assertJsonPath('data.company', 'New Company')
            ->assertJsonPath('data.email', 'updated@example.test');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'name' => 'Updated Customer',
            'phone' => '03009998877',
            'company' => 'New Company',
            'email' => 'updated@example.test',
            'is_verified' => true,
        ]);
    }

    public function test_customer_cannot_update_another_customers_profile_or_use_duplicate_email(): void
    {
        $customerId = $this->createCustomer();
        $otherCustomerId = $this->createCustomer([
            'name' => 'Other Customer',
            'phone' => '03000000002',
            'email' => 'other@example.test',
        ]);

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$otherCustomerId}/profile", [
                'password' => 'customer-password',
                'name' => 'Attempted Update',
            ])
            ->assertUnauthorized();

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'password' => 'customer-password',
                'email' => 'other@example.test',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
        ]);
    }

    public function test_profile_update_requires_at_least_one_field_and_validates_email(): void
    {
        $customerId = $this->createCustomer();

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'password' => 'customer-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('profile');

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'password' => 'customer-password',
                'email' => 'not-an-email',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'name' => 'Should Not Save',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->withToken($this->plainTextToken)
            ->putJson("/api/loyalty/customers/{$customerId}/profile", [
                'password' => 'wrong-password',
                'name' => 'Should Not Save',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'name' => 'Test Customer',
        ]);
    }

    private function createCustomer(array $overrides = []): int
    {
        $customerId = DB::table('loyalty_customers')->insertGetId(array_merge([
            'name' => 'Test Customer',
            'phone' => '03000000001',
            'email' => 'customer@example.test',
            'company' => 'Old Company',
            'password' => Hash::make('customer-password'),
            'status' => 'active',
            'is_verified' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        if (!empty($overrides)) {
            return $customerId;
        }

        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $this->plainTextToken),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $customerId;
    }
}
