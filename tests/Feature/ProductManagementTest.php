<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'product_name' => 'Wireless Mouse',
            'category_id' => Category::query()->where('category_name', 'Electronics')->value('id'),
            'unit_id' => Unit::query()->where('short_name', 'PCS')->value('id'),
            'purchase_price' => '450.00',
            'sale_price' => '599.00',
            'opening_stock' => '25.000',
            'minimum_stock' => '5.000',
            'description' => 'A compact wireless mouse.',
            'status' => Product::STATUS_ACTIVE,
        ], $overrides);
    }

    private function makeProduct(array $overrides = []): Product
    {
        $defaults = [
            'product_name' => 'Seed Product',
            'sku' => 'ITEM-SEED-'.uniqid(),
            'barcode' => null,
            'category_id' => Category::query()->where('category_name', 'Electronics')->value('id'),
            'unit_id' => Unit::query()->where('short_name', 'PCS')->value('id'),
            'purchase_price' => '450.00',
            'sale_price' => '599.00',
            'opening_stock' => '25.000',
            'minimum_stock' => '5.000',
            'description' => 'A compact wireless mouse.',
            'status' => Product::STATUS_ACTIVE,
        ];
        $payload = array_merge($defaults, $overrides);
        $product = Product::create($payload);
        ProductStock::create(['product_id' => $product->id, 'quantity' => $payload['opening_stock']]);
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_OPENING,
            'quantity' => $payload['opening_stock'],
            'balance_after' => $payload['opening_stock'],
        ]);

        return $product;
    }

    public function test_default_categories_and_units_are_seeded(): void
    {
        $this->assertDatabaseHas('units', ['short_name' => 'PCS', 'unit_name' => 'Pieces']);
        $this->assertDatabaseHas('units', ['short_name' => 'KG', 'unit_name' => 'Kilogram']);
        $this->assertDatabaseHas('units', ['short_name' => 'BOX', 'unit_name' => 'Box']);
        $this->assertDatabaseHas('units', ['short_name' => 'MTR', 'unit_name' => 'Meter']);
        $this->assertDatabaseHas('categories', ['category_name' => 'General']);
    }

    public function test_product_list_page_renders_with_required_columns_and_add_button(): void
    {
        $product = $this->makeProduct(['product_name' => 'Listed Product', 'sku' => 'ITEM-0009']);

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('assets/css/products.css', false);
        $response->assertSee('assets/js/products.js', false);
        foreach (['Image', 'Product Name', 'Item Code', 'Category', 'Unit', 'Purchase Price', 'Sale Price', 'Current Stock', 'Status', 'Actions'] as $column) {
            $response->assertSee($column);
        }
        $response->assertDontSee('Barcode');
        $response->assertSee($product->product_name);
        $response->assertSee($product->sku);
        $response->assertSee(route('products.create'), false);

        $kgId = Unit::query()->where('short_name', 'KG')->value('id');
        $this->get(route('products.create'))
            ->assertOk()
            ->assertSee('value="'.$kgId.'" selected', false)
            ->assertDontSee('id="product_image"', false)
            ->assertDontSee('Product information');
    }

    public function test_product_can_be_created_with_auto_item_code_opening_stock_and_one_real_ledger_entry(): void
    {
        $response = $this->post(route('products.store'), $this->payload());

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('success');

        $product = Product::query()->firstOrFail();
        $this->assertSame('Wireless Mouse', $product->product_name);
        $this->assertSame('ITEM-0001', $product->sku);
        $this->assertNull($product->barcode);
        $this->assertSame('25.000', (string) $product->opening_stock);

        $this->assertDatabaseHas('product_stocks', [
            'product_id' => $product->id,
            'quantity' => 25,
        ]);

        $this->assertSame(1, $product->stockMovements()->count());
        $movement = $product->stockMovements()->firstOrFail();
        $this->assertSame(StockMovement::TYPE_OPENING, $movement->type);
        $this->assertSame('25.000', (string) $movement->quantity);
        $this->assertSame('25.000', (string) $movement->balance_after);
    }

    public function test_item_codes_are_generated_sequentially_and_uniquely(): void
    {
        $this->post(route('products.store'), $this->payload(['product_name' => 'First']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['product_name' => 'Second']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['product_name' => 'Third']))->assertSessionHasNoErrors();

        $this->assertSame(['ITEM-0001', 'ITEM-0002', 'ITEM-0003'], Product::query()->orderBy('id')->pluck('sku')->all());
        $this->assertSame(3, Product::query()->distinct('sku')->count('sku'));
    }

    public function test_existing_product_item_codes_remain_unchanged_and_barcode_records_are_preserved(): void
    {
        $product = $this->makeProduct([
            'product_name' => 'Legacy Product',
            'sku' => 'LEGACY-99',
            'barcode' => 'OLD-BARCODE-1',
        ]);

        $this->put(route('products.update', $product), $this->payload([
            'product_name' => 'Legacy Product Updated',
            'sku' => 'CHANGED-001',
            'barcode' => 'NEW-BARCODE-999',
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('Legacy Product Updated', $product->product_name);
        $this->assertSame('LEGACY-99', $product->sku);
        $this->assertSame('OLD-BARCODE-1', $product->barcode);
    }

    public function test_negative_stock_and_invalid_references_are_rejected(): void
    {
        $this->post(route('products.store'), $this->payload(['opening_stock' => -1]))
            ->assertSessionHasErrors('opening_stock');

        $this->post(route('products.store'), $this->payload(['minimum_stock' => -5]))
            ->assertSessionHasErrors('minimum_stock');

        $this->post(route('products.store'), $this->payload(['category_id' => 99999]))
            ->assertSessionHasErrors('category_id');

        $this->post(route('products.store'), $this->payload(['unit_id' => 99999]))
            ->assertSessionHasErrors('unit_id');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_product_details_can_be_edited_without_overwriting_stock_history(): void
    {
        $product = $this->makeProduct();
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_PURCHASE,
            'quantity' => 10,
            'balance_after' => 35,
            'reference_type' => 'test',
            'reference_id' => 1,
        ]);

        $response = $this->put(route('products.update', $product), $this->payload([
            'product_name' => 'Wireless Mouse Pro',
            'sale_price' => '649.00',
            'status' => Product::STATUS_INACTIVE,
            'opening_stock' => '999.000', // must be ignored
        ]));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame('Wireless Mouse Pro', $product->product_name);
        $this->assertSame('649.00', (string) $product->sale_price);
        $this->assertSame(Product::STATUS_INACTIVE, $product->status);
        $this->assertSame('25.000', (string) $product->opening_stock);
        $this->assertSame('25.000', (string) $product->stock->quantity);
        $this->assertSame(2, $product->stockMovements()->count());
        $this->assertSame('10.000', (string) $product->stockMovements()->latest('id')->first()->quantity);
    }

    public function test_product_without_transactions_can_be_deleted(): void
    {
        $product = $this->makeProduct();

        $response = $this->delete(route('products.destroy', $product));

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_stocks', ['product_id' => $product->id]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $product->id]);
    }

    public function test_product_with_sale_transaction_cannot_be_deleted(): void
    {
        $product = $this->makeProduct();
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_SALE,
            'quantity' => -2,
            'balance_after' => 23,
        ]);

        $response = $this->delete(route('products.destroy', $product));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_product_with_purchase_transaction_cannot_be_deleted(): void
    {
        $product = $this->makeProduct();
        StockMovement::create([
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_PURCHASE,
            'quantity' => 12,
            'balance_after' => 37,
        ]);

        $this->delete(route('products.destroy', $product))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_search_matches_name_item_code_and_existing_barcode(): void
    {
        $target = $this->makeProduct(['product_name' => 'Mechanical Keyboard', 'sku' => 'ITEM-0088', 'barcode' => 'BAR-778899']);
        $other = $this->makeProduct(['product_name' => 'Desk Lamp', 'sku' => 'ITEM-0099', 'barcode' => null]);

        foreach (['Mechanical', 'ITEM-0088', '778899'] as $term) {
            $response = $this->get(route('products.index', ['search' => $term]));
            $response->assertOk();
            $response->assertSee($target->product_name);
            $response->assertDontSee($other->product_name);
        }
    }

    public function test_category_and_status_filters_are_applied(): void
    {
        $electronics = Category::query()->where('category_name', 'Electronics')->value('id');
        $general = Category::query()->where('category_name', 'General')->value('id');
        $units = Unit::query()->where('short_name', 'PCS')->value('id');

        $wanted = $this->makeProduct([
            'product_name' => 'Filtered Product',
            'sku' => 'ITEM-1001',
            'barcode' => null,
            'category_id' => $electronics,
            'unit_id' => $units,
        ]);
        $hiddenCategory = $this->makeProduct([
            'product_name' => 'Other Category Product',
            'sku' => 'ITEM-1002',
            'barcode' => null,
            'category_id' => $general,
            'unit_id' => $units,
        ]);
        $hiddenStatus = $this->makeProduct([
            'product_name' => 'Inactive Product',
            'sku' => 'ITEM-1003',
            'barcode' => null,
            'category_id' => $electronics,
            'unit_id' => $units,
            'status' => Product::STATUS_INACTIVE,
        ]);

        $response = $this->get(route('products.index', [
            'category_id' => $electronics,
            'status' => Product::STATUS_ACTIVE,
        ]));

        $response->assertOk();
        $response->assertSee($wanted->product_name);
        $response->assertDontSee($hiddenCategory->product_name);
        $response->assertDontSee($hiddenStatus->product_name);
    }

    public function test_product_list_is_paginated(): void
    {
        for ($i = 1; $i <= 18; $i++) {
            $this->makeProduct([
                'product_name' => 'Catalog Product '.$i,
                'sku' => 'ITEM-2'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'barcode' => null,
            ]);
        }

        $response = $this->get(route('products.index'));
        $paginator = $response->viewData('products');

        $response->assertOk();
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());
        $response->assertSee('Next', false);
    }

    public function test_valid_image_is_uploaded_and_linked_to_product(): void
    {
        Storage::fake(config('products.image_disk'));

        $response = $this->post(route('products.store'), $this->payload([
            'product_image' => UploadedFile::fake()->image('mouse.jpg', 120, 120),
        ]));

        $response->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $this->assertNotNull($product->product_image);
        Storage::disk(config('products.image_disk'))->assertExists($product->product_image);
        $this->assertStringStartsWith('products/', $product->product_image);
    }

    public function test_invalid_image_type_and_oversized_image_are_rejected(): void
    {
        Storage::fake(config('products.image_disk'));

        $this->post(route('products.store'), $this->payload([
            'product_image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]))->assertSessionHasErrors('product_image');

        $this->post(route('products.store'), $this->payload([
            'product_image' => UploadedFile::fake()->image('huge.jpg')->size(3000),
        ]))->assertSessionHasErrors('product_image');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_image_can_be_replaced_and_removed_on_edit(): void
    {
        Storage::fake(config('products.image_disk'));

        $this->post(route('products.store'), $this->payload([
            'product_image' => UploadedFile::fake()->image('first.jpg', 100, 100),
        ]));
        $product = Product::query()->firstOrFail();
        $firstPath = $product->product_image;
        Storage::disk(config('products.image_disk'))->assertExists($firstPath);

        $this->put(route('products.update', $product), $this->payload([
            'product_image' => UploadedFile::fake()->image('second.png', 100, 100),
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertNotSame($firstPath, $product->product_image);
        Storage::disk(config('products.image_disk'))->assertMissing($firstPath);
        Storage::disk(config('products.image_disk'))->assertExists($product->product_image);
        $secondPath = $product->product_image;

        $this->put(route('products.update', $product), $this->payload([
            'remove_image' => 1,
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertNull($product->product_image);
        Storage::disk(config('products.image_disk'))->assertMissing($secondPath);
    }

    public function test_unauthenticated_access_redirects_to_login(): void
    {
        auth()->logout();

        $this->get(route('products.index'))->assertRedirect(route('login'));
        $this->get(route('products.create'))->assertRedirect(route('login'));
        $this->post(route('products.store'), $this->payload())->assertRedirect(route('login'));
    }
}
