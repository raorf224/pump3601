<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DriverCreditReceiptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->string('name');
            $table->string('type')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->string('shift_no');
            $table->dateTime('start_time')->nullable();
            $table->dateTime('end_time')->nullable();
            $table->string('status')->nullable();
        });
        Schema::create('credit_driver', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('shift_id');
            $table->string('amount_given_to');
            $table->string('vehicle_number')->nullable();
            $table->string('cnic')->nullable();
            $table->decimal('amount', 14, 2);
            $table->boolean('is_paid')->default(false);
            $table->string('method')->nullable();
            $table->unsignedInteger('bank_acc_id')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_driver_payment_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('credit_driver_id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('account_id');
            $table->unsignedInteger('shift_id')->nullable();
            $table->decimal('amount_received', 14, 2);
            $table->decimal('pending_amount', 14, 2);
            $table->string('payment_method');
            $table->unsignedInteger('bank_account_id')->nullable();
            $table->string('batch_id')->nullable();
            $table->unsignedInteger('received_by')->nullable();
            $table->timestamps();
        });
        Schema::create('site_total_ammount', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('station_id');
            $table->unsignedInteger('account_id');
            $table->decimal('amount', 14, 2);
            $table->decimal('previous_amount', 14, 2);
            $table->dateTime('date');
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });

        DB::table('stations')->insert(['id' => 42, 'name' => 'Station 42']);
        DB::table('accounts')->insert([
            'id' => 7,
            'station_id' => 42,
            'name' => 'Customer A',
            'type' => 'customer',
        ]);
        DB::table('shifts')->insert([
            'id' => 10,
            'station_id' => 42,
            'shift_no' => 'S-10',
            'start_time' => '2026-11-01 06:00:00',
            'end_time' => '2026-11-01 18:00:00',
            'status' => 'closed',
        ]);
        DB::table('credit_driver')->insert([
            [
                'id' => 101,
                'station_id' => 42,
                'account_id' => 7,
                'shift_id' => 10,
                'amount_given_to' => 'Driver',
                'vehicle_number' => null,
                'cnic' => '1234567890123',
                'amount' => 600,
                'is_paid' => 0,
                'created_at' => '2026-12-01 09:00:00',
                'updated_at' => '2026-12-01 09:00:00',
            ],
            [
                'id' => 102,
                'station_id' => 42,
                'account_id' => 7,
                'shift_id' => 10,
                'amount_given_to' => 'Vehicle',
                'vehicle_number' => 'ABC-123',
                'cnic' => null,
                'amount' => 400,
                'is_paid' => 0,
                'created_at' => '2026-12-01 10:00:00',
                'updated_at' => '2026-12-01 10:00:00',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('site_total_ammount');
        Schema::dropIfExists('credit_driver_payment_logs');
        Schema::dropIfExists('credit_driver');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('stations');

        parent::tearDown();
    }

    public function test_bulk_driver_credit_receive_tracks_partial_payment_and_carries_balance_forward(): void
    {
        $this->assertSame(2, DB::table('credit_driver')->whereIn('id', [101, 102])->count());

        $this->postJson('/api/driver-credit/bulk-receive', [
            'driver_credit_ids' => [101, 102],
            'payment_method' => 'cash',
            'amount' => 800,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_due', 1000)
            ->assertJsonPath('amount_received', 800)
            ->assertJsonPath('pending_amount', 200);

        $this->assertDatabaseHas('credit_driver', ['id' => 101, 'is_paid' => 1]);
        $this->assertDatabaseHas('credit_driver', ['id' => 102, 'is_paid' => 0, 'shift_id' => 10]);
        $this->assertDatabaseHas('credit_driver_payment_logs', [
            'credit_driver_id' => 101,
            'amount_received' => 600,
            'pending_amount' => 0,
        ]);
        $this->assertDatabaseHas('credit_driver_payment_logs', [
            'credit_driver_id' => 102,
            'amount_received' => 200,
            'pending_amount' => 200,
        ]);

        $this->getJson('/api/driver-credit/admin')
            ->assertOk()
            ->assertJsonPath('0.id', 102)
            ->assertJsonPath('0.remaining_amount', 200)
            ->assertJsonPath('0.has_payment_history', 1)
            ->assertJsonPath('0.start_time', '2026-11-01 06:00:00')
            ->assertJsonPath('0.end_time', '2026-11-01 18:00:00');

        $this->postJson('/api/driver-credit/bulk-receive', [
            'driver_credit_ids' => [102],
            'payment_method' => 'cash',
            'amount' => 200,
        ])
            ->assertOk()
            ->assertJsonPath('pending_amount', 0);

        $this->assertDatabaseHas('credit_driver', ['id' => 102, 'is_paid' => 1, 'shift_id' => 10]);
    }

    public function test_partial_bulk_receive_requires_one_customer_and_station(): void
    {
        DB::table('accounts')->insert([
            'id' => 8,
            'station_id' => 42,
            'name' => 'Customer B',
            'type' => 'customer',
        ]);
        DB::table('credit_driver')->insert([
            'id' => 103,
            'station_id' => 42,
            'account_id' => 8,
            'shift_id' => 10,
            'amount_given_to' => 'Driver',
            'vehicle_number' => null,
            'cnic' => '1234567890124',
            'amount' => 400,
            'is_paid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/driver-credit/bulk-receive', [
            'driver_credit_ids' => [101, 103],
            'payment_method' => 'cash',
            'amount' => 500,
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Partial bulk receive requires rows for one customer/account and station.');

        $this->assertDatabaseCount('credit_driver_payment_logs', 0);
    }
}
