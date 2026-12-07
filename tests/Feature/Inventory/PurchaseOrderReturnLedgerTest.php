<?php

namespace Tests\Feature\Inventory;

use App\Models\Accounting\JournalEntry;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReturn;
use App\Models\User;
use App\Observers\Accounting\PurchaseOrderReturnObserver;
use Tests\TestCase;

/**
 * A PO is received DR 1300 / CR 2100 + the supplier's sub-account. Returning goods on an unpaid PO must
 * reverse exactly that; it debited 2110 and credited 1310, so the supplier's balance never came down.
 */
class PurchaseOrderReturnLedgerTest extends TestCase
{
    public function test_a_return_on_an_unpaid_po_reduces_the_suppliers_own_payable(): void
    {
        $this->actingAs(User::factory()->create(['status' => 1, 'is_admin' => 1]));
        $po = PurchaseOrder::whereNotNull('supplier_id')->whereHas('supplier')->whereHas('items')->first();
        $this->assertNotNull($po, 'test data has a supplier PO');

        $return = PurchaseOrderReturn::create([
            'return_number' => 'TEST-RET-' . uniqid(), 'purchase_order_id' => $po->id,
            'purchase_order_item_id' => $po->items()->value('id'),
            'product_id' => $po->items()->value('product_id'),
            'store_id' => \App\Models\Store::query()->value('id'),
            'qty_returned' => 2, 'unit_cost' => 750, 'total_value' => 1500,
            'return_reason' => 'damaged', 'status' => 'pending', 'created_by' => auth()->id(),
            'payment_status_at_return' => 'unpaid', 'expense_adjusted' => false, 'stock_deducted' => false,
        ]);

        $method = new \ReflectionMethod(PurchaseOrderReturnObserver::class, 'createJournalEntry');
        $method->setAccessible(true);
        $method->invoke(new PurchaseOrderReturnObserver(), $return);

        $entry = JournalEntry::with('lines.account')->find($return->fresh()->journal_entry_id);
        $this->assertNotNull($entry);
        $dr = $entry->lines->firstWhere('debit', '>', 0);
        $cr = $entry->lines->firstWhere('credit', '>', 0);
        $this->assertSame('2100', $dr->account->code);
        $this->assertNotNull($dr->sub_account_id, "the supplier's sub-account is reduced");
        $this->assertSame('1300', $cr->account->code, 'inventory leaves the account the PO receipt debited');
        $this->assertEquals(1500, (float) $dr->debit);
    }
}
