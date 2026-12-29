<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LubePaidPaymentEntryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('lube_documents', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('shift_id');
            $table->string('doc_type');
            $table->unsignedInteger('account_id')->nullable();
            $table->string('invoice_no')->nullable();
            $table->dateTime('date');
            $table->string('payment_status');
            $table->string('uploads')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('created_by');
            $table->timestamps();
        });
        Schema::create('lube_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('document_id');
            $table->unsignedInteger('product_id');
            $table->decimal('qty', 10, 2);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->decimal('line_amount', 14, 2)->storedAs('qty * unit_price');
            $table->decimal('tax_amount', 14, 2)->storedAs('(qty * unit_price) * tax_percent / 100');
            $table->timestamps();
        });
        Schema::create('lube_inventory', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 14, 2);
            $table->decimal('avg_buying_price', 14, 2);
            $table->decimal('total_purchased', 14, 2);
            $table->decimal('total_sold', 14, 2);
            $table->date('last_updated');
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('stationrow_id')->nullable();
            $table->timestamps();
        });
        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('category');
        });
        Schema::create('lube_inventory_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('inventory_id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id');
            $table->string('change_type');
            $table->decimal('old_quantity', 14, 2);
            $table->decimal('new_quantity', 14, 2);
            $table->decimal('old_price', 14, 2);
            $table->decimal('new_price', 14, 2);
            $table->decimal('quantity_changed', 14, 2);
            $table->unsignedInteger('document_id')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('lubricant_layer', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('product_id');
            $table->decimal('buying_price', 14, 2);
            $table->decimal('qty', 14, 2);
            $table->decimal('remaining_qty', 14, 2);
            $table->date('purchase_date');
            $table->unsignedInteger('purchase_line_id')->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('lubricant_sales_layer', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('lubricant_layer_id');
            $table->unsignedInteger('lube_line_id');
            $table->decimal('qty', 14, 2);
            $table->decimal('ammount', 14, 2);
            $table->timestamps();
        });
        Schema::create('ammount_paid', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('oil_purchase_id')->nullable();
            $table->unsignedInteger('lube_id')->nullable();
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedInteger('shift_id');
            $table->string('type');
            $table->string('method');
            $table->decimal('ammount', 14, 2);
            $table->dateTime('date');
            $table->decimal('total_ammount', 14, 2);
            $table->timestamp('created_at')->nullable();
            $table->unsignedInteger('stationrow_id')->nullable();
            $table->unsignedInteger('station_id')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('lube_documents')) {
            foreach (DB::table('lube_documents')->whereNotNull('uploads')->pluck('uploads') as $uploadPath) {
                $absolutePath = public_path($uploadPath);
                if (is_file($absolutePath)) {
                    unlink($absolutePath);
                }
            }
        }

        Schema::dropIfExists('ammount_paid');
        Schema::dropIfExists('lubricant_sales_layer');
        Schema::dropIfExists('lubricant_layer');
        Schema::dropIfExists('lube_inventory_logs');
        Schema::dropIfExists('lube_inventory');
        Schema::dropIfExists('products');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('lube_lines');
        Schema::dropIfExists('lube_documents');

        parent::tearDown();
    }

    public function test_paid_document_creates_cash_debit_payment_entry_with_document_date(): void
    {
        $this->seedInventoryLayers([[5, 30], [5, 40]]);

        $this->postJson('/api/lubes', [
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'account_id' => 17,
            'invoice_no' => 'LUBE-PAID-1',
            'date' => '2026-12-29 12:30:00',
            'payment_status' => 'paid',
            'created_by' => 9,
            'lines' => [
                [
                    'product_id' => 3,
                    'qty' => 2,
                    'unit_price' => 50,
                    'tax_percent' => 10,
                ],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('id', 1);

        $this->assertDatabaseHas('ammount_paid', [
            'lube_id' => 1,
            'account_id' => null,
            'shift_id' => 476,
            'type' => 'debit',
            'method' => 'cash',
            'ammount' => 110,
            'date' => '2026-12-29 12:30:00',
            'total_ammount' => 110,
        ]);
    }

    public function test_unpaid_document_does_not_create_payment_entry(): void
    {
        $this->seedInventoryLayers([[5, 30]]);

        $this->postJson('/api/lubes', [
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'account_id' => 17,
            'invoice_no' => 'LUBE-UNPAID-1',
            'date' => '2026-12-29 12:30:00',
            'payment_status' => 'not_paid',
            'created_by' => 9,
            'lines' => [
                [
                    'product_id' => 3,
                    'qty' => 2,
                    'unit_price' => 50,
                    'tax_percent' => 10,
                ],
            ],
        ])
            ->assertCreated();

        $this->assertDatabaseCount('ammount_paid', 0);
    }

    public function test_sale_consumes_oldest_fifo_layers_and_records_cost_per_lube_line(): void
    {
        $this->seedInventoryLayers([[5, 30], [4, 40]]);

        $this->postJson('/api/lubes', [
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'account_id' => 17,
            'date' => '2026-12-29',
            'payment_status' => 'not_paid',
            'created_by' => 9,
            'lines' => [
                ['product_id' => 3, 'qty' => 6, 'unit_price' => 70, 'tax_percent' => 0],
            ],
        ])->assertCreated();

        $lineId = DB::table('lube_lines')->where('document_id', 1)->value('id');
        $layers = DB::table('lubricant_layer')->orderBy('id')->get();

        $this->assertEquals(0, $layers[0]->remaining_qty);
        $this->assertEquals(3, $layers[1]->remaining_qty);
        $this->assertDatabaseHas('lubricant_sales_layer', [
            'lubricant_layer_id' => $layers[0]->id,
            'lube_line_id' => $lineId,
            'qty' => 5,
            'ammount' => 150,
        ]);
        $this->assertDatabaseHas('lubricant_sales_layer', [
            'lubricant_layer_id' => $layers[1]->id,
            'lube_line_id' => $lineId,
            'qty' => 1,
            'ammount' => 40,
        ]);
        $this->assertDatabaseHas('lube_inventory', [
            'station_id' => 42,
            'product_id' => 3,
            'quantity' => 3,
        ]);
    }

    public function test_sale_with_insufficient_fifo_stock_rolls_back_document_and_layers(): void
    {
        $this->seedInventoryLayers([[5, 30]]);

        $this->postJson('/api/lubes', [
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'sale',
            'account_id' => 17,
            'date' => '2026-12-29',
            'payment_status' => 'not_paid',
            'created_by' => 9,
            'lines' => [
                ['product_id' => 3, 'qty' => 6, 'unit_price' => 70, 'tax_percent' => 0],
            ],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('lube_documents', 0);
        $this->assertDatabaseCount('lubricant_sales_layer', 0);
        $this->assertDatabaseHas('lube_inventory', [
            'station_id' => 42,
            'product_id' => 3,
            'quantity' => 5,
        ]);
        $this->assertDatabaseHas('lubricant_layer', [
            'station_id' => 42,
            'product_id' => 3,
            'remaining_qty' => 5,
        ]);
    }

    public function test_inventory_setup_adds_an_opening_fifo_layer(): void
    {
        DB::table('stations')->insert(['id' => 42]);
        DB::table('products')->insert([
            'id' => 3,
            'name' => 'Lubricant',
            'category' => 'lubricants',
        ]);

        $this->postJson('/api/lubes/inventory/setup', [
            'station_id' => 42,
            'product_id' => 3,
            'quantity' => 7,
            'buying_price' => 45,
            'date' => '2026-12-29',
        ])->assertCreated();

        $this->assertDatabaseHas('lube_inventory', [
            'station_id' => 42,
            'product_id' => 3,
            'quantity' => 7,
        ]);
        $this->assertDatabaseHas('lubricant_layer', [
            'station_id' => 42,
            'product_id' => 3,
            'buying_price' => 45,
            'qty' => 7,
            'remaining_qty' => 7,
            'purchase_date' => '2026-12-29',
        ]);
    }

    public function test_invoice_image_is_saved_under_public_uploads_and_document_stores_its_path(): void
    {
        $this->post('/api/lubes', [
            'station_id' => 42,
            'shift_id' => 476,
            'doc_type' => 'purchase',
            'account_id' => 17,
            'invoice_no' => '',
            'date' => '2026-12-29',
            'payment_status' => 'not_paid',
            'created_by' => 9,
            'lines' => [
                [
                    'product_id' => 3,
                    'qty' => 2,
                    'unit_price' => 50,
                    'tax_percent' => 10,
                ],
            ],
            'uploads' => UploadedFile::fake()->image('invoice.png'),
        ])
            ->assertCreated()
            ->assertJsonPath('id', 1);

        $uploadPath = DB::table('lube_documents')->where('id', 1)->value('uploads');

        $this->assertStringStartsWith('uploads/lube-invoice-', $uploadPath);
        $this->assertFileExists(public_path($uploadPath));
        $this->assertDatabaseHas('lube_documents', [
            'id' => 1,
            'invoice_no' => null,
            'uploads' => $uploadPath,
        ]);
        $this->assertDatabaseHas('lubricant_layer', [
            'station_id' => 42,
            'product_id' => 3,
            'buying_price' => 50,
            'qty' => 2,
            'remaining_qty' => 2,
        ]);
    }

    private function seedInventoryLayers(array $layers): void
    {
        $totalQuantity = array_sum(array_column($layers, 0));
        $lastLayer = end($layers);
        DB::table('lube_inventory')->insert([
            'station_id' => 42,
            'product_id' => 3,
            'quantity' => $totalQuantity,
            'avg_buying_price' => $lastLayer[1],
            'total_purchased' => $totalQuantity,
            'total_sold' => 0,
            'last_updated' => '2026-12-29',
            'created_by' => 9,
            'stationrow_id' => 42,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($layers as $index => [$quantity, $buyingPrice]) {
            DB::table('lubricant_layer')->insert([
                'station_id' => 42,
                'product_id' => 3,
                'buying_price' => $buyingPrice,
                'qty' => $quantity,
                'remaining_qty' => $quantity,
                'purchase_date' => sprintf('2026-12-%02d', 1 + $index),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
