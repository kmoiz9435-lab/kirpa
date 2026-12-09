<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\PartyLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function supplier(array $overrides = []): Party
    {
        return Party::create(array_merge([
            'party_code' => Party::generateCode(),
            'party_name' => 'Test Supplier',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '+971 50 700 0001',
            'email' => 'supplier@example.test',
            'opening_receivable' => 0,
            'opening_payable' => 1000,
            'status' => Party::STATUS_ACTIVE,
        ], $overrides));
    }

    private function product(string $name, float $opening = 10, float $price = 50): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-SKU',
            'barcode' => null,
            'category_id' => \App\Models\Category::query()->value('id'),
            'unit_id' => \App\Models\Unit::query()->value('id'),
            'purchase_price' => $price,
            'sale_price' => $price + 10,
            'opening_stock' => $opening,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => $opening]);
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_OPENING,
            'quantity' => $opening,
            'balance_after' => $opening,
        ]);

        return $product;
    }

    private function payload(Party $supplier, array $items, array $overrides = []): array
    {
        return array_merge([
            'party_id' => $supplier->id,
            'purchase_date' => '2026-12-03',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'notes' => 'Test purchase',
            'items' => $items,
        ], $overrides);
    }

    private function line(Product $product, float $qty, float $price, float $discount = 0): array
    {
        return [
            'product_id' => $product->id,
            'quantity' => $qty,
            'purchase_price' => $price,
            'discount' => $discount,
        ];
    }

    public function test_cash_purchase_records_full_payment_and_increases_stock(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Cash Product', 10, 50);

        $response = $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 4, 50)],
            ['paid_amount' => 200]
        ));

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('PUR-00001', $purchase->invoice_number);
        $this->assertSame('200.00', (string) $purchase->grand_total);
        $this->assertSame('200.00', (string) $purchase->paid_amount);
        $this->assertSame('0.00', (string) $purchase->due_amount);
        $this->assertSame(Purchase::PAYMENT_PAID, $purchase->payment_status);
        $this->assertSame(Purchase::STATUS_CONFIRMED, $purchase->status);
        $this->assertSame('14.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, $this->purchaseMovements($product->id, 'purchase_item')->count());
        $this->assertSame('200.00', (string) $purchase->payments()->firstOrFail()->amount);
    }

    public function test_credit_purchase_increases_supplier_payable_only(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Credit Product', 0, 100);

        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 3, 100)]))
            ->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('300.00', (string) $purchase->due_amount);
        $this->assertSame(Purchase::PAYMENT_UNPAID, $purchase->payment_status);
        $this->assertSame(0, $purchase->payments()->count());

        $summary = app(PartyLedgerService::class)->summary($supplier->fresh());
        $this->assertSame(300.0, $summary['total_purchases']);
        $this->assertSame(1300.0, $summary['current_payable']);
        $this->assertSame(0.0, $summary['current_receivable']);
        $this->assertTrue($summary['transactions_integrated']);
    }

    public function test_partial_payment_reduces_outstanding_payable(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Partial Product', 5, 100);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100)],
            ['paid_amount' => 75]
        ))->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame(Purchase::PAYMENT_PARTIAL, $purchase->payment_status);
        $this->assertSame('125.00', (string) $purchase->due_amount);
        $this->assertSame('75.00', (string) $purchase->payments()->firstOrFail()->amount);

        $summary = app(PartyLedgerService::class)->summary($supplier->fresh());
        $this->assertSame(75.0, $summary['total_paid']);
        $this->assertSame(1125.0, $summary['current_payable']);
    }

    public function test_multiple_products_generate_one_stock_movement_each(): void
    {
        $supplier = $this->supplier();
        $first = $this->product('First Product', 10, 20);
        $second = $this->product('Second Product', 3, 30);

        $this->post(route('purchases.store'), $this->payload($supplier, [
            $this->line($first, 5, 20),
            $this->line($second, 2, 30),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, Purchase::firstOrFail()->items()->count());
        $this->assertSame('15.000', (string) $first->stock->fresh()->quantity);
        $this->assertSame('5.000', (string) $second->stock->fresh()->quantity);
        $this->assertSame(1, $this->purchaseMovements($first->id, 'purchase_item')->count());
        $this->assertSame(1, $this->purchaseMovements($second->id, 'purchase_item')->count());
    }

    public function test_fixed_and_percentage_discounts_are_calculated_server_side(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Discount Product', 10, 100);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100, 5)],
            ['discount_type' => 'percent', 'discount_value' => 10]
        ))->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('195.00', (string) $purchase->subtotal);
        $this->assertSame('19.50', (string) $purchase->discount_amount);
        $this->assertSame('175.50', (string) $purchase->grand_total);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 1, 100)],
            ['discount_type' => 'fixed', 'discount_value' => 25]
        ))->assertSessionHasNoErrors();

        $fixed = Purchase::latest('id')->firstOrFail();
        $this->assertSame('25.00', (string) $fixed->discount_amount);
        $this->assertSame('75.00', (string) $fixed->grand_total);
    }

    public function test_invalid_discounts_and_overpayment_are_rejected(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Validation Product', 10, 100);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100)],
            ['paid_amount' => 201]
        ))->assertSessionHasErrors('paid_amount');

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100, 201)]
        ))->assertSessionHasErrors('items');

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100)],
            ['discount_type' => 'percent', 'discount_value' => 150]
        ))->assertSessionHasErrors('discount_value');

        $this->assertSame(0, Purchase::count());
    }

    public function test_invalid_supplier_products_and_negative_quantities_are_rejected(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Rule Product', 10, 10);
        $customer = $this->supplier([
            'party_name' => 'Customer Only',
            'party_code' => Party::generateCode(),
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '+971 50 700 0002',
        ]);

        $this->post(route('purchases.store'), $this->payload(
            $customer,
            [$this->line($product, 1, 10)]
        ))->assertSessionHasErrors('party_id');

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, -1, 10)]
        ))->assertSessionHasErrors('items.0.quantity');

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 1, 10), $this->line($product, 2, 10)]
        ))->assertSessionHasErrors('items');

        $this->assertSame(0, Purchase::count());
    }

    public function test_editing_reverses_old_stock_effects_before_applying_new_quantities(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Editable Product', 10, 50);

        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 5, 50)]))
            ->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();
        $this->assertSame('15.000', (string) $product->stock->fresh()->quantity);

        $this->put(route('purchases.update', $purchase), $this->payload(
            $supplier,
            [$this->line($product, 8, 50)],
            ['notes' => 'Updated quantity']
        ))->assertSessionHasNoErrors();

        $this->assertSame('18.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, $this->purchaseMovements($product->id, 'purchase_reversal')->count());
        // The original line and the edited line each keep their own real movement.
        $this->assertSame(2, $this->purchaseMovements($product->id, 'purchase_item')->count());
        $this->assertSame('8.000', (string) $purchase->items()->firstOrFail()->quantity);

        $this->put(route('purchases.update', $purchase), $this->payload(
            $supplier,
            [$this->line($product, 2, 50)]
        ))->assertSessionHasNoErrors();

        $this->assertSame('12.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(2, $this->purchaseMovements($product->id, 'purchase_reversal')->count());
        $this->assertSame(3, $this->purchaseMovements($product->id, 'purchase_item')->count());
    }

    public function test_cancelling_reverses_stock_once_and_blocks_editing(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Cancel Product', 10, 20);

        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 4, 20)]))
            ->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();
        $this->assertSame('14.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('purchases.cancel', $purchase))
            ->assertRedirect(route('purchases.show', $purchase))
            ->assertSessionHas('success');

        $this->assertSame(Purchase::STATUS_CANCELLED, $purchase->fresh()->status);
        $this->assertSame('10.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, $this->purchaseMovements($product->id, 'purchase_reversal')->count());

        $this->post(route('purchases.cancel', $purchase))->assertSessionHas('error');
        $this->get(route('purchases.edit', $purchase))->assertRedirect();
        $this->assertSame('10.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame(1, $this->purchaseMovements($product->id, 'purchase_reversal')->count());
    }

    public function test_cancelled_purchase_does_not_increase_supplier_payable(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Cancelled Payable Product', 5, 100);

        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 3, 100)]))
            ->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();
        $this->post(route('purchases.cancel', $purchase));

        $summary = app(PartyLedgerService::class)->summary($supplier->fresh());
        $this->assertSame(0.0, $summary['total_purchases']);
        $this->assertSame(1000.0, $summary['current_payable']);
    }

    public function test_duplicate_invoice_numbers_are_prevented(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Invoice Product', 5, 10);

        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 1, 10)]))
            ->assertSessionHasNoErrors();
        $first = Purchase::firstOrFail();

        $this->assertNotSame($first->invoice_number, Purchase::generateInvoiceNumber());

        $this->expectException(\Illuminate\Database\QueryException::class);

        Purchase::create([
            'invoice_number' => $first->invoice_number,
            'party_id' => $supplier->id,
            'purchase_date' => '2026-12-03',
            'status' => 'confirmed',
        ]);
    }

    public function test_printable_invoice_contains_all_required_information(): void
    {
        $supplier = $this->supplier(['party_name' => 'Print Supplier']);
        $product = $this->product('Print Product', 10, 40);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 3, 40)],
            ['paid_amount' => 20]
        ))->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();

        $response = $this->get(route('purchases.print', $purchase));
        $response->assertOk();
        $response->assertSee('assets/css/purchase-print.css', false);
        $response->assertSee('Purchase Invoice');
        $response->assertSee($purchase->invoice_number);
        $response->assertSee('Print Supplier');
        $response->assertSee('Print Product');
        $response->assertSee('120.00');
        $response->assertSee('20.00');
        $response->assertSee('100.00');
    }

    public function test_list_search_date_range_and_status_filters_work(): void
    {
        $supplier = $this->supplier(['party_name' => 'Filter Supplier']);
        $product = $this->product('Filter Product', 10, 50);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 1, 50)],
            ['purchase_date' => '2026-12-01', 'paid_amount' => 50]
        ))->assertSessionHasNoErrors();
        $first = Purchase::firstOrFail();

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 50)],
            ['purchase_date' => '2026-11-01']
        ))->assertSessionHasNoErrors();
        $second = Purchase::latest('id')->firstOrFail();

        $this->get(route('purchases.index', ['search' => 'Filter Supplier']))
            ->assertSee($first->invoice_number)
            ->assertSee($second->invoice_number);

        $this->get(route('purchases.index', ['search' => $first->invoice_number]))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);

        $this->get(route('purchases.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);

        $this->get(route('purchases.index', ['payment_status' => 'paid']))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);
    }

    public function test_list_page_is_paginated_and_uses_module_assets(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Page Product', 100, 10);

        for ($i = 1; $i <= 18; $i++) {
            $this->post(route('purchases.store'), $this->payload(
                $supplier,
                [$this->line($product, 1, 10)]
            ))->assertSessionHasNoErrors();
        }

        $response = $this->get(route('purchases.index'));
        $paginator = $response->viewData('purchases');

        $response->assertOk();
        $response->assertSee('assets/css/purchases.css', false);
        $response->assertSee('assets/js/purchases.js', false);
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());

        $this->get(route('purchases.create'))
            ->assertOk()
            ->assertSee('purchase-totals-footer', false)
            ->assertSee('purchase-footer-summary', false)
            ->assertSee('freight_charges', false)
            ->assertSee('other_charges', false)
            ->assertSee('summaryCharges', false)
            ->assertSee('js-party-search', false)
            ->assertSee('js-broker-search', false)
            ->assertSee('js-product-search', false)
            ->assertSee('js-unit-select', false)
            ->assertSee('partyCatalogData', false)
            ->assertSee('productCatalogData', false)
            ->assertDontSee('Invoice Details')
            ->assertDontSee('id="productResults"', false);

        $latest = Purchase::latest('id')->firstOrFail();
        $this->get(route('purchases.edit', $latest))
            ->assertOk()
            ->assertSee('Page Product (PAGE-PRODUCT-SKU)')
            ->assertSee('js-unit-select', false)
            ->assertSee('purchase-totals-footer', false);
    }

    public function test_party_profile_shows_real_purchase_history(): void
    {
        $supplier = $this->supplier();
        $product = $this->product('Party History Product', 10, 50);
        $this->post(route('purchases.store'), $this->payload($supplier, [$this->line($product, 2, 50)]))
            ->assertSessionHasNoErrors();
        $purchase = Purchase::firstOrFail();

        $response = $this->get(route('parties.show', $supplier));
        $response->assertOk();
        $response->assertSee($purchase->invoice_number);
        $response->assertSee('100.00');
        $response->assertSee('From confirmed purchase invoices');
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('purchases.index'))->assertRedirect(route('login'));
        $this->get(route('purchases.create'))->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'purchase-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('purchases.index'))->assertOk();
    }

    public function test_purchase_styles_include_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/purchases.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.purchase-table', $css);
    }

    public function test_freight_and_other_charges_are_saved_calculated_and_shown(): void
    {
        $supplier = $this->supplier(['opening_payable' => 0]);
        $product = $this->product('Freight Product', 5, 100);

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 2, 100)],
            [
                'discount_type' => 'fixed',
                'discount_value' => 20,
                'freight_charges' => 150,
                'other_charges' => 50,
                'paid_amount' => 100,
            ]
        ))->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        // 200 subtotal - 20 discount + 150 freight + 50 other = 380 grand total; 100 paid = 280 due.
        $this->assertSame('150.00', (string) $purchase->freight_charges);
        $this->assertSame('50.00', (string) $purchase->other_charges);
        $this->assertSame('380.00', (string) $purchase->grand_total);
        $this->assertSame('280.00', (string) $purchase->due_amount);

        $this->get(route('purchases.show', $purchase))
            ->assertOk()
            ->assertSee('Freight charges')
            ->assertSee('150.00')
            ->assertSee('Other charges')
            ->assertSee('50.00')
            ->assertSee('380.00');

        $this->get(route('purchases.print', $purchase))
            ->assertOk()
            ->assertSee('Freight charges')
            ->assertSee('Other charges')
            ->assertSee('380.00');

        $this->post(route('purchases.store'), $this->payload(
            $supplier,
            [$this->line($product, 1, 100)],
            ['freight_charges' => -10]
        ))->assertSessionHasErrors('freight_charges');
    }

    private function purchaseMovements(int $productId, string $referenceType): \Illuminate\Database\Eloquent\Collection
    {
        return StockMovement::query()
            ->where('product_id', $productId)
            ->where('reference_type', $referenceType)
            ->get();
    }
}
