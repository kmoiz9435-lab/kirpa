<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceUserTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_and_purchase_record_and_display_creating_user(): void
    {
        $cashier = User::factory()->create(['name' => 'Bilal Cashier']);
        $this->actingAs($cashier);

        $product = Product::create([
            'product_name' => 'Tracked Rice',
            'sku' => 'TRK-001',
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => 100,
            'sale_price' => 150,
            'opening_stock' => 20,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 20]);

        $supplier = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Tracked Supplier',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Tracked Customer',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03007654321',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->post(route('purchases.store'), [
            'party_id' => $supplier->id,
            'purchase_date' => now()->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'purchase_price' => 100, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame($cashier->id, $purchase->user_id);

        $this->get(route('purchases.index'))->assertOk()->assertSee('Created By')->assertSee('Bilal Cashier');
        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('Created By')->assertSee('Bilal Cashier');
        $this->get(route('purchases.print', $purchase))->assertOk()->assertSee('Created By: Bilal Cashier');

        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'sale_price' => 150, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame($cashier->id, $sale->user_id);

        $this->get(route('sales.index'))->assertOk()->assertSee('Created By')->assertSee('Bilal Cashier');
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Created By')->assertSee('Bilal Cashier');
        $this->get(route('sales.print', $sale))->assertOk()->assertSee('Created By: Bilal Cashier');
    }
}
