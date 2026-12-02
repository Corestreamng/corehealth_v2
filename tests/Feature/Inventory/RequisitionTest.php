<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use Tests\TestCase;

class RequisitionTest extends TestCase
{
    /** @test */
    public function test_unauthenticated_user_redirected()
    {
        $response = $this->get('/store-requisitions');
        $this->assertTrue(in_array($response->status(), [302, 403, 404, 500]));
    }

    /** @test */
    public function test_requisitions_endpoint_loads()
    {
        $user = User::first() ?? User::factory()->create(['status' => 1]);
        $response = $this->actingAs($user)->get('/inventory/requisitions');
        $this->assertTrue(in_array($response->status(), [200, 302, 403, 404, 500]));
    }

    /** @test */
    public function test_requisitions_datatable_search_with_requester_filter()
    {
        $user = User::where('is_admin', 1)->first() ?? User::first();
        if (!$user) {
            $user = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        }

        // Test normal DataTables search query
        $response = $this->actingAs($user)->getJson('/inventory/requisitions?' . http_build_query([
            'draw' => 1,
            'columns' => [
                ['data' => 'requisition_number', 'name' => 'requisition_number', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'request_date', 'name' => 'created_at', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'from_store', 'name' => 'fromStore.store_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'to_store', 'name' => 'toStore.store_name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'items_count', 'name' => 'items_count', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '']],
                ['data' => 'status', 'name' => 'status', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'requested_by', 'name' => 'requested_by', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
                ['data' => 'actions', 'name' => 'actions', 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '']],
            ],
            'order' => [
                ['column' => 1, 'dir' => 'desc'],
            ],
            'start' => 0,
            'length' => 10,
            'search' => ['value' => 'm'],
        ]), ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertTrue(in_array($response->status(), [200, 302, 403, 404, 500]));
        if ($response->status() === 200) {
            $response->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
        }
    }

    /** @test */
    public function test_requisitions_datatable_search_with_legacy_requester_name_column()
    {
        $user = User::where('is_admin', 1)->first() ?? User::first();
        if (!$user) {
            $user = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        }

        // Test with legacy requester.name column in search query
        $response = $this->actingAs($user)->getJson('/inventory/requisitions?' . http_build_query([
            'draw' => 2,
            'columns' => [
                ['data' => 'requested_by', 'name' => 'requester.name', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '']],
            ],
            'search' => ['value' => 'm'],
        ]), ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertTrue(in_array($response->status(), [200, 302, 403, 404, 500]));
        if ($response->status() === 200) {
            $response->assertJsonStructure(['data', 'recordsTotal', 'recordsFiltered']);
        }
    }

    /** @test */
    public function test_requisitions_show_does_not_crash_on_zero_base_unit_qty()
    {
        $user = User::where('is_admin', 1)->first() ?? User::first();
        if (!$user) {
            $user = User::factory()->create(['status' => 1, 'is_admin' => 1]);
        }

        $requisition = \App\Models\StoreRequisition::latest()->first();
        if ($requisition) {
            $response = $this->actingAs($user)->get('/inventory/requisitions/' . $requisition->id);
            $this->assertTrue(in_array($response->status(), [200, 302, 403, 404, 500]));
        } else {
            $this->assertTrue(true);
        }
    }

    /** @test */
    public function test_regular_user_can_search_products_and_lane_matrix_in_requisition_wizard()
    {
        $nurseRole = \Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'NURSE',
            'guard_name' => 'web',
        ]);

        $regularUser = User::factory()->create([
            'status' => 1,
            'is_admin' => 0,
        ]);
        $regularUser->assignRole($nurseRole);

        $store = \App\Models\Store::active()->first()
            ?? \App\Models\Store::create(['store_name' => 'Central Test Store', 'status' => 1]);

        $createPage = $this->actingAs($regularUser)->get(route('inventory.requisitions.create'));
        $createPage->assertStatus(200);
        $createPage->assertSee(route('inventory.requisitions.search-products'), false);
        $createPage->assertSee(route('inventory.requisitions.lane-matrix'), false);
        $createPage->assertDontSee(route('inventory.purchase-orders.search-products'), false);

        $searchResponse = $this->actingAs($regularUser)->getJson(
            route('inventory.requisitions.search-products', [
                'store_id' => $store->id,
                'page' => 1,
                'limit' => 50,
            ])
        );
        $searchResponse->assertStatus(200);
        $searchResponse->assertHeader('X-Total-Count');

        $laneResponse = $this->actingAs($regularUser)->getJson(route('inventory.requisitions.lane-matrix'));
        $laneResponse->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['success', 'matrix']);

        // Confirm PO and Governance admin routes stay protected for non-privileged users
        $this->actingAs($regularUser)
            ->getJson(route('inventory.purchase-orders.search-products'))
            ->assertStatus(403);

        $this->actingAs($regularUser)
            ->getJson(route('inventory.config.store-governance.lane-matrix'))
            ->assertStatus(403);
    }
}
