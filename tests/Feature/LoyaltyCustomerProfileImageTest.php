<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyCustomerProfileImageTest extends TestCase
{
    private string $plainTextToken = 'customer-profile-image-test-token';
    private array $uploadedPaths = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_customers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('player_id')->unique();
            $table->string('name', 150);
            $table->string('phone', 30)->unique();
            $table->string('email', 191)->unique();
            $table->boolean('is_verified')->default(true);
            $table->string('company', 45)->nullable();
            $table->string('password');
            $table->string('device_id', 191)->unique();
            $table->string('type');
            $table->string('referral_number', 100)->nullable();
            $table->string('status');
            $table->string('profile')->nullable();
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
    }

    protected function tearDown(): void
    {
        foreach ($this->uploadedPaths as $path) {
            File::delete(public_path($path));
        }

        Schema::dropIfExists('loyalty_customer_access_tokens');
        Schema::dropIfExists('loyalty_customers');

        parent::tearDown();
    }

    public function test_customer_can_upload_profile_image_and_customer_details_return_its_public_url(): void
    {
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'player_id' => 'profile-image-player',
            'name' => 'Profile Image Customer',
            'phone' => '03000000001',
            'email' => 'profile-image@example.test',
            'password' => 'hashed-password',
            'device_id' => 'profile-image-device',
            'type' => 'new',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('loyalty_customer_access_tokens')->insert([
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $this->plainTextToken),
            'expires_at' => now()->addDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->withToken($this->plainTextToken)
            ->post(
                "/api/loyalty/customers/{$customerId}/profile-image",
                [
                    '_method' => 'PUT',
                    'profile' => UploadedFile::fake()->image('customer-profile.png'),
                ]
            )
            ->assertOk()
            ->assertJsonPath('success', true);

        $profileUrl = $response->json('data.profile');
        $profilePath = 'uploads/profile/' . basename(parse_url($profileUrl, PHP_URL_PATH));
        $this->uploadedPaths[] = $profilePath;

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'profile' => $profilePath,
        ]);
        $this->assertFileExists(public_path($profilePath));

        $this->withToken($this->plainTextToken)
            ->postJson("/api/loyalty/customers/{$customerId}/details")
            ->assertOk()
            ->assertJsonPath('data.profile', $profileUrl);

        $this->withToken($this->plainTextToken)
            ->getJson("/api/loyalty/customers/{$customerId}")
            ->assertOk()
            ->assertJsonPath('data.profile', $profileUrl);
    }

    public function test_profile_image_upload_requires_customer_token(): void
    {
        $customerId = DB::table('loyalty_customers')->insertGetId([
            'player_id' => 'profile-image-player',
            'name' => 'Profile Image Customer',
            'phone' => '03000000001',
            'email' => 'profile-image@example.test',
            'password' => 'hashed-password',
            'device_id' => 'profile-image-device',
            'type' => 'new',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post(
            "/api/loyalty/customers/{$customerId}/profile-image",
            [
                '_method' => 'PUT',
                'profile' => UploadedFile::fake()->image('customer-profile.png'),
            ]
        )->assertUnauthorized();

        $this->assertDatabaseHas('loyalty_customers', [
            'id' => $customerId,
            'profile' => null,
        ]);
    }
}
