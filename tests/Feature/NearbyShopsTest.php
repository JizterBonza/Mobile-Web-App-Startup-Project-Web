<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Zone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NearbyShopsTest extends TestCase
{
    private const URL = '/api/shops/nearby';

    private const LOCATION = '?lat=10.31&long=123.89';

    private const BOUNDARY = [
        ['lat' => 10.30, 'lng' => 123.88],
        ['lat' => 10.30, 'lng' => 123.92],
        ['lat' => 10.35, 'lng' => 123.92],
        ['lat' => 10.35, 'lng' => 123.88],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->json('boundary');
            $table->boolean('status');
            $table->timestamps();
        });
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->json('boundary');
            $table->boolean('status');
            $table->timestamps();
        });
        Schema::create('agrivets', function (Blueprint $table) {
            $table->id();
            $table->string('logo_url')->nullable();
            $table->string('status');
        });
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agrivet_id')->nullable();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->decimal('shop_lat', 10, 7)->nullable();
            $table->decimal('shop_long', 10, 7)->nullable();
            $table->decimal('average_rating', 3, 2)->default(0);
            $table->integer('total_reviews')->default(0);
            $table->decimal('wallet_balance', 12, 2)->default(0);
            $table->timestamps();

            foreach ([
                'shop_name', 'shop_description', 'shop_address', 'shop_city', 'shop_postal_code',
                'shop_province', 'contact_number', 'shop_status', 'logo_url', 'operating_days',
                'operating_hours', 'half_day_schedule', 'bank_name', 'account_name', 'account_number',
                'permit_url',
            ] as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    public function test_guest_can_get_radius_filtered_stores_with_only_public_fields(): void
    {
        $zone = Zone::create(['boundary' => self::BOUNDARY, 'status' => true]);
        $agrivetId = DB::table('agrivets')->insertGetId(['logo_url' => 'agrivets/cebu.png', 'status' => 'active']);
        $this->createShop($zone, ['shop_lat' => 10.34]);
        $this->createShop($zone, [
            'agrivet_id' => $agrivetId,
            'shop_name' => 'Cebu Agrivet',
            'shop_address' => 'Cebu City',
            'average_rating' => 4.5,
            'total_reviews' => 12,
            'logo_url' => 'shops/cebu.png',
            'bank_name' => 'Example Bank',
            'account_name' => 'Example Account',
            'account_number' => '000001',
            'wallet_balance' => 100,
            'permit_url' => 'permits/cebu.pdf',
        ]);

        $this->getJson(self::URL.self::LOCATION.'&radius_km=2&limit=10')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'data' => [[
                    'id' => 2,
                    'agrivet_id' => 1,
                    'zone_id' => 1,
                    'shop_name' => 'Cebu Agrivet',
                    'shop_description' => null,
                    'shop_address' => 'Cebu City',
                    'shop_city' => null,
                    'shop_postal_code' => null,
                    'shop_province' => null,
                    'shop_lat' => '10.3200000',
                    'shop_long' => '123.8900000',
                    'contact_number' => null,
                    'average_rating' => '4.50',
                    'total_reviews' => 12,
                    'shop_status' => 'active',
                    'logo_url' => 'agrivets/cebu.png',
                    'operating_days' => null,
                    'operating_hours' => null,
                    'half_day_schedule' => null,
                    'created_at' => null,
                    'updated_at' => null,
                    'banner_url' => 'shops/cebu.png',
                    'distance_km' => 1.112,
                ]],
                'count' => 1,
                'location' => ['lat' => 10.31, 'long' => 123.89],
            ]);
    }

    public function test_stores_are_ordered_by_distance_before_applying_the_limit(): void
    {
        $zone = Zone::create(['boundary' => self::BOUNDARY, 'status' => true]);
        $farthest = $this->createShop($zone, ['shop_lat' => 10.34]);
        $nearest = $this->createShop($zone, ['shop_lat' => 10.31]);

        foreach (range(1, 19) as $position) {
            $this->createShop($zone, ['shop_lat' => 10.31 + $position / 1000]);
        }

        foreach (['', '&limit='] as $query) {
            $this->getJson(self::URL.self::LOCATION.$query)
                ->assertOk()
                ->assertJsonPath('count', 20)
                ->assertJsonPath('data.0.id', $nearest)
                ->assertJsonMissing(['id' => $farthest]);
        }

        $this->getJson(self::URL.self::LOCATION.'&limit=1')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $nearest);
    }

    public function test_stores_require_active_coverage_and_valid_listings(): void
    {
        $outsideBoundary = array_map(
            fn (array $point): array => ['lat' => $point['lat'] + 1, 'lng' => $point['lng']],
            self::BOUNDARY,
        );
        $district = District::create(['boundary' => self::BOUNDARY, 'status' => true]);
        $inactiveDistrict = District::create(['boundary' => self::BOUNDARY, 'status' => false]);
        $outsideDistrict = District::create(['boundary' => $outsideBoundary, 'status' => true]);
        $activeZone = Zone::create(['district_id' => $district->id, 'boundary' => self::BOUNDARY, 'status' => true]);
        $inactiveZone = Zone::create(['boundary' => self::BOUNDARY, 'status' => false]);
        $outsideZone = Zone::create(['boundary' => $outsideBoundary, 'status' => true]);
        $inactiveDistrictZone = Zone::create(['district_id' => $inactiveDistrict->id, 'boundary' => self::BOUNDARY, 'status' => true]);
        $outsideDistrictZone = Zone::create(['district_id' => $outsideDistrict->id, 'boundary' => self::BOUNDARY, 'status' => true]);
        $inactiveAgrivet = DB::table('agrivets')->insertGetId(['status' => 'inactive']);

        $eligible = $this->createShop($activeZone);
        $this->createShop($activeZone, ['agrivet_id' => $inactiveAgrivet]);
        $this->createShop($activeZone, ['shop_status' => 'inactive']);
        $this->createShop($activeZone, ['shop_lat' => null]);
        $this->createShop($activeZone, ['shop_long' => null]);
        $this->createShop($inactiveZone);
        $this->createShop($outsideZone);
        $this->createShop($inactiveDistrictZone);
        $this->createShop($outsideDistrictZone);

        $this->getJson(self::URL.self::LOCATION)
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.id', $eligible);
    }

    public function test_guest_gets_an_empty_array_outside_delivery_coverage(): void
    {
        $this->getJson(self::URL.'?lat=0&long=0')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'data' => [],
                'count' => 0,
                'location' => ['lat' => 0, 'long' => 0],
            ]);
    }

    public function test_missing_or_invalid_query_parameters_return_validation_errors(): void
    {
        $this->getJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat', 'long']);

        $this->getJson(self::URL.'?lat=91&long=-181&limit=51&radius_km=0')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation error')
            ->assertJsonValidationErrors(['lat', 'long', 'limit', 'radius_km']);
    }

    private function createShop(Zone $zone, array $attributes = []): int
    {
        return DB::table('shops')->insertGetId(array_replace([
            'zone_id' => $zone->id,
            'shop_name' => 'Example Store',
            'shop_lat' => 10.32,
            'shop_long' => 123.89,
            'shop_status' => 'active',
        ], $attributes));
    }
}
