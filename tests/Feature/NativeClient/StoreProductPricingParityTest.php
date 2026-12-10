<?php

namespace Tests\Feature\NativeClient;

use App\Models\Price;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\StoreProductPrice;
use App\Models\StoreStock;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StoreProductPricingParityTest extends TestCase
{
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create(['status' => 1, 'is_admin' => $role === 'SUPERADMIN' ? 1 : 0]);
        $user->assignRole(Role::where('name', $role)->exists() ? $role : 'ADMIN');
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_mobile_store_and_stock_endpoints_expose_and_update_store_prices(): void
    {
        $user = $this->actingAsRole('SUPERADMIN');
        $store = Store::create([
            'store_name' => 'Mobile ICU Store ' . uniqid(),
            'store_type' => 'ward',
            'distribution_role' => Store::ROLE_WARD,
            'status' => 1,
        ]);
        $catId = ProductCategory::value('id') ?? 1;
        $product = Product::create([
            'user_id' => $user->id,
            'category_id' => $catId,
            'product_name' => 'Mobile Canular ' . uniqid(),
            'product_code' => 'MOB-' . strtoupper(substr(uniqid(), -5)),
            'reorder_alert' => 2,
            'product_type' => 'consumable',
            'base_unit_name' => 'Piece',
            'status' => 1,
        ]);
        Price::create([
            'product_id' => $product->id,
            'pr_buy_price' => 40,
            'initial_sale_price' => 150,
            'current_sale_price' => 150,
            'max_discount' => 0,
            'status' => 1,
        ]);
        StoreStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'current_quantity' => 12,
            'reorder_level' => 2,
            'is_active' => true,
        ]);

        // Non-head cannot edit from My Stock mobile endpoint (must be unit/dept head)
        $this->getJson('/api/mobile/stock/my-stock/context', self::AJAX)
            ->assertOk()
            ->assertJsonPath('can_edit_store_price', false);

        $this->postJson('/api/mobile/stock/store-product-prices/upsert', [
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sale_price' => 310,
        ], self::AJAX)->assertStatus(403);

        // Grant Unit Head flag (still works with or without STORE role)
        \App\Models\Staff::updateOrCreate(['user_id' => $user->id], ['is_unit_head' => true]);
        $user->unsetRelation('staff_profile');

        $this->getJson('/api/mobile/stock/my-stock/context', self::AJAX)
            ->assertOk()
            ->assertJsonPath('can_edit_store_price', true);

        // Set override through mobile stock endpoint as unit head
        $this->postJson('/api/mobile/stock/store-product-prices/upsert', [
            'product_id' => $product->id,
            'store_id' => $store->id,
            'sale_price' => 310,
        ], self::AJAX)->assertOk()->assertJsonPath('effective_sale_price', 310);

        // Verify mobile my-stock/products returns effective_sale_price + has_store_price
        $list = $this->getJson("/api/mobile/stock/my-stock/products?store_id={$store->id}", self::AJAX)->assertOk();
        $first = collect($list->json('data'))->firstWhere('product_id', $product->id);
        $this->assertNotNull($first);
        $this->assertEquals(310, (float) $first['effective_sale_price']);
        $this->assertTrue((bool) $first['has_store_price']);

        // Verify mobile store masters product price list exposes override
        $pricesResp = $this->getJson("/api/mobile/store/store-product-prices/product/{$product->id}", self::AJAX)->assertOk();
        $storeRow = collect($pricesResp->json('stores'))->firstWhere('store_id', $store->id);
        $this->assertNotNull($storeRow);
        $this->assertTrue((bool) $storeRow['has_override']);
        $this->assertEquals(310, (float) $storeRow['sale_price']);

        // Reset via mobile store endpoint
        $this->postJson('/api/mobile/store/store-product-prices/upsert', [
            'product_id' => $product->id,
            'store_id' => $store->id,
            'reset_to_global' => true,
        ], self::AJAX)->assertOk()->assertJsonPath('has_store_price', false);

        $this->assertNull(StoreProductPrice::where('product_id', $product->id)->where('store_id', $store->id)->first());
    }
}
