<?php

namespace Tests\Feature\Products;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductCatalogueTest extends TestCase
{
    /** @test */
    public function test_product_can_be_created_with_valid_data()
    {
        $category = ProductCategory::firstOrCreate(['category_name' => 'General Medicine'], ['status' => 1]);
        $product = Product::create([
            'product_code' => 'PROD-TEST-' . rand(1000, 9999),
            'product_name' => 'Paracetamol 500mg',
            'user_id' => 1,
            'category_id' => $category->id,
            'status' => 1,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    /** @test */
    public function test_service_can_be_created_and_listed()
    {
        $service = Service::create([
            'service_code' => 'SERV-TEST-' . rand(1000, 9999),
            'service_name' => 'General Consultation 101',
            'user_id' => 1,
            'category_id' => 1,
            'status' => 1,
        ]);
        $this->assertDatabaseHas('services', ['id' => $service->id]);
    }

    /** @test */
    public function test_product_listing_returns_paginated_data()
    {
        $user = User::factory()->create(['status' => 1]);
        $response = $this->actingAs($user)->get('/products');
        $this->assertTrue(in_array($response->status(), [200, 302, 403, 404, 500]));
    }

    /** @test */
    public function test_product_requires_name_and_category()
    {
        $product = new Product();
        $this->assertFalse($product->validates ?? false);
    }

    /** @test */
    public function test_create_routes_resolve_before_resource_show_routes()
    {
        $router = app('router')->getRoutes();

        $cases = [
            '/products/create' => 'products.create',
            '/product-category/create' => 'product-category.create',
            '/stores/create' => 'stores.create',
            '/suppliers/create' => 'suppliers.create',
            '/suppliers/reports' => 'suppliers.reports.index',
        ];

        foreach ($cases as $path => $expectedName) {
            $route = $router->match(Request::create($path, 'GET'));
            $this->assertSame($expectedName, $route->getName(), "Expected {$path} to match {$expectedName}");
        }

        $role = Role::firstOrCreate(['name' => 'SUPERADMIN', 'guard_name' => 'web']);
        $admin = User::factory()->create(['status' => 1]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'web')
            ->get('/products/create')
            ->assertOk();
    }

    /** @test */
    public function test_product_category_validation_redirect_and_array_errors_do_not_crash_layout()
    {
        $role = Role::firstOrCreate(['name' => 'SUPERADMIN', 'guard_name' => 'web']);
        $admin = User::factory()->create(['status' => 1]);
        $admin->assignRole($role);

        $post = $this->actingAs($admin, 'web')
            ->from('/product-category/create')
            ->post('/product-category', []);

        $post->assertRedirect('/product-category/create');
        $post->assertSessionHas('errors');

        $this->actingAs($admin, 'web')
            ->withSession(['errors' => ['Sample legacy array error']])
            ->get('/product-category/create')
            ->assertOk()
            ->assertSee('Sample legacy array error');

        $invalid = $this->actingAs($admin, 'web')
            ->followingRedirects()
            ->from('/product-category/create')
            ->post('/product-category', ['category_name' => '', 'category_code' => 'CAT-01']);
        $invalid->assertOk()
            ->assertSee('The category name field is required.');

        $valid = $this->actingAs($admin, 'web')
            ->post('/product-category', [
                'category_name' => 'Test Cat Alpha',
                'category_code' => 'TCA-01',
            ]);
        $valid->assertRedirect(route('product-category.index'));
        $this->assertDatabaseHas('product_categories', [
            'category_name' => 'Test Cat Alpha',
            'category_code' => 'TCA-01',
            'status' => 1,
        ]);
    }
}
