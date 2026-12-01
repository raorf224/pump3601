<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductSetupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->string('category');
            $table->string('description', 255)->nullable();
            $table->string('unit', 20);
            $table->integer('stationrow_id')->nullable();
            $table->integer('station_id')->nullable();
            $table->string('sub_category', 45)->nullable();
            $table->string('image', 45)->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('products')) {
            foreach (DB::table('products')->pluck('image') as $imagePath) {
                if ($imagePath) {
                    $fullPath = public_path($imagePath);
                    if (File::exists($fullPath)) {
                        File::delete($fullPath);
                    }
                }
            }
            Schema::dropIfExists('products');
        }

        parent::tearDown();
    }

    public function test_existing_product_payload_works_without_optional_fields(): void
    {
        $this->postJson('/api/createproducts', [
            'name' => 'Legacy Product',
            'category' => 'lubricants',
            'description' => 'Existing product payload',
            'unit' => 'bottle',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Product created successfully');

        $productId = DB::table('products')->value('id');
        $this->getJson("/api/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('name', 'Legacy Product');
        $this->getJson('/api/products/lubricants')
            ->assertOk()
            ->assertJsonPath('0.name', 'Legacy Product');

        $this->assertDatabaseHas('products', [
            'name' => 'Legacy Product',
            'sub_category' => null,
            'image' => null,
        ]);
    }

    public function test_product_setup_screen_has_optional_fields_and_edit_modal(): void
    {
        $user = new User();
        $user->forceFill([
            'id' => 1,
            'email' => 'product-admin@example.com',
            'full_name' => 'Product Admin',
            'role' => 'admin',
        ]);
        $user->exists = true;
        $this->actingAs($user);

        $this->get('/products-setup')
            ->assertOk()
            ->assertSee('Sub-category (optional)')
            ->assertSee('Product image (optional)')
            ->assertSee('Diesel Engine Oil SAE 50')
            ->assertSee('Edit Product');
    }

    public function test_lubricant_category_endpoint_returns_subcategory_and_image_and_can_filter(): void
    {
        DB::table('products')->insert([
            [
                'name' => 'Petrol Engine Oil 10W-40',
                'category' => 'lubricants',
                'description' => 'Petrol oil',
                'unit' => 'bottle',
                'sub_category' => 'Petrol Engine Oil',
                'image' => 'uploads/products/petrol-oil.png',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Motor Cycle Oil 20W-50',
                'category' => 'lubricants',
                'description' => 'Motorcycle oil',
                'unit' => 'bottle',
                'sub_category' => 'Motor Cycle Oil',
                'image' => 'cycle-oil.png',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Diesel Engine Oil',
                'category' => 'lubricants',
                'description' => 'Diesel oil',
                'unit' => 'bottle',
                'sub_category' => 'Diesel Engine Oil',
                'image' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Diesel Engine Oil SAE 50',
                'category' => 'lubricants',
                'description' => 'Diesel SAE 50 oil',
                'unit' => 'bottle',
                'sub_category' => 'Diesel Engine Oil SAE 50',
                'image' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->getJson('/api/products/lubricants')
            ->assertOk()
            ->assertJsonCount(4)
            ->assertJsonFragment([
                'sub_category' => 'Petrol Engine Oil',
                'image' => 'uploads/products/petrol-oil.png',
            ]);

        $filteredResponse = $this->getJson(
            '/api/products/lubricants?sub_category=' . urlencode('Petrol Engine Oil')
        );
        $filteredResponse
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Petrol Engine Oil 10W-40')
            ->assertJsonPath('0.sub_category', 'Petrol Engine Oil');

        $this->assertStringEndsWith(
            '/uploads/products/petrol-oil.png',
            $filteredResponse->json('0.image_url')
        );

        $dieselResponse = $this->get('/api/products/lubricants?sub_category=diesel%20engine');
        $dieselResponse
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['name' => 'Diesel Engine Oil'])
            ->assertJsonFragment(['name' => 'Diesel Engine Oil SAE 50']);

        $this->getJson('/api/products/lubricants?sub_category=unknown')
            ->assertNotFound();
    }

    public function test_product_image_and_subcategory_can_be_created_and_edited(): void
    {
        $this->post('/api/createproducts', [
            'name' => 'Engine Oil',
            'category' => 'lubricants',
            'description' => 'Premium oil',
            'unit' => 'bottle',
            'sub_category' => 'Petrol Engine Oil',
            'image' => UploadedFile::fake()->image('engine-oil.png'),
        ])
            ->assertCreated();

        $product = DB::table('products')->first();
        $originalImagePath = $product->image;
        $this->assertSame('Petrol Engine Oil', $product->sub_category);
        $this->assertStringStartsWith('uploads/products/', $originalImagePath);
        $this->assertFileExists(public_path($originalImagePath));

        $this->postJson("/api/updateproducts/{$product->id}", [
            'name' => 'Engine Oil Updated',
            'category' => 'lubricants',
            'description' => 'Updated description',
            'unit' => 'bottle',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Product updated successfully');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Engine Oil Updated',
            'sub_category' => 'Petrol Engine Oil',
            'image' => $originalImagePath,
        ]);
        $this->assertFileExists(public_path($originalImagePath));

        $this->post("/api/updateproducts/{$product->id}", [
            'name' => 'Engine Oil Updated',
            'category' => 'lubricants',
            'description' => 'Updated description',
            'unit' => 'bottle',
            'sub_category' => 'Motor Cycle Oil',
            'image' => UploadedFile::fake()->image('replacement.png'),
        ])
            ->assertOk();

        $replacementImagePath = DB::table('products')->where('id', $product->id)->value('image');
        $this->assertNotSame($originalImagePath, $replacementImagePath);
        $this->assertFileExists(public_path($replacementImagePath));
        $this->assertFileDoesNotExist(public_path($originalImagePath));
    }
}
