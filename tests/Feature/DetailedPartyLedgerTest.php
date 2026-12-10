<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DetailedPartyLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function createProduct(string $name = 'DESSI NO 1', float $purchasePrice = 225, float $salePrice = 188.75, float $stock = 200000): Product
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Rice'], ['category_code' => 'RICE']);
        $unit = Unit::query()->where('short_name', 'KG')->first()
            ?? Unit::query()->firstOrCreate(['unit_name' => 'Kilogram'], ['short_name' => 'KG']);

        $product = Product::create([
            'product_name' => $name,
            'sku' => 'SKU-'.uniqid(),
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => $purchasePrice,
            'sale_price' => $salePrice,
            'opening_stock' => $stock,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => $stock]);
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_OPENING,
            'quantity' => $stock,
            'balance_after' => $stock,
        ]);

        return $product;
    }

    private function createParty(float $openingReceivable = 64000, float $openingPayable = 0): Party
    {
        return Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'VINESH SAKHI',
            'party_type' => Party::TYPE_BOTH,
            'mobile' => '03001234567',
            'opening_receivable' => $openingReceivable,
            'opening_payable' => $openingPayable,
            'status' => Party::STATUS_ACTIVE,
        ]);
    }

    public function test_sale_and_purchase_store_truck_no_and_pending_soda_flags(): void
    {
        $party = $this->createParty(0, 0);
        $product = $this->createProduct();

        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'sale_date' => '2026-10-08',
            'truck_no' => 'TLA-908',
            'is_pending_soda' => '1',
            'notes' => 'HAWALA GULMERRI',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 100,
                'sale_price' => 200,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::firstOrFail();
        $this->assertSame('TLA-908', $sale->truck_no);
        $this->assertTrue($sale->is_pending_soda);

        $this->post(route('purchases.store'), [
            'party_id' => $party->id,
            'purchase_date' => '2026-10-08',
            'truck_no' => 'KHI-441',
            'is_pending_soda' => '0',
            'notes' => 'GUL MERRI',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 50,
                'purchase_price' => 225,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::firstOrFail();
        $this->assertSame('KHI-441', $purchase->truck_no);
        $this->assertFalse($purchase->is_pending_soda);

        $this->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('TLA-908')
            ->assertSee('Pending Soda');

        $this->get(route('purchases.show', $purchase))
            ->assertOk()
            ->assertSee('KHI-441');
    }

    public function test_combined_khata_statement_renders_opening_item_details_bank_names_brackets_and_pending_soda(): void
    {
        $party = $this->createParty(64000, 0);
        $product = $this->createProduct('DESSI NO 1', 225, 188.75, 500000);
        $hbl = CashAccount::create([
            'account_name' => 'HBL ONLINE',
            'account_type' => CashAccount::TYPE_BANK,
            'opening_balance' => 20000000,
            'status' => CashAccount::STATUS_ACTIVE,
        ]);

        // Paid/settled sale: 64,000 * 188.75 = 12,080,000 -> bal 12,144,000
        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'sale_date' => '2026-10-08',
            'truck_no' => 'TLA-101',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 12080000,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 64000,
                'sale_price' => 188.75,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();
        $sale1 = Sale::latest('id')->firstOrFail();

        // Purchase partially paid via HBL ONLINE: 64,000 * 225 = 14,400,000
        $this->post(route('purchases.store'), [
            'party_id' => $party->id,
            'purchase_date' => '2026-10-08',
            'truck_no' => 'KHI-202',
            'notes' => 'HAWALA GULMERRI',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 64000,
                'purchase_price' => 225,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();
        $purchase = Purchase::latest('id')->firstOrFail();

        // Partial payment on purchase via HBL ONLINE -> makes purchase partial (regular) & adds HBL ONLINE debit row
        $this->post(route('payments.outgoing.store'), [
            'party_id' => $party->id,
            'payment_date' => '2026-11-02',
            'amount' => 5000000,
            'method' => 'online',
            'account_id' => $hbl->id,
            'reference' => 'TRX-500',
            'allocations' => [$purchase->id => 5000000],
        ])->assertSessionHasNoErrors();

        // Pending Soda unpaid sale with future due date and no truck no
        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'sale_date' => '2026-11-28',
            'due_date' => '2026-12-03',
            'is_pending_soda' => '1',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 32000,
                'sale_price' => 223,
                'discount' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        // Unfiltered statement must NOT double-count transactions into opening balance!
        $statement = app(LedgerService::class)->statement($party, LedgerService::BOOK_ALL, null, null);
        $this->assertSame(64000.0, $statement['opening']);
        $this->assertCount(1, $statement['pending_rows']);

        // Regular: sale1 (+12,080,000), receipt on sale1 (-12,080,000), purchase (-14,400,000), HBL payment (+5,000,000)
        // Regular closing: 64,000 + 12,080,000 - 12,080,000 - 14,400,000 + 5,000,000 = -9,336,000
        $this->assertSame(-9336000.0, $statement['regular_closing']);
        // Pending sale: +7,136,000 -> Closing: -2,200,000
        $this->assertSame(-2200000.0, $statement['closing']);

        $statementResponse = $this->get(route('ledger.statement', ['party' => $party, 'book' => 'all']));
        $statementResponse->assertOk()
            ->assertSee('VINESH SAKHI')
            ->assertSee('OPENING BALANCE')
            ->assertSee('DESSI NO 1 SALE')
            ->assertSee('DESSI NO 1 PURCHASE — HAWALA GULMERRI')
            ->assertSee('TLA-101')
            ->assertSee('KHI-202')
            ->assertSee('HBL ONLINE')
            ->assertSee('PENDING SODA')
            ->assertSee('03-Dec')
            ->assertSee('(9,336,000.00)')
            ->assertSee('(2,200,000.00)');

        // Party Ledger page also displays full detailed columns & balances
        $ledgerResponse = $this->get(route('ledger.show', $party));
        $ledgerResponse->assertOk()
            ->assertSee('Truck No')
            ->assertSee('Weight')
            ->assertSee('Rate')
            ->assertSee('Running Balance')
            ->assertSee('TLA-101')
            ->assertSee('Sales Invoice '.$sale1->invoice_number)
            ->assertSee('PENDING SODA')
            ->assertSee('(2,200,000.00)');

        // Search by truck number works
        $this->get(route('ledger.show', ['party' => $party, 'search' => 'TLA-101']))
            ->assertOk()
            ->assertSee('TLA-101')
            ->assertDontSee('KHI-202');

        // CSV export contains detailed columns & Pending Soda marker
        $csv = $this->get(route('ledger.export', $party));
        $csv->assertOk();
        $content = $csv->getContent();
        $this->assertStringContainsString('Truck No', $content);
        $this->assertStringContainsString('TLA-101', $content);
        $this->assertStringContainsString('PENDING SODA', $content);
        $this->assertStringContainsString('(2,200,000.00)', $content);
    }

    public function test_multi_item_invoice_expands_each_product_weight_and_rate_accurately(): void
    {
        $party = $this->createParty(0, 0);
        $riceA = $this->createProduct('DESSI NO 1', 100, 200, 1000);
        $riceB = $this->createProduct('SUPER BASMATI', 150, 300, 1000);

        $this->post(route('sales.store'), [
            'party_id' => $party->id,
            'sale_date' => '2026-12-05',
            'truck_no' => 'MUL-777',
            'freight_charges' => 500,
            'discount_type' => 'fixed',
            'discount_value' => 200,
            'paid_amount' => 0,
            'items' => [
                ['product_id' => $riceA->id, 'quantity' => 10, 'sale_price' => 200, 'discount' => 0],
                ['product_id' => $riceB->id, 'quantity' => 5, 'sale_price' => 300, 'discount' => 0],
            ],
        ])->assertSessionHasNoErrors();

        $statement = app(LedgerService::class)->statement($party, LedgerService::BOOK_ALL, null, null);
        // 10*200 (2000) + 5*300 (1500) + freight (500) - discount (200) = 3800
        $this->assertSame(3800.0, $statement['closing']);
        $this->assertCount(4, $statement['rows']);

        $this->get(route('ledger.statement', ['party' => $party, 'book' => 'all']))
            ->assertOk()
            ->assertSee('DESSI NO 1 SALE')
            ->assertSee('SUPER BASMATI SALE')
            ->assertSee('FREIGHT &amp; CHARGES', false)
            ->assertSee('INVOICE DISCOUNT')
            ->assertSee('3,800.00');
    }
}
