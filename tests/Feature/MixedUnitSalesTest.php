<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Services\PurchaseStockService;
use App\Services\SaleStockService;
use App\Services\UnitConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixedUnitSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    public function test_rice_katta_and_kg_mixed_unit_scenario(): void
    {
        // units: KG base + Katta
        $kg = Unit::firstOrCreate(['short_name' => 'KG'], ['unit_name' => 'Kilogram', 'status' => 'active']);
        $katta = Unit::firstOrCreate(['short_name' => 'KATTA'], ['unit_name' => 'Katta', 'status' => 'active']);
        $category = Category::firstOrCreate(['category_name' => 'Grocery'], ['category_code' => 'GRO']);
        $supplier = Party::create(['party_code' => 'S', 'party_name' => 'Rice Supplier', 'party_type' => 'supplier', 'mobile' => '1', 'status' => 'active', 'opening_receivable' => 0, 'opening_payable' => 0]);
        $customer = Party::create(['party_code' => 'C', 'party_name' => 'Customer', 'party_type' => 'customer', 'mobile' => '2', 'status' => 'active', 'opening_receivable' => 0, 'opening_payable' => 0]);

        // Product Rice; BASE unit = KG
        $rice = Product::create(['product_name' => 'Rice', 'sku' => 'RICE-1', 'category_id' => $category->id, 'unit_id' => $kg->id, 'purchase_price' => 1, 'sale_price' => 2, 'opening_stock' => 0, 'minimum_stock' => 0, 'status' => 'active']);
        ProductStock::updateOrCreate(['product_id' => $rice->id], ['quantity' => 0]);

        // 1 Katta = 50 KG (extra sellable/buyable unit; base remains KG)
        ProductUnit::create(['product_id' => $rice->id, 'unit_id' => $katta->id, 'unit_name' => 'Katta', 'unit_short_name' => 'KATTA', 'conversion_factor' => 50, 'is_base' => false, 'status' => 'active']);

        // conversion service checks
        $conv = app(UnitConversionService::class);
        $this->assertSame(1250.0, $conv->toBaseQuantity($rice, 25, $katta->id)); // 25 Katta -> 1250 KG
        $this->assertSame(100.0, $conv->toBaseQuantity($rice, 100, $kg->id));    // 100 KG -> 100 KG
        $this->assertSame(2500.0, $conv->toBaseQuantity($rice, 50, $katta->id)); // 50 Katta -> 2500 KG

        // ---------- PURCHASE: 50 Katta @ supplier ----------
        $purchase = Purchase::create(['invoice_number' => 'PUR-1', 'party_id' => $supplier->id, 'purchase_date' => '2026-12-01', 'subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid', 'status' => 'confirmed']);
        PurchaseItem::create(['purchase_id' => $purchase->id, 'product_id' => $rice->id, 'quantity' => 50, 'purchase_price' => 100, 'discount' => 0, 'total' => 5000, 'unit_id' => $katta->id, 'unit_name' => 'Katta', 'unit_conversion' => 50, 'original_quantity' => 50]);
        app(PurchaseStockService::class)->apply($purchase->load('items'), null);

        $stockAfterPurchase = (float) ProductStock::where('product_id', $rice->id)->value('quantity');
        $this->assertSame(2500.0, $stockAfterPurchase, 'Purchase 50 Katta -> 2500 KG'); // total base stock 2500 KG

        $purchaseItem = PurchaseItem::first();
        $this->assertSame(50.0, (float) $purchaseItem->original_quantity); // original unit qty preserved
        $this->assertSame(2500.0, (float) $purchaseItem->base_quantity);   // converted base stock
        $this->assertSame('Katta', $purchaseItem->unit_name);
        $this->assertSame(50.0, (float) $purchaseItem->unit_conversion);

        // ---------- SALE 1: sell 25 Katta ----------
        $sale1 = Sale::create(['invoice_number' => 'SAL-1', 'party_id' => $customer->id, 'sale_date' => '2026-12-02', 'subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid', 'status' => 'confirmed']);
        SaleItem::create(['sale_id' => $sale1->id, 'product_id' => $rice->id, 'quantity' => 25, 'sale_price' => 200, 'discount' => 0, 'total' => 5000, 'unit_id' => $katta->id, 'unit_name' => 'Katta', 'unit_conversion' => 50, 'original_quantity' => 25]);
        app(SaleStockService::class)->apply($sale1->load('items'), null);

        $stockAfterSale1 = (float) ProductStock::where('product_id', $rice->id)->value('quantity');
        $this->assertSame(1250.0, $stockAfterSale1, 'Sell 25 Katta -> -1250 KG; remaining 1250 KG'); // 2500 - 1250

        $saleItem1 = SaleItem::where('sale_id', $sale1->id)->first();
        $this->assertSame(25.0, (float) $saleItem1->quantity);          // transaction qty
        $this->assertSame(25.0, (float) $saleItem1->original_quantity); // original unit qty
        $this->assertSame('Katta', $saleItem1->unit_name);              // original unit shown
        $this->assertSame(1250.0, (float) $saleItem1->base_quantity);   // converted base deducted
        $this->assertSame('Kilogram', $saleItem1->base_unit_name);

        // ---------- SALE 2: sell 100 KG ----------
        $sale2 = Sale::create(['invoice_number' => 'SAL-2', 'party_id' => $customer->id, 'sale_date' => '2026-12-02', 'subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid', 'status' => 'confirmed']);
        SaleItem::create(['sale_id' => $sale2->id, 'product_id' => $rice->id, 'quantity' => 100, 'sale_price' => 2, 'discount' => 0, 'total' => 200, 'unit_id' => $kg->id, 'unit_name' => 'Kilogram', 'unit_conversion' => 1, 'original_quantity' => 100]);
        app(SaleStockService::class)->apply($sale2->load('items'), null);

        $stockAfterSale2 = (float) ProductStock::where('product_id', $rice->id)->value('quantity');
        $this->assertSame(1150.0, $stockAfterSale2, 'Sell 100 KG -> -100; remaining 1150 KG'); // 1250 - 100

        // ---------- no double counting ----------
        $sale1->load('items');
        app(SaleStockService::class)->apply($sale1, null); // repeat no-op
        app(SaleStockService::class)->apply($sale1, null); // repeat no-op
        $this->assertSame(1150.0, (float) ProductStock::where('product_id', $rice->id)->value('quantity'), 'no double deduction');
    }

    public function test_decimal_and_partial_opened_packaging(): void
    {
        $kg = Unit::firstOrCreate(['short_name' => 'KG'], ['unit_name' => 'Kilogram', 'status' => 'active']);
        $katta = Unit::firstOrCreate(['short_name' => 'KATTA'], ['unit_name' => 'Katta', 'status' => 'active']);
        $category = Category::firstOrCreate(['category_name' => 'Grocery'], ['category_code' => 'GRO']);
        $customer = Party::create(['party_code' => 'C', 'party_name' => 'C', 'party_type' => 'customer', 'mobile' => '1', 'status' => 'active', 'opening_receivable' => 0, 'opening_payable' => 0]);
        $rice = Product::create(['product_name' => 'Rice', 'sku' => 'RICE-1', 'category_id' => $category->id, 'unit_id' => $kg->id, 'purchase_price' => 1, 'sale_price' => 2, 'opening_stock' => 2500, 'minimum_stock' => 0, 'status' => 'active']);
        ProductStock::updateOrCreate(['product_id' => $rice->id], ['quantity' => 2500]);
        ProductUnit::create(['product_id' => $rice->id, 'unit_id' => $katta->id, 'unit_name' => 'Katta', 'unit_short_name' => 'KATTA', 'conversion_factor' => 50, 'is_base' => false, 'status' => 'active']);

        $conv = app(UnitConversionService::class);
        // decimals + partial/opened packaging
        $this->assertSame(62.5, $conv->toBaseQuantity($rice, 1.25, $katta->id));  // 1.25 Katta -> 62.5 KG
        $this->assertSame(25.0, $conv->toBaseQuantity($rice, 0.5, $katta->id));   // half Katta -> 25 KG
        $this->assertSame(2.5, $conv->toBaseQuantity($rice, 2.5, $kg->id));       // 2.5 KG -> 2.5 KG

        // sell partial Katta decimal (opened packaging) -> base deducted once
        $sale = Sale::create(['invoice_number' => 'SAL-1', 'party_id' => $customer->id, 'sale_date' => '2026-12-02', 'subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid', 'status' => 'confirmed']);
        SaleItem::create(['sale_id' => $sale->id, 'product_id' => $rice->id, 'quantity' => 1.25, 'sale_price' => 100, 'discount' => 0, 'total' => 125, 'unit_id' => $katta->id, 'unit_name' => 'Katta', 'unit_conversion' => 50]);
        app(SaleStockService::class)->apply($sale->load('items'), null);

        // 2500 - 62.5 = 2437.5
        $this->assertSame(2437.5, (float) ProductStock::where('product_id', $rice->id)->value('quantity'));

        // separate KG sale on remaining stock
        $sale2 = Sale::create(['invoice_number' => 'SAL-2', 'party_id' => $customer->id, 'sale_date' => '2026-12-02', 'subtotal' => 0, 'discount_amount' => 0, 'grand_total' => 0, 'paid_amount' => 0, 'due_amount' => 0, 'payment_status' => 'unpaid', 'status' => 'confirmed']);
        SaleItem::create(['sale_id' => $sale2->id, 'product_id' => $rice->id, 'quantity' => 2.5, 'sale_price' => 2, 'discount' => 0, 'total' => 5, 'unit_id' => $kg->id, 'unit_name' => 'Kilogram', 'unit_conversion' => 1]);
        app(SaleStockService::class)->apply($sale2->load('items'), null);

        // 2437.5 - 2.5 = 2435
        $this->assertSame(2435.0, (float) ProductStock::where('product_id', $rice->id)->value('quantity'));
    }
}
