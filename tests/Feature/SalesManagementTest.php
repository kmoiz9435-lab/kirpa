<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\PartyLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function customer(array $overrides = []): Party
    {
        return Party::create(array_merge([
            'party_code' => Party::generateCode(),
            'party_name' => 'Test Customer',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '+971 50 800 0001',
            'email' => 'customer@example.test',
            'opening_receivable' => 500,
            'opening_payable' => 0,
            'status' => Party::STATUS_ACTIVE,
        ], $overrides));
    }

    private function product(string $name, float $opening, float $price): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-SKU',
            'barcode' => null,
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->value('id'),
            'purchase_price' => $price - 10,
            'sale_price' => $price,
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

    private function payload(Party $customer, array $items, array $overrides = []): array
    {
        return array_merge([
            'party_id' => $customer->id,
            'sale_date' => '2026-12-03',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'notes' => 'Test sale',
            'items' => $items,
        ], $overrides);
    }

    private function line(Product $product, float $qty, float $price, float $discount = 0): array
    {
        return [
            'product_id' => $product->id,
            'quantity' => $qty,
            'sale_price' => $price,
            'discount' => $discount,
        ];
    }

    private function movements(int $productId, string $referenceType)
    {
        return StockMovement::query()
            ->where('product_id', $productId)
            ->where('reference_type', $referenceType)
            ->get();
    }

    public function test_cash_sale_records_payment_and_decreases_stock(): void
    {
        $customer = $this->customer();
        $product = $this->product('Cash Sale Product', 20, 50);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 4, 50)],
            ['paid_amount' => 200]
        ))->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame('SAL-00001', $sale->invoice_number);
        $this->assertSame('200.00', (string) $sale->grand_total);
        $this->assertSame('0.00', (string) $sale->due_amount);
        $this->assertSame(Sale::PAYMENT_PAID, $sale->payment_status);
        $this->assertSame('16.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(1, $this->movements($product->id, 'sale_item'));
        $this->assertSame('-4.000', (string) $this->movements($product->id, 'sale_item')->first()->quantity);
        $this->assertSame('200.00', (string) $sale->payments()->firstOrFail()->amount);
    }

    public function test_credit_sale_increases_customer_receivable_only(): void
    {
        $customer = $this->customer();
        $product = $this->product('Credit Sale Product', 10, 100);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 3, 100)]))
            ->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame('300.00', (string) $sale->due_amount);
        $this->assertSame(Sale::PAYMENT_UNPAID, $sale->payment_status);
        $this->assertSame(0, $sale->payments()->count());

        $summary = app(PartyLedgerService::class)->summary($customer->fresh());
        $this->assertSame(300.0, $summary['total_sales']);
        $this->assertSame(800.0, $summary['current_receivable']);
        $this->assertSame(0.0, $summary['current_payable']);
        $this->assertTrue($summary['transactions_integrated']);
    }

    public function test_partial_payment_reduces_outstanding_receivable(): void
    {
        $customer = $this->customer();
        $product = $this->product('Partial Sale Product', 10, 100);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100)],
            ['paid_amount' => 75]
        ))->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame(Sale::PAYMENT_PARTIAL, $sale->payment_status);
        $this->assertSame('125.00', (string) $sale->due_amount);
        $this->assertSame('75.00', (string) $sale->payments()->firstOrFail()->amount);

        $summary = app(PartyLedgerService::class)->summary($customer->fresh());
        $this->assertSame(75.0, $summary['total_received']);
        $this->assertSame(625.0, $summary['current_receivable']);
    }

    public function test_multiple_products_generate_one_stock_movement_each(): void
    {
        $customer = $this->customer();
        $first = $this->product('Sale Product A', 10, 20);
        $second = $this->product('Sale Product B', 5, 30);

        $this->post(route('sales.store'), $this->payload($customer, [
            $this->line($first, 4, 20),
            $this->line($second, 2, 30),
        ]))->assertSessionHasNoErrors();

        $this->assertCount(2, Sale::firstOrFail()->items);
        $this->assertSame('6.000', (string) $first->stock->fresh()->quantity);
        $this->assertSame('3.000', (string) $second->stock->fresh()->quantity);
        $this->assertCount(1, $this->movements($first->id, 'sale_item'));
        $this->assertCount(1, $this->movements($second->id, 'sale_item'));
    }

    public function test_insufficient_stock_is_rejected_without_creating_a_sale(): void
    {
        $customer = $this->customer();
        $product = $this->product('Low Stock Product', 2, 50);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 5, 50)]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Sale::count());
        $this->assertSame('2.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(0, $this->movements($product->id, 'sale_item'));
    }

    public function test_fixed_and_percentage_discounts_are_calculated_server_side(): void
    {
        $customer = $this->customer();
        $product = $this->product('Discount Sale Product', 20, 100);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100, 5)],
            ['discount_type' => 'percent', 'discount_value' => 10]
        ))->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame('195.00', (string) $sale->subtotal);
        $this->assertSame('19.50', (string) $sale->discount_amount);
        $this->assertSame('175.50', (string) $sale->grand_total);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 1, 100)],
            ['discount_type' => 'fixed', 'discount_value' => 25]
        ))->assertSessionHasNoErrors();

        $fixed = Sale::latest('id')->firstOrFail();
        $this->assertSame('25.00', (string) $fixed->discount_amount);
        $this->assertSame('75.00', (string) $fixed->grand_total);
    }

    public function test_invalid_discounts_and_overpayment_are_rejected(): void
    {
        $customer = $this->customer();
        $product = $this->product('Validation Sale Product', 20, 100);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100)],
            ['paid_amount' => 201]
        ))->assertSessionHasErrors('paid_amount');

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100, 201)]
        ))->assertSessionHasErrors('items');

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100)],
            ['discount_type' => 'percent', 'discount_value' => 150]
        ))->assertSessionHasErrors('discount_value');

        $this->assertSame(0, Sale::count());
    }

    public function test_invalid_customer_products_and_negative_quantities_are_rejected(): void
    {
        $customer = $this->customer();
        $product = $this->product('Rule Sale Product', 20, 10);
        $supplier = $this->customer([
            'party_name' => 'Supplier Only',
            'party_code' => Party::generateCode(),
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '+971 50 800 0002',
        ]);

        $this->post(route('sales.store'), $this->payload(
            $supplier,
            [$this->line($product, 1, 10)]
        ))->assertSessionHasErrors('party_id');

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, -1, 10)]
        ))->assertSessionHasErrors('items.0.quantity');

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 1, 10), $this->line($product, 2, 10)]
        ))->assertSessionHasErrors('items');

        $this->assertSame(0, Sale::count());
    }

    public function test_editing_reverses_old_stock_effects_before_applying_new_quantities(): void
    {
        $customer = $this->customer();
        $product = $this->product('Editable Sale Product', 20, 50);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 5, 50)]))
            ->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $this->assertSame('15.000', (string) $product->stock->fresh()->quantity);

        $this->put(route('sales.update', $sale), $this->payload(
            $customer,
            [$this->line($product, 8, 50)],
            ['notes' => 'Updated quantity']
        ))->assertSessionHasNoErrors();

        $this->assertSame('12.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(1, $this->movements($product->id, 'sale_reversal'));
        $this->assertCount(2, $this->movements($product->id, 'sale_item'));
        $this->assertSame('8.000', (string) $sale->items()->firstOrFail()->quantity);

        $this->put(route('sales.update', $sale), $this->payload(
            $customer,
            [$this->line($product, 2, 50)]
        ))->assertSessionHasNoErrors();

        $this->assertSame('18.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(2, $this->movements($product->id, 'sale_reversal'));
        $this->assertCount(3, $this->movements($product->id, 'sale_item'));
    }

    public function test_edit_rejects_quantity_above_available_stock(): void
    {
        $customer = $this->customer();
        $product = $this->product('Limited Sale Product', 10, 50);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 2, 50)]))
            ->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();

        $this->put(route('sales.update', $sale), $this->payload(
            $customer,
            [$this->line($product, 20, 50)]
        ))->assertSessionHasErrors('items');

        $this->assertSame('8.000', (string) $product->stock->fresh()->quantity);
        $this->assertSame('2.000', (string) $sale->items()->firstOrFail()->quantity);
    }

    public function test_cancelling_reverses_stock_once_and_blocks_editing(): void
    {
        $customer = $this->customer();
        $product = $this->product('Cancel Sale Product', 20, 20);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 4, 20)]))
            ->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $this->assertSame('16.000', (string) $product->stock->fresh()->quantity);

        $this->post(route('sales.cancel', $sale))
            ->assertRedirect(route('sales.show', $sale))
            ->assertSessionHas('success');

        $this->assertSame(Sale::STATUS_CANCELLED, $sale->fresh()->status);
        $this->assertSame('20.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(1, $this->movements($product->id, 'sale_reversal'));

        $this->post(route('sales.cancel', $sale))->assertSessionHas('error');
        $this->get(route('sales.edit', $sale))->assertRedirect();
        $this->assertSame('20.000', (string) $product->stock->fresh()->quantity);
        $this->assertCount(1, $this->movements($product->id, 'sale_reversal'));
    }

    public function test_cancelled_sale_does_not_increase_customer_receivable(): void
    {
        $customer = $this->customer();
        $product = $this->product('Cancelled Receivable Product', 10, 100);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 3, 100)]))
            ->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $this->post(route('sales.cancel', $sale));

        $summary = app(PartyLedgerService::class)->summary($customer->fresh());
        $this->assertSame(0.0, $summary['total_sales']);
        $this->assertSame(500.0, $summary['current_receivable']);
    }

    public function test_duplicate_invoice_numbers_are_prevented(): void
    {
        $customer = $this->customer();
        $product = $this->product('Invoice Sale Product', 10, 10);

        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 1, 10)]))
            ->assertSessionHasNoErrors();
        $first = Sale::firstOrFail();

        $this->assertNotSame($first->invoice_number, Sale::generateInvoiceNumber());

        $this->expectException(\Illuminate\Database\QueryException::class);

        Sale::create([
            'invoice_number' => $first->invoice_number,
            'party_id' => $customer->id,
            'sale_date' => '2026-12-03',
            'status' => 'confirmed',
        ]);
    }

    public function test_printable_invoice_contains_all_required_information(): void
    {
        $customer = $this->customer(['party_name' => 'Print Customer']);
        $product = $this->product('Print Sale Product', 10, 40);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 3, 40)],
            ['paid_amount' => 20]
        ))->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();

        $response = $this->get(route('sales.print', $sale));
        $response->assertOk();
        $response->assertSee('assets/css/sale-print.css', false);
        $response->assertSee('Sale Invoice');
        $response->assertSee($sale->invoice_number);
        $response->assertSee('Print Customer');
        $response->assertSee('Print Sale Product');
        $response->assertSee('120.00');
        $response->assertSee('20.00');
        $response->assertSee('100.00');
    }

    public function test_list_search_date_and_payment_filters_work(): void
    {
        $customer = $this->customer(['party_name' => 'Filter Customer']);
        $product = $this->product('Filter Sale Product', 50, 50);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 1, 50)],
            ['sale_date' => '2026-12-01', 'paid_amount' => 50]
        ))->assertSessionHasNoErrors();
        $first = Sale::firstOrFail();

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 50)],
            ['sale_date' => '2026-11-01']
        ))->assertSessionHasNoErrors();
        $second = Sale::latest('id')->firstOrFail();

        $this->get(route('sales.index', ['search' => 'Filter Customer']))
            ->assertSee($first->invoice_number)
            ->assertSee($second->invoice_number);

        $this->get(route('sales.index', ['search' => $first->invoice_number]))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);

        $this->get(route('sales.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);

        $this->get(route('sales.index', ['payment_status' => 'paid']))
            ->assertSee($first->invoice_number)
            ->assertDontSee($second->invoice_number);
    }

    public function test_list_page_is_paginated_and_uses_module_assets(): void
    {
        $customer = $this->customer();
        $product = $this->product('Page Sale Product', 100, 10);

        for ($i = 1; $i <= 18; $i++) {
            $this->post(route('sales.store'), $this->payload(
                $customer,
                [$this->line($product, 1, 10)]
            ))->assertSessionHasNoErrors();
        }

        $response = $this->get(route('sales.index'));
        $paginator = $response->viewData('sales');

        $response->assertOk();
        $response->assertSee('assets/css/sales.css', false);
        $response->assertSee('assets/js/sales.js', false);
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());

        $this->get(route('sales.create'))
            ->assertOk()
            ->assertSee('sale-totals-footer', false)
            ->assertSee('sale-footer-summary', false)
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

        $latest = Sale::latest('id')->firstOrFail();
        $this->get(route('sales.edit', $latest))
            ->assertOk()
            ->assertSee('Page Sale Product (PAGE-SALE-PRODUCT-SKU)')
            ->assertSee('js-unit-select', false)
            ->assertSee('sale-totals-footer', false);
    }

    public function test_party_profile_shows_real_sale_history(): void
    {
        $customer = $this->customer();
        $product = $this->product('Party Sale History Product', 10, 50);
        $this->post(route('sales.store'), $this->payload($customer, [$this->line($product, 2, 50)]))
            ->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();

        $response = $this->get(route('parties.show', $customer));
        $response->assertOk();
        $response->assertSee($sale->invoice_number);
        $response->assertSee('100.00');
        $response->assertSee('From confirmed sale invoices');
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('sales.index'))->assertRedirect(route('login'));
        $this->get(route('sales.create'))->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'sales-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('sales.index'))->assertOk();
    }

    public function test_sale_styles_include_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/sales.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.sale-table', $css);
    }

    public function test_freight_and_other_charges_are_saved_calculated_and_shown_on_sales(): void
    {
        $customer = $this->customer(['opening_receivable' => 0]);
        $product = $this->product('Freight Sale Product', 10, 100);

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 2, 100)],
            [
                'discount_type' => 'fixed',
                'discount_value' => 20,
                'freight_charges' => 120,
                'other_charges' => 30,
                'paid_amount' => 100,
            ]
        ))->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        // 200 subtotal - 20 discount + 120 freight + 30 other = 330 grand total; 100 paid = 230 due.
        $this->assertSame('120.00', (string) $sale->freight_charges);
        $this->assertSame('30.00', (string) $sale->other_charges);
        $this->assertSame('330.00', (string) $sale->grand_total);
        $this->assertSame('230.00', (string) $sale->due_amount);

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Freight charges')
            ->assertSee('120.00')
            ->assertSee('Other charges')
            ->assertSee('30.00')
            ->assertSee('330.00');

        $this->get(route('sales.print', $sale))
            ->assertOk()
            ->assertSee('Freight charges')
            ->assertSee('Other charges')
            ->assertSee('330.00');

        $this->post(route('sales.store'), $this->payload(
            $customer,
            [$this->line($product, 1, 100)],
            ['freight_charges' => -5]
        ))->assertSessionHasErrors('freight_charges');
    }
}
