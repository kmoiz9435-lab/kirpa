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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'product_name' => 'Wireless Mouse',
            'sku' => 'MOUSE-001',
            'barcode' => '8901234567890',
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
        $payload = $this->payload($overrides);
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
        $product = $this->makeProduct();

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('assets/css/products.css', false);
        $response->assertSee('assets/js/products.js', false);
        foreach (['Image', 'Product Name', 'SKU', 'Category', 'Unit', 'Purchase Price', 'Sale Price', 'Current Stock', 'Status', 'Actions'] as $column) {
            $response->assertSee($column);
        }
        $response->assertSee($product->product_name);
        $response->assertSee($product->sku);
        $response->assertSee(route('products.create'), false);
    }

    public function test_product_can_be_created_with_opening_stock_and_one_real_ledger_entry(): void
    {
        $response = $this->post(route('products.store'), $this->payload());

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('success');

        $product = Product::query()->where('sku', 'MOUSE-001')->firstOrFail();
        $this->assertSame('Wireless Mouse', $product->product_name);
        $this->assertSame('8901234567890', $product->barcode);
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

    public function test_duplicate_sku_is_rejected(): void
    {
        $this->makeProduct(['sku' => 'DUP-001', 'barcode' => '111111']);

        $response = $this->post(route('products.store'), $this->payload([
            'sku' => 'DUP-001',
            'barcode' => '222222',
        ]));

        $response->assertSessionHasErrors('sku');
        $this->assertSame(1, Product::query()->count());
    }

    public function test_duplicate_barcode_is_rejected(): void
    {
        $this->makeProduct(['sku' => 'SKU-AAA', 'barcode' => '999888']);

        $response = $this->post(route('products.store'), $this->payload([
            'sku' => 'SKU-BBB',
            'barcode' => '999888',
        ]));

        $response->assertSessionHasErrors('barcode');
        $this->assertSame(1, Product::query()->count());
    }

    public function test_blank_barcodes_are_normalized_and_can_be_reused(): void
    {
        $this->post(route('products.store'), $this->payload(['sku' => 'NO-BARCODE-1', 'barcode' => '   ']))->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['sku' => 'NO-BARCODE-2', 'barcode' => null]))->assertSessionHasNoErrors();

        $this->assertSame(2, Product::query()->count());
        $this->assertSame(2, Product::query()->whereNull('barcode')->count());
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

    public function test_edit_accepts_own_sku_and_barcode_but_rejects_another_products_values(): void
    {
        $product = $this->makeProduct(['sku' => 'KEEP-001', 'barcode' => 'BAR-001']);
        $other = $this->makeProduct(['sku' => 'OTHER-001', 'barcode' => 'BAR-002']);

        $this->put(route('products.update', $product), $this->payload([
            'sku' => 'keep-001',
            'barcode' => 'bar-001',
        ]))->assertSessionHasNoErrors();

        $this->put(route('products.update', $product), $this->payload([
            'sku' => $other->sku,
        ]))->assertSessionHasErrors('sku');

        $this->put(route('products.update', $product), $this->payload([
            'barcode' => $other->barcode,
        ]))->assertSessionHasErrors('barcode');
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

    public function test_search_matches_name_sku_and_barcode(): void
    {
        $target = $this->makeProduct(['product_name' => 'Mechanical Keyboard', 'sku' => 'KEY-88', 'barcode' => 'BAR-778899']);
        $other = $this->makeProduct(['product_name' => 'Desk Lamp', 'sku' => 'LAMP-01', 'barcode' => null]);

        foreach (['Mechanical', 'KEY-88', '778899'] as $term) {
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
            'sku' => 'FILTER-1',
            'barcode' => null,
            'category_id' => $electronics,
            'unit_id' => $units,
        ]);
        $hiddenCategory = $this->makeProduct([
            'product_name' => 'Other Category Product',
            'sku' => 'FILTER-2',
            'barcode' => null,
            'category_id' => $general,
            'unit_id' => $units,
        ]);
        $hiddenStatus = $this->makeProduct([
            'product_name' => 'Inactive Product',
            'sku' => 'FILTER-3',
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
                'sku' => 'PAGE-'.$i,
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

        $product = Product::query()->where('sku', 'MOUSE-001')->firstOrFail();
        $this->assertNotNull($product->product_image);
        Storage::disk(config('products.image_disk'))->assertExists($product->product_image);
        $this->assertStringStartsWith('products/', $product->product_image);
    }

    public function test_invalid_image_type_and_oversized_image_are_rejected(): void
    {
        Storage::fake(config('products.image_disk'));

        $this->post(route('products.store'), $this->payload([
            'sku' => 'BAD-TYPE',
            'barcode' => null,
            'product_image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]))->assertSessionHasErrors('product_image');

        $this->post(route('products.store'), $this->payload([
            'sku' => 'BAD-SIZE',
            'barcode' => null,
            'product_image' => UploadedFile::fake()->image('huge.jpg')->size(3000),
        ]))->assertSessionHasErrors('product_image');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_image_can_be_replaced_and_removed_on_edit(): void
    {
        Storage::fake(config('products.image_disk'));

        $product = $this->makeProduct();
        $first = UploadedFile::fake()->image('first.jpg', 100, 100);
        $this->post(route('products.store'), $this->payload(['sku' => 'IMAGE-1', 'barcode' => null, 'product_image' => $first]));
        $product = Product::query()->where('sku', 'IMAGE-1')->firstOrFail();
        $firstPath = $product->product_image;
        Storage::disk(config('products.image_disk'))->assertExists($firstPath);

        $this->put(route('products.update', $product), $this->payload([
            'sku' => 'IMAGE-1',
            'barcode' => null,
            'product_image' => UploadedFile::fake()->image('second.png', 100, 100),
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertNotSame($firstPath, $product->product_image);
        Storage::disk(config('products.image_disk'))->assertMissing($firstPath);
        Storage::disk(config('products.image_disk'))->assertExists($product->product_image);
        $secondPath = $product->product_image;

        $this->put(route('products.update', $product), $this->payload([
            'sku' => 'IMAGE-1',
            'barcode' => null,
            'remove_image' => 1,
        ]))->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertNull($product->product_image);
        Storage::disk(config('products.image_disk'))->assertMissing($secondPath);
    }

    public function test_unauthenticated_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        config(['products.public_workspace' => false]);

        $this->get(route('products.index'))->assertForbidden();
        $this->get(route('products.create'))->assertForbidden();
        $this->post(route('products.store'), $this->payload())->assertForbidden();

        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('products.index'))->assertOk();
    }
}
