<?php

namespace Tests\Feature;

use App\Models\Item;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreProductVisibilityTest extends TestCase
{
    public function test_store_and_agrivet_status_control_customer_product_visibility(): void
    {
        config([
            'database.default' => 'visibility',
            'database.connections.visibility' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::statement('CREATE TABLE product_catalog (id INTEGER PRIMARY KEY, status TEXT)');
        DB::statement('CREATE TABLE agrivets (id INTEGER PRIMARY KEY, status TEXT, logo_url TEXT)');
        DB::statement('CREATE TABLE shops (id INTEGER PRIMARY KEY, agrivet_id INTEGER, shop_status TEXT)');
        DB::statement('CREATE TABLE items (id INTEGER PRIMARY KEY, shop_id INTEGER, item_status TEXT, created_at TEXT)');
        DB::statement("INSERT INTO agrivets VALUES (1, 'active', NULL)");
        DB::statement("INSERT INTO shops VALUES (1, 1, 'active'), (2, NULL, 'active')");
        DB::statement("INSERT INTO items VALUES (1, 1, 'active', NULL), (2, 2, 'active', NULL)");

        $visible = fn () => Item::whereShopAgrivetIsActive()->orderBy('id')->pluck('id')->all();
        $this->assertSame([1, 2], $visible());

        DB::table('shops')->where('id', 1)->update(['shop_status' => 'inactive']);
        $this->assertSame([2], $visible());
        $this->assertFalse(Item::findOrFail(1)->shopAgrivetIsActive());
        $this->assertFalse(Item::with('shop:id')->findOrFail(1)->shopAgrivetIsActive());
        $this->getJson('/api/shops/1/items')->assertNotFound()->assertJson(['success' => false]);

        DB::table('shops')->where('id', 1)->update(['shop_status' => 'active']);
        $this->assertSame([1, 2], $visible());
        $this->assertTrue(Item::with('shop:id')->findOrFail(1)->shopAgrivetIsActive());

        DB::table('agrivets')->update(['status' => 'inactive']);
        $this->assertSame([2], $visible());
    }
}
