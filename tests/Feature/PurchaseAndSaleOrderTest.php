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

    public function test_purchase_order_creates_and_converts_to_purchase(): void
    {
        $supplier = $this->makeParty('PO Supplier', Party::TYPE_SUPPLIER);
        $product = $this->makeProduct('PO Wheat', 0);

        $this->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDays(2)->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10, 'unit_price' => 100],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $po = PurchaseOrder::firstOrFail();
        $this->assertSame(950.0, (float) $po->grand_total);
        $this->assertSame(PurchaseOrder::STATUS_PENDING, $po->status);
        // Stock should NOT change before conversion
        $this->assertSame(0.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Convert to Purchase
        $this->post(route('purchase-orders.convert', $po))->assertRedirect();
        $po->refresh();
        $this->assertSame(PurchaseOrder::STATUS_CONVERTED, $po->status);
        $this->assertNotNull($po->purchase_id);
        $this->assertSame(10.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));
    }

    public function test_sale_order_creates_and_converts_to_sale(): void
    {
        $customer = $this->makeParty('SO Customer', Party::TYPE_CUSTOMER);
        $product = $this->makeProduct('SO Rice', 25);

        $this->post(route('sale-orders.store'), [
            'party_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(1)->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 150],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so = SaleOrder::firstOrFail();
        $this->assertSame(750.0, (float) $so->grand_total);
        $this->assertSame(SaleOrder::STATUS_PENDING, $so->status);
        // Stock should NOT change before conversion
        $this->assertSame(25.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));

        // Convert to Sale
        $this->post(route('sale-orders.convert', $so))->assertRedirect();
        $so->refresh();
        $this->assertSame(SaleOrder::STATUS_CONVERTED, $so->status);
        $this->assertNotNull($so->sale_id);
        $this->assertSame(20.0, (float) ProductStock::where('product_id', $product->id)->value('quantity'));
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
