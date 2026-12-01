<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoyaltyActiveStationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('stations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('location')->nullable();
            $table->string('city')->nullable();
            $table->string('lat')->nullable();
            $table->string('lng')->nullable();
            $table->boolean('status')->default(true);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('stations');

        parent::tearDown();
    }

    public function test_customer_stations_endpoint_returns_only_active_stations_with_address_and_coordinates(): void
    {
        DB::table('stations')->insert([
            [
                'name' => 'Active Station',
                'phone' => '03000000000',
                'location' => 'Main Road',
                'city' => 'Lahore',
                'lat' => '31.5204',
                'lng' => '74.3587',
                'status' => 1,
            ],
            [
                'name' => 'Inactive Station',
                'phone' => null,
                'location' => 'Old Road',
                'city' => 'Lahore',
                'lat' => '31.5000',
                'lng' => '74.3000',
                'status' => 0,
            ],
        ]);

        $this->getJson('/api/loyalty/stations')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active Station')
            ->assertJsonPath('data.0.address', 'Main Road')
            ->assertJsonPath('data.0.coordinates.latitude', '31.5204')
            ->assertJsonPath('data.0.coordinates.longitude', '74.3587');
    }
}
