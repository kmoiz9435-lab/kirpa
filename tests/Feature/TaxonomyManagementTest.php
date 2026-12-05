<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxonomyManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function categoryPayload(array $overrides = []): array
    {
        return array_merge([
            'category_name' => 'Test Category',
            'category_code' => 'TESTCAT',
            'description' => 'A test category.',
            'status' => 'active',
        ], $overrides);
    }

    private function unitPayload(array $overrides = []): array
    {
        return array_merge([
            'unit_name' => 'Test Unit',
            'short_name' => 'TU',
            'description' => 'A test unit.',
            'status' => 'active',
        ], $overrides);
    }

    private function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'product_name' => 'Test Product',
            'sku' => 'TAX-'.rand(1000, 9999),
            'barcode' => null,
            'category_id' => Category::query()->where('category_name', 'General')->value('id'),
            'unit_id' => Unit::query()->where('short_name', 'PCS')->value('id'),
            'purchase_price' => 10,
            'sale_price' => 20,
            'opening_stock' => 0,
            'minimum_stock' => 0,
            'status' => 'active',
        ], $overrides));
    }

    public function test_default_categories_and_units_exist_without_duplicates(): void
    {
        foreach (['General', 'Electronics', 'Grocery', 'Hardware'] as $name) {
            $this->assertDatabaseHas('categories', ['category_name' => $name, 'status' => 'active']);
        }

        $defaults = [
            'Pieces' => 'PCS', 'Kilogram' => 'KG', 'Gram' => 'GM', 'Liter' => 'LTR',
            'Meter' => 'MTR', 'Box' => 'BOX', 'Dozen' => 'DOZ', 'Packet' => 'PKT',
        ];

        foreach ($defaults as $name => $short) {
            $this->assertDatabaseHas('units', ['unit_name' => $name, 'short_name' => $short, 'status' => 'active']);
            $this->assertSame(1, Unit::query()->where('short_name', $short)->count());
        }

        $this->assertSame(8, Unit::query()->count());
        $this->assertSame(4, Category::query()->count());
        $this->assertNull(Category::query()->where('category_code', '')->first());
    }

    public function test_category_list_shows_required_columns_and_product_counts(): void
    {
        $category = Category::query()->where('category_name', 'General')->firstOrFail();
        $this->makeProduct(['category_id' => $category->id]);

        $response = $this->get(route('categories.index'));

        $response->assertOk();
        $response->assertSee('assets/css/taxonomy.css', false);
        $response->assertSee('assets/js/taxonomy.js', false);
        foreach (['Category Name', 'Code', 'Description', 'Products', 'Status', 'Actions'] as $column) {
            $response->assertSee($column);
        }
        $response->assertSee('General');
        $response->assertSee(route('categories.create'), false);
        $response->assertSee(route('categories.show', $category), false);
    }

    public function test_category_can_be_created(): void
    {
        $response = $this->post(route('categories.store'), $this->categoryPayload([
            'category_name' => '  Mobile Phones  ',
            'category_code' => ' mobile-phones ',
        ]));

        $response->assertRedirect(route('categories.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('categories', [
            'category_name' => 'Mobile Phones',
            'category_code' => 'MOBILE-PHONES',
        ]);
    }

    public function test_duplicate_category_code_and_name_are_rejected(): void
    {
        $this->post(route('categories.store'), $this->categoryPayload())->assertSessionHasNoErrors();

        $this->post(route('categories.store'), $this->categoryPayload([
            'category_name' => 'Another Name',
            'category_code' => 'testcat',
        ]))->assertSessionHasErrors('category_code');

        $this->post(route('categories.store'), $this->categoryPayload([
            'category_name' => 'Test Category',
            'category_code' => 'OTHER',
        ]))->assertSessionHasErrors('category_name');

        $this->assertSame(5, Category::query()->count());
    }

    public function test_category_can_be_edited_and_viewed(): void
    {
        $category = Category::create($this->categoryPayload());

        $this->put(route('categories.update', $category), $this->categoryPayload([
            'category_name' => 'Renamed Category',
            'category_code' => 'RENAMED',
            'status' => 'inactive',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('categories.index'));

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'category_name' => 'Renamed Category',
            'category_code' => 'RENAMED',
            'status' => 'inactive',
        ]);

        $show = $this->get(route('categories.show', $category));
        $show->assertOk();
        $show->assertSee('Renamed Category');
        $show->assertSee('RENAMED');
        $show->assertSee('No products assigned');
    }

    public function test_category_can_be_deleted_only_when_no_products_are_assigned(): void
    {
        $empty = Category::create($this->categoryPayload(['category_code' => 'EMPTY']));
        $this->delete(route('categories.destroy', $empty))->assertRedirect(route('categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $empty->id]);

        $used = Category::query()->where('category_name', 'General')->firstOrFail();
        $this->makeProduct(['category_id' => $used->id]);

        $this->delete(route('categories.destroy', $used))
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('categories', ['id' => $used->id]);
    }

    public function test_category_search_and_status_filter_work(): void
    {
        $wanted = Category::create($this->categoryPayload([
            'category_name' => 'Searchable Category',
            'category_code' => 'FINDME',
        ]));
        $hidden = Category::create($this->categoryPayload([
            'category_name' => 'Hidden Category',
            'category_code' => 'HIDDEN',
        ]));
        $inactive = Category::create($this->categoryPayload([
            'category_name' => 'Inactive Category',
            'category_code' => 'OFFLINE',
            'status' => 'inactive',
        ]));

        foreach (['Searchable', 'FINDME'] as $term) {
            $response = $this->get(route('categories.index', ['search' => $term]));
            $response->assertOk();
            $response->assertSee($wanted->category_name);
            $response->assertDontSee($hidden->category_name);
        }

        $filtered = $this->get(route('categories.index', ['status' => 'inactive']));
        $filtered->assertSee($inactive->category_name);
        $filtered->assertDontSee($wanted->category_name);
    }

    public function test_category_list_is_paginated(): void
    {
        for ($i = 1; $i <= 18; $i++) {
            Category::create($this->categoryPayload([
                'category_name' => 'Paged Category '.$i,
                'category_code' => 'PAGED-'.$i,
            ]));
        }

        $response = $this->get(route('categories.index'));
        $paginator = $response->viewData('categories');

        $response->assertOk();
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());
    }

    public function test_unit_list_shows_required_columns_and_product_counts(): void
    {
        $unit = Unit::query()->where('short_name', 'PCS')->firstOrFail();
        $this->makeProduct(['unit_id' => $unit->id]);

        $response = $this->get(route('units.index'));

        $response->assertOk();
        $response->assertSee('assets/css/taxonomy.css', false);
        foreach (['Unit Name', 'Short Name', 'Description', 'Products', 'Status', 'Actions'] as $column) {
            $response->assertSee($column);
        }
        $response->assertSee('Pieces');
        $response->assertSee('PCS');
        $response->assertSee(route('units.create'), false);
    }

    public function test_unit_can_be_created(): void
    {
        $this->post(route('units.store'), $this->unitPayload([
            'unit_name' => '  Carton  ',
            'short_name' => ' crt ',
        ]))->assertRedirect(route('units.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('units', ['unit_name' => 'Carton', 'short_name' => 'CRT']);
    }

    public function test_duplicate_unit_short_name_and_name_are_rejected(): void
    {
        $this->post(route('units.store'), $this->unitPayload())->assertSessionHasNoErrors();

        $this->post(route('units.store'), $this->unitPayload([
            'unit_name' => 'Other Unit',
            'short_name' => 'tu',
        ]))->assertSessionHasErrors('short_name');

        $this->post(route('units.store'), $this->unitPayload([
            'unit_name' => 'Test Unit',
            'short_name' => 'OTHER',
        ]))->assertSessionHasErrors('unit_name');

        $this->assertSame(9, Unit::query()->count());
    }

    public function test_unit_can_be_edited_and_viewed(): void
    {
        $unit = Unit::create($this->unitPayload());

        $this->put(route('units.update', $unit), $this->unitPayload([
            'unit_name' => 'Renamed Unit',
            'short_name' => 'RENAMED',
            'status' => 'inactive',
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'unit_name' => 'Renamed Unit',
            'short_name' => 'RENAMED',
            'status' => 'inactive',
        ]);

        $show = $this->get(route('units.show', $unit));
        $show->assertOk();
        $show->assertSee('Renamed Unit');
        $show->assertSee('RENAMED');
        $show->assertSee('No products assigned');
    }

    public function test_unit_can_be_deleted_only_when_no_products_are_assigned(): void
    {
        $empty = Unit::create($this->unitPayload(['short_name' => 'EMPTY']));
        $this->delete(route('units.destroy', $empty))->assertRedirect(route('units.index'));
        $this->assertDatabaseMissing('units', ['id' => $empty->id]);

        $used = Unit::query()->where('short_name', 'PCS')->firstOrFail();
        $this->makeProduct(['unit_id' => $used->id]);

        $this->delete(route('units.destroy', $used))->assertSessionHas('error');
        $this->assertDatabaseHas('units', ['id' => $used->id]);
    }

    public function test_unit_search_and_status_filter_work(): void
    {
        $wanted = Unit::create($this->unitPayload([
            'unit_name' => 'Searchable Unit',
            'short_name' => 'FIND',
        ]));
        $hidden = Unit::create($this->unitPayload([
            'unit_name' => 'Hidden Unit',
            'short_name' => 'HIDE',
        ]));
        $inactive = Unit::create($this->unitPayload([
            'unit_name' => 'Inactive Unit',
            'short_name' => 'OFF',
            'status' => 'inactive',
        ]));

        foreach (['Searchable', 'FIND'] as $term) {
            $response = $this->get(route('units.index', ['search' => $term]));
            $response->assertOk();
            $response->assertSee($wanted->unit_name);
            $response->assertDontSee($hidden->unit_name);
        }

        $filtered = $this->get(route('units.index', ['status' => 'inactive']));
        $filtered->assertSee($inactive->unit_name);
        $filtered->assertDontSee($wanted->unit_name);
    }

    public function test_unit_list_is_paginated(): void
    {
        for ($i = 1; $i <= 18; $i++) {
            Unit::create($this->unitPayload([
                'unit_name' => 'Paged Unit '.$i,
                'short_name' => 'PU'.$i,
            ]));
        }

        $response = $this->get(route('units.index'));
        $paginator = $response->viewData('units');

        $response->assertOk();
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());
    }

    public function test_new_product_dropdowns_only_offer_active_categories_and_units(): void
    {
        $activeCategory = Category::query()->where('category_name', 'General')->firstOrFail();
        $activeUnit = Unit::query()->where('short_name', 'PCS')->firstOrFail();
        $inactiveCategory = Category::create($this->categoryPayload([
            'category_name' => 'Disabled Category',
            'category_code' => 'DISABLED',
            'status' => 'inactive',
        ]));
        $inactiveUnit = Unit::create($this->unitPayload([
            'unit_name' => 'Disabled Unit',
            'short_name' => 'DIS',
            'status' => 'inactive',
        ]));

        $response = $this->get(route('products.create'));
        $response->assertOk();
        $response->assertSee($activeCategory->category_name);
        $response->assertSee($activeUnit->short_name);
        $response->assertDontSee($inactiveCategory->category_name);
        $response->assertDontSee($inactiveUnit->unit_name);
    }

    public function test_inactive_assignments_remain_available_on_product_edit(): void
    {
        $category = Category::query()->where('category_name', 'General')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'PCS')->firstOrFail();
        $product = $this->makeProduct(['category_id' => $category->id, 'unit_id' => $unit->id]);

        $category->update(['status' => 'inactive']);
        $unit->update(['status' => 'inactive']);

        $edit = $this->get(route('products.edit', $product));
        $edit->assertOk();
        $edit->assertSee('General');
        $edit->assertSee('Pieces');
        $edit->assertSee('inactive');

        $this->put(route('products.update', $product), [
            'product_name' => 'Still Valid Product',
            'sku' => $product->sku,
            'barcode' => null,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 10,
            'sale_price' => 25,
            'minimum_stock' => 0,
            'status' => 'active',
            'description' => null,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'product_name' => 'Still Valid Product',
        ]);

        // New products, however, may not use deactivated lookups.
        $this->post(route('products.store'), [
            'product_name' => 'Rejected Product',
            'sku' => 'REJECT-1',
            'barcode' => null,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 10,
            'sale_price' => 25,
            'status' => 'active',
        ])->assertSessionHasErrors(['category_id', 'unit_id']);
    }

    public function test_products_page_shows_category_and_unit_names_from_new_schema(): void
    {
        $category = Category::query()->where('category_name', 'Hardware')->firstOrFail();
        $unit = Unit::query()->where('short_name', 'KG')->firstOrFail();
        $this->makeProduct(['product_name' => 'Schema Product', 'category_id' => $category->id, 'unit_id' => $unit->id]);

        $response = $this->get(route('products.index'));
        $response->assertOk();
        $response->assertSee('Schema Product');
        $response->assertSee('Hardware');
        $response->assertSee('Kilogram');
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('categories.index'))->assertRedirect(route('login'));
        $this->get(route('units.index'))->assertRedirect(route('login'));
        $this->post(route('categories.store'), $this->categoryPayload())->assertRedirect(route('login'));
        $this->post(route('units.store'), $this->unitPayload())->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'taxonomy-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('categories.index'))->assertOk();
        $this->actingAs($user)->get(route('units.index'))->assertOk();
    }

    public function test_taxonomy_styles_include_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/taxonomy.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.taxonomy-table', $css);
    }
}
