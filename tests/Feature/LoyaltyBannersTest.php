<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyBannersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('loyalty_banners', function (Blueprint $table) {
            $table->id();
            $table->string('image_path');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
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
        foreach (DB::table('loyalty_banners')->pluck('image_path') as $imagePath) {
            $fullPath = public_path($imagePath);
            if (is_file($fullPath)) {
                unlink($fullPath);
            }
        }

        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('loyalty_banners');

        parent::tearDown();
    }

    public function test_public_banner_api_returns_only_active_banners_without_authentication(): void
    {
        DB::table('loyalty_banners')->insert([
            [
                'image_path' => 'uploads/banners/active.png',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'image_path' => 'uploads/banners/inactive.png',
                'status' => 'inactive',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->getJson('/api/loyalty/banners')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.image_url', asset('uploads/banners/active.png'));
    }

    public function test_admin_can_upload_a_banner_to_the_public_uploads_folder(): void
    {
        $this->authenticateAdmin();
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII=',
            true
        );

        $response = $this->withHeader('Accept', 'application/json')
            ->post('/api/loyalty/banners', [
                'image' => UploadedFile::fake()->createWithContent('banner.png', $png),
                'status' => 'inactive',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'inactive');

        $imagePath = parse_url($response->json('data.image_url'), PHP_URL_PATH);
        $this->assertFileExists(public_path(ltrim($imagePath, '/')));
        $this->assertDatabaseHas('loyalty_banners', [
            'image_path' => ltrim($imagePath, '/'),
            'status' => 'inactive',
        ]);
    }

    public function test_admin_can_open_the_banner_management_screen(): void
    {
        $this->authenticateAdmin();

        $this->get('/loyalty-banners')
            ->assertOk()
            ->assertSee('Loyalty Banners')
            ->assertSee('Add Banner');
    }

    public function test_admin_can_change_banner_status(): void
    {
        $this->authenticateAdmin();
        $bannerId = DB::table('loyalty_banners')->insertGetId([
            'image_path' => 'uploads/banners/active.png',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->patchJson("/api/loyalty/banners/{$bannerId}/status", [
            'status' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Banner status updated successfully.');

        $this->assertDatabaseHas('loyalty_banners', [
            'id' => $bannerId,
            'status' => 'inactive',
        ]);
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
            'email' => 'banner-admin@example.com',
            'full_name' => 'Banner Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;

        $this->actingAs($user);
    }
}
