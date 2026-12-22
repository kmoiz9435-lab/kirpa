<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\SaleOrder;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseAndSaleOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function makeProduct(string $name, float $opening = 0): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => 'ORD-'.uniqid(),
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => 100,
            'sale_price' => 150,
            'opening_stock' => $opening,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => $opening]);

        return $product;
    }

    private function makeParty(string $name, string $type): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => $name,
            'party_type' => $type,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    public function test_purchase_order_supports_partial_and_full_receiving_via_purchase_invoice(): void
    {
        $supplier = $this->makeParty('PO Supplier', Party::TYPE_SUPPLIER);
        $product = $this->makeProduct('PO Wheat', 0);

        $this->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDays(2)->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 500, 'unit_price' => 100],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $po = PurchaseOrder::firstOrFail();
        $this->assertSame(PurchaseOrder::STATUS_PENDING, $po->status);
        $this->assertSame(0.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Convert redirects to Purchase Invoice create screen pre-filled with PO
        $this->post(route('purchase-orders.convert', $po))
            ->assertRedirect(route('purchases.create', ['purchase_order_id' => $po->id]));

        $this->get(route('purchases.create', ['purchase_order_id' => $po->id]))
            ->assertOk()
            ->assertSee('Receiving Purchase Order '.$po->order_number)
            ->assertSee('Fully Received')
            ->assertSee('Partially Received');

        // Receive 200 out of 500 (Partial) with Truck No
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_order_id' => $po->id,
            'purchase_date' => now()->toDateString(),
            'truck_no' => 'TLA-555',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 200, 'purchase_price' => 100, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $po->refresh();
        $this->assertSame(PurchaseOrder::STATUS_PARTIAL, $po->status);
        $this->assertSame(200.0, (float) $po->items()->first()->received_quantity);
        $this->assertSame(300.0, $po->items()->first()->remainingQuantity());
        $this->assertSame(200.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Receive remaining 300 with second truck
        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_order_id' => $po->id,
            'purchase_date' => now()->toDateString(),
            'truck_no' => 'TLA-777',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 300, 'purchase_price' => 100, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $po->refresh();
        $this->assertSame(PurchaseOrder::STATUS_CONVERTED, $po->status);
        $this->assertSame(500.0, (float) $po->items()->first()->received_quantity);
        $this->assertSame(0.0, $po->items()->first()->remainingQuantity());
        $this->assertSame(500.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        $this->get(route('purchase-orders.show', $po))
            ->assertOk()
            ->assertSee('TLA-555')
            ->assertSee('TLA-777');
    }

    public function test_sale_order_supports_partial_and_full_dispatch_via_sale_invoice(): void
    {
        $customer = $this->makeParty('SO Customer', Party::TYPE_CUSTOMER);
        $product = $this->makeProduct('SO Rice', 50);

        $this->post(route('sale-orders.store'), [
            'party_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(1)->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 25, 'unit_price' => 150],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so = SaleOrder::firstOrFail();
        $this->assertSame(SaleOrder::STATUS_PENDING, $so->status);
        $this->assertSame(50.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Convert redirects to Sale Invoice create screen pre-filled with SO
        $this->post(route('sale-orders.convert', $so))
            ->assertRedirect(route('sales.create', ['sale_order_id' => $so->id]));

        $this->get(route('sales.create', ['sale_order_id' => $so->id]))
            ->assertOk()
            ->assertSee('Dispatching Sale Order '.$so->order_number)
            ->assertSee('Fully Dispatched')
            ->assertSee('Partially Dispatched');

        // Dispatch 10 out of 25 (Partial) with Truck No
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_order_id' => $so->id,
            'sale_date' => now()->toDateString(),
            'truck_no' => 'KHI-111',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 150, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so->refresh();
        $this->assertSame(SaleOrder::STATUS_PARTIAL, $so->status);
        $this->assertSame(10.0, (float) $so->items()->first()->delivered_quantity);
        $this->assertSame(15.0, $so->items()->first()->remainingQuantity());
        $this->assertSame(40.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Dispatch remaining 15 with second truck
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_order_id' => $so->id,
            'sale_date' => now()->toDateString(),
            'truck_no' => 'KHI-222',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 15, 'sale_price' => 150, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so->refresh();
        $this->assertSame(SaleOrder::STATUS_CONVERTED, $so->status);
        $this->assertSame(25.0, (float) $so->items()->first()->delivered_quantity);
        $this->assertSame(0.0, $so->items()->first()->remainingQuantity());
        $this->assertSame(25.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        $this->get(route('sale-orders.show', $so))
            ->assertOk()
            ->assertSee('KHI-111')
            ->assertSee('KHI-222');
    }

    public function test_cancelled_order_cannot_be_converted(): void
    {
        $customer = $this->makeParty('Cancel Customer', Party::TYPE_CUSTOMER);
        $product = $this->makeProduct('Cancel Grain', 10);

        $this->post(route('sale-orders.store'), [
            'party_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100],
            ],
        ])->assertSessionHasNoErrors();

        $so = SaleOrder::firstOrFail();
        $this->post(route('sale-orders.cancel', $so))->assertRedirect();
        $this->assertSame(SaleOrder::STATUS_CANCELLED, $so->fresh()->status);

        $this->post(route('sale-orders.convert', $so))->assertSessionHas('error');
        $this->assertNull($so->fresh()->sale_id);
    }
}
