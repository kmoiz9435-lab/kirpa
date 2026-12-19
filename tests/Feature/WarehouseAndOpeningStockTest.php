<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseAndOpeningStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function makeProduct(string $name): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => 'SKU-'.uniqid(),
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => 0,
            'sale_price' => 0,
            'opening_stock' => 0,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => 0]);

        return $product;
    }

    public function test_product_can_be_created_without_purchase_or_sale_price(): void
    {
        $this->post(route('products.store'), [
            'product_name' => 'No Price Wheat',
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'opening_stock' => 0,
            'minimum_stock' => 5,
            'status' => Product::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.index'));

        $product = Product::where('product_name', 'No Price Wheat')->firstOrFail();
        $this->assertSame(0.0, (float) $product->purchase_price);
        $this->assertSame(0.0, (float) $product->sale_price);
    }

    public function test_multi_row_opening_stock_and_warehouse_transfer(): void
    {
        $p1 = $this->makeProduct('Opening Wheat');
        $p2 = $this->makeProduct('Opening Rice');

        $main = Warehouse::where('is_default', true)->firstOrFail();

        // Create second warehouse
        $this->post(route('warehouses.store'), [
            'name' => 'City Godown',
            'code' => 'WH-CITY',
            'location' => 'Grain Market',
            'status' => Warehouse::STATUS_ACTIVE,
        ])->assertSessionHasNoErrors()->assertRedirect(route('warehouses.index'));

        $city = Warehouse::where('code', 'WH-CITY')->firstOrFail();

        // Multi-row Opening Stock into Main Warehouse with Purchase Price
        $this->post(route('stock.opening.store'), [
            'warehouse_id' => $main->id,
            'note' => 'Initial stock count',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 100, 'purchase_price' => 120.50, 'note' => 'Lot A'],
                ['product_id' => $p2->id, 'quantity' => 60, 'purchase_price' => 95.00, 'note' => 'Lot B'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('stock.opening.index'));

        $this->assertSame(120.50, (float) $p1->fresh()->purchase_price);
        $this->assertSame(95.00, (float) $p2->fresh()->purchase_price);

        $this->assertSame(100.0, (float) ProductStock::where('product_id', $p1->id)->value('quantity'));
        $this->assertSame(60.0, (float) ProductStock::where('product_id', $p2->id)->value('quantity'));
        $this->assertSame(100.0, (float) WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $p1->id)->value('quantity'));

        // Transfer 40 of p1 and 25 of p2 from Main to City Godown
        $this->post(route('stock.transfers.store'), [
            'transfer_date' => now()->toDateString(),
            'from_warehouse_id' => $main->id,
            'to_warehouse_id' => $city->id,
            'notes' => 'Truck #12',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 40],
                ['product_id' => $p2->id, 'quantity' => 25],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $transfer = StockTransfer::firstOrFail();
        $this->assertSame($main->id, $transfer->from_warehouse_id);
        $this->assertSame($city->id, $transfer->to_warehouse_id);

        $this->assertSame(60.0, (float) WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $p1->id)->value('quantity'));
        $this->assertSame(40.0, (float) WarehouseStock::where('warehouse_id', $city->id)->where('product_id', $p1->id)->value('quantity'));
        $this->assertSame(35.0, (float) WarehouseStock::where('warehouse_id', $main->id)->where('product_id', $p2->id)->value('quantity'));
        $this->assertSame(25.0, (float) WarehouseStock::where('warehouse_id', $city->id)->where('product_id', $p2->id)->value('quantity'));

        // Total product stock unchanged after transfer
        $this->assertSame(100.0, (float) ProductStock::where('product_id', $p1->id)->value('quantity'));

        // Insufficient warehouse stock transfer rejected
        $this->post(route('stock.transfers.store'), [
            'transfer_date' => now()->toDateString(),
            'from_warehouse_id' => $city->id,
            'to_warehouse_id' => $main->id,
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 999],
            ],
        ])->assertSessionHasErrors('items');
    }

    public function test_purchase_and_sale_sync_selected_warehouse_stock(): void
    {
        $product = $this->makeProduct('WH Sync Grain');
        $godown = Warehouse::create([
            'name' => 'North Godown',
            'code' => 'WH-NORTH',
            'status' => Warehouse::STATUS_ACTIVE,
        ]);

        $supplier = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'WH Supplier',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '03001112233',
            'status' => Party::STATUS_ACTIVE,
        ]);
        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'WH Customer',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03004445566',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->get(route('purchases.create'))->assertOk()->assertSee('North Godown');
        $this->get(route('sales.create'))->assertOk()->assertSee('North Godown');

        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'warehouse_id' => $godown->id,
            'purchase_date' => now()->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 30, 'purchase_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(30.0, (float) WarehouseStock::where('warehouse_id', $godown->id)->where('product_id', $product->id)->value('quantity'));

        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'warehouse_id' => $godown->id,
            'sale_date' => now()->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 12, 'sale_price' => 150, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(18.0, (float) WarehouseStock::where('warehouse_id', $godown->id)->where('product_id', $product->id)->value('quantity'));
    }
}
