<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockCleaning;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCleaningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function makeProduct(string $name, float $opening = 0, float $purchasePrice = 100, float $salePrice = 150): Product
    {
        $product = Product::create([
            'product_name' => $name,
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
            'category_id' => Category::query()->value('id'),
            'unit_id' => Unit::query()->where('short_name', 'KG')->value('id') ?: Unit::query()->value('id'),
            'purchase_price' => $purchasePrice,
            'sale_price' => $salePrice,
            'opening_stock' => $opening,
            'minimum_stock' => 0,
            'status' => Product::STATUS_ACTIVE,
        ]);

        ProductStock::create(['product_id' => $product->id, 'quantity' => $opening]);
        if ($opening > 0) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => StockMovement::TYPE_OPENING,
                'quantity' => $opening,
                'balance_after' => $opening,
                'occurred_at' => now(),
            ]);
        }

        return $product;
    }

    public function test_cleaning_raw_stock_separates_cleaned_and_curancet_stocks_and_both_can_be_sold(): void
    {
        $raw = $this->makeProduct('Raw Wheat', 100, 80, 90);
        $cleaned = $this->makeProduct('Cleaned Wheat', 0, 95, 130);
        $curancet = $this->makeProduct('Wheat Curancet', 0, 30, 50);

        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Cleaning Buyer',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 100,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 85,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 12,
            'notes' => 'Morning cleaning shift',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertSame(100.0, (float) $cleaning->input_quantity);
        $this->assertSame(85.0, (float) $cleaning->cleaned_quantity);
        $this->assertSame(12.0, (float) $cleaning->byproduct_quantity);
        $this->assertSame(3.0, (float) $cleaning->wastage_quantity);

        // Separate stock balances
        $this->assertSame(0.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
        $this->assertSame(85.0, (float) ProductStock::where('product_id', $cleaned->id)->value('quantity'));
        $this->assertSame(12.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));

        // Sell both Cleaned Wheat and Wheat Curancet separately
        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'sale_date' => now()->toDateString(),
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [
                [
                    'product_id' => $cleaned->id,
                    'quantity' => 20,
                    'sale_price' => 130,
                    'discount' => 0,
                ],
                [
                    'product_id' => $curancet->id,
                    'quantity' => 5,
                    'sale_price' => 50,
                    'discount' => 0,
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(65.0, (float) ProductStock::where('product_id', $cleaned->id)->value('quantity'));
        $this->assertSame(7.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));

        $this->get(route('stock.cleanings.index'))
            ->assertOk()
            ->assertSee($cleaning->batch_number)
            ->assertSee('Raw Wheat')
            ->assertSee('Cleaned Wheat')
            ->assertSee('Wheat Curancet');

        $this->get(route('stock.cleanings.create'))
            ->assertOk()
            ->assertSee('How it works')
            ->assertSee('Stock Cleaning &amp; Processing Wizard', false)
            ->assertSee('product-combo', false);
    }

    public function test_three_stage_wizard_supports_dal_milling_and_bag_packing_with_sales_unit_choice(): void
    {
        $raw = $this->makeProduct('Raw Chana', 100, 90, 110);
        $cleaned = $this->makeProduct('Cleaned Chana', 0, 110, 140);
        $curancet = $this->makeProduct('Chana Curancet', 0, 40, 60);
        $dal = $this->makeProduct('Chana Dal', 0, 130, 170);
        $chilka = $this->makeProduct('Chana Chilka', 0, 25, 40);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 100,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 88,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 10,
            'has_milling' => 1,
            'milled_input_quantity' => 80,
            'dal_product_id' => $dal->id,
            'dal_quantity' => 65,
            'dal_byproduct_product_id' => $chilka->id,
            'dal_byproduct_quantity' => 12,
            'packing_mode' => 'both',
            'bag_weight' => 25,
            'bag_count' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertTrue($cleaning->has_milling);
        $this->assertSame(65.0, (float) $cleaning->dal_quantity);
        $this->assertSame(3.0, (float) $cleaning->milling_wastage_quantity);
        $this->assertSame('both', $cleaning->packing_mode);
        $this->assertSame(25.0, (float) $cleaning->bag_weight);
        $this->assertSame(2, $cleaning->bag_count);
        $this->assertSame(50.0, (float) $cleaning->packed_quantity);
        $this->assertSame(15.0, (float) $cleaning->loose_quantity);

        // Stock balances: Raw=0, Cleaned=8 (88-80), Curancet=10, Dal=65, Chilka=12
        $this->assertSame(0.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
        $this->assertSame(8.0, (float) ProductStock::where('product_id', $cleaned->id)->value('quantity'));
        $this->assertSame(10.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));
        $this->assertSame(65.0, (float) ProductStock::where('product_id', $dal->id)->value('quantity'));
        $this->assertSame(12.0, (float) ProductStock::where('product_id', $chilka->id)->value('quantity'));

        // Sales create screen should expose both KG (Loose) and Bag (25 KG) for Chana Dal
        $this->get(route('sales.create'))
            ->assertOk()
            ->assertSee('KG (Loose)')
            ->assertSee('Bag (25 KG)');
    }

    public function test_bag_packing_requires_bag_weight(): void
    {
        $raw = $this->makeProduct('Raw Mung', 50);
        $cleaned = $this->makeProduct('Cleaned Mung', 0);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 50,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 45,
            'packing_mode' => 'bag',
            'bag_weight' => 0,
            'bag_count' => 2,
        ])->assertSessionHasErrors('bag_weight');
    }

    public function test_pack_in_bags_auto_calculates_number_of_bags_from_bag_weight(): void
    {
        $raw = $this->makeProduct('Raw Masoor', 60);
        $cleaned = $this->makeProduct('Cleaned Masoor', 0);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 60,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 55,
            'packing_mode' => 'bag',
            'bag_weight' => 25,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertSame(2, $cleaning->bag_count);
        $this->assertSame(50.0, (float) $cleaning->packed_quantity);
        $this->assertSame(5.0, (float) $cleaning->loose_quantity);
    }

    public function test_same_product_can_be_cleaned_in_place_without_separate_cleaned_product(): void
    {
        $dal = $this->makeProduct('Purchased Dal', 100);
        $chilka = $this->makeProduct('Dal Chilka', 0);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $dal->id,
            'input_quantity' => 100,
            'cleaned_quantity' => 88,
            'byproduct_product_id' => $chilka->id,
            'byproduct_quantity' => 10,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertSame($dal->id, $cleaning->source_product_id);
        $this->assertSame($dal->id, $cleaning->cleaned_product_id);
        $this->assertSame(88.0, (float) ProductStock::where('product_id', $dal->id)->value('quantity'));
        $this->assertSame(10.0, (float) ProductStock::where('product_id', $chilka->id)->value('quantity'));
    }

    public function test_dal_milling_allows_same_product_as_source_and_cleaned(): void
    {
        $dal = $this->makeProduct('Chana Dal Mix', 100);
        $chilka = $this->makeProduct('Chilka', 0);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $dal->id,
            'input_quantity' => 100,
            'cleaned_quantity' => 90,
            'has_milling' => 1,
            'milled_input_quantity' => 90,
            'dal_product_id' => $dal->id,
            'dal_quantity' => 80,
            'dal_byproduct_product_id' => $chilka->id,
            'dal_byproduct_quantity' => 8,
            'packing_mode' => 'bag',
            'bag_weight' => 25,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertSame(3, $cleaning->bag_count);
        $this->assertSame(75.0, (float) $cleaning->packed_quantity);
        $this->assertSame(5.0, (float) $cleaning->loose_quantity);
        $this->assertSame(80.0, (float) ProductStock::where('product_id', $dal->id)->value('quantity'));
        $this->assertSame(8.0, (float) ProductStock::where('product_id', $chilka->id)->value('quantity'));
    }

    public function test_pending_batch_can_be_edited_later_for_packing_and_completed_batch_is_locked(): void
    {
        $raw = $this->makeProduct('Pending Grain', 100);
        $curancet = $this->makeProduct('Pending Curancet', 0);

        // Step 1 saved as Pending (no stock changes yet)
        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 100,
            'cleaned_quantity' => 88,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 10,
            'save_mode' => 'pending',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $batch = StockCleaning::firstOrFail();
        $this->assertTrue($batch->isPending());
        $this->assertSame(100.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
        $this->assertSame(0.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));

        // Edit page renders
        $this->get(route('stock.cleanings.edit', $batch))
            ->assertOk()
            ->assertSee('Edit Pending Batch '.$batch->batch_number);

        // Later: add Bag packing and Complete & Close Batch
        $this->put(route('stock.cleanings.update', $batch), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 100,
            'cleaned_quantity' => 88,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 10,
            'packing_mode' => 'bag',
            'bag_weight' => 25,
            'save_mode' => 'complete',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $batch->refresh();
        $this->assertTrue($batch->isCompleted());
        $this->assertNotNull($batch->completed_at);
        $this->assertSame(3, $batch->bag_count);
        $this->assertSame(75.0, (float) $batch->packed_quantity);
        $this->assertSame(13.0, (float) $batch->loose_quantity);
        $this->assertSame(88.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
        $this->assertSame(10.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));

        // Regular user cannot edit a completed batch
        $this->get(route('stock.cleanings.edit', $batch))
            ->assertRedirect(route('stock.cleanings.show', $batch));

        // Super Admin CAN edit a completed batch and stock reconciles cleanly
        $superRole = \App\Models\Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Admin', 'is_custom' => false, 'status' => 'active']
        );
        $superUser = User::factory()->create(['role_id' => $superRole->id, 'status' => 'active']);
        $this->actingAs($superUser);

        $this->get(route('stock.cleanings.edit', $batch))->assertOk();

        $this->put(route('stock.cleanings.update', $batch), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 100,
            'cleaned_quantity' => 84,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 14,
            'packing_mode' => 'bag',
            'bag_weight' => 25,
            'save_mode' => 'complete',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(84.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
        $this->assertSame(14.0, (float) ProductStock::where('product_id', $curancet->id)->value('quantity'));
    }

    public function test_cleaning_validates_available_stock_and_output_totals(): void
    {
        $raw = $this->makeProduct('Raw Rice', 10);
        $cleaned = $this->makeProduct('Cleaned Rice', 0);
        $curancet = $this->makeProduct('Rice Curancet', 0);

        // Output exceeds input
        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 10,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 8,
            'byproduct_product_id' => $curancet->id,
            'byproduct_quantity' => 5,
        ])->assertSessionHasErrors('cleaned_quantity');

        // Input exceeds available stock
        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $raw->id,
            'input_quantity' => 25,
            'cleaned_product_id' => $cleaned->id,
            'cleaned_quantity' => 20,
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('stock_cleanings', 0);
        $this->assertSame(10.0, (float) ProductStock::where('product_id', $raw->id)->value('quantity'));
    }

    public function test_cleaning_can_produce_multiple_child_products_from_one_parent(): void
    {
        $parent = $this->makeProduct('Parent Raw Chana', 1000);
        $childA = $this->makeProduct('Child Grade A', 0);
        $childB = $this->makeProduct('Child Grade B', 50);
        $childCurancet = $this->makeProduct('Child Curancet', 0);

        $this->post(route('stock.cleanings.store'), [
            'cleaning_date' => now()->toDateString(),
            'source_product_id' => $parent->id,
            'input_quantity' => 1000,
            'outputs' => [
                ['product_id' => $childA->id, 'output_type' => 'cleaned', 'quantity' => 500],
                ['product_id' => $childB->id, 'output_type' => 'dal', 'quantity' => 300],
                ['product_id' => $childCurancet->id, 'output_type' => 'byproduct', 'quantity' => 150],
            ],
            'save_mode' => 'complete',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cleaning = StockCleaning::firstOrFail();
        $this->assertCount(3, $cleaning->outputs);
        $this->assertSame(800.0, (float) $cleaning->cleaned_quantity);
        $this->assertSame(150.0, (float) $cleaning->byproduct_quantity);
        $this->assertSame(50.0, (float) $cleaning->wastage_quantity);

        $this->assertSame(0.0, (float) ProductStock::where('product_id', $parent->id)->value('quantity'));
        $this->assertSame(500.0, (float) ProductStock::where('product_id', $childA->id)->value('quantity'));
        $this->assertSame(350.0, (float) ProductStock::where('product_id', $childB->id)->value('quantity'));
        $this->assertSame(150.0, (float) ProductStock::where('product_id', $childCurancet->id)->value('quantity'));

        $this->get(route('stock.cleanings.show', $cleaning))
            ->assertOk()
            ->assertSee('Child Output Products')
            ->assertSee('Child Grade A')
            ->assertSee('Child Grade B')
            ->assertSee('Child Curancet');
    }
}
