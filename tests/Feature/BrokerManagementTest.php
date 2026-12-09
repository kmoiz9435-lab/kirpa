<?php

namespace Tests\Feature;

use App\Models\Broker;
use App\Models\Category;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrokerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function createBroker(array $overrides = []): Broker
    {
        return Broker::create(array_merge([
            'broker_code' => Broker::generateCode(),
            'broker_name' => 'Default Broker',
            'mobile' => '+92 300 1234567',
            'applicable_on' => Broker::APPLICABLE_BOTH,
            'commission_type' => Broker::COMMISSION_PERCENT,
            'default_commission_rate' => 2.5,
            'opening_payable' => 0,
            'status' => Broker::STATUS_ACTIVE,
        ], $overrides));
    }

    public function test_broker_crud_and_filters(): void
    {
        $this->get(route('brokers.index'))
            ->assertOk()
            ->assertSee('assets/css/brokers.css', false)
            ->assertSee('assets/js/brokers.js', false);

        $this->get(route('brokers.create'))
            ->assertOk()
            ->assertSee('form-grid--3', false)
            ->assertDontSee('Broker information')
            ->assertDontSee('Contact details')
            ->assertDontSee('Opening balance &amp; status', false)
            ->assertDontSee('Generated automatically when the broker is saved')
            ->assertDontSee('<select id="commission_type"', false)
            ->assertDontSee('<input type="number" id="default_commission_rate"', false)
            ->assertDontSee('<select id="applicable_on"', false)
            ->assertDontSee('name="whatsapp"', false)
            ->assertDontSee('name="email"', false)
            ->assertDontSee('name="city"', false)
            ->assertDontSee('name="tax_id"', false);

        // Minimal UI submission without upfront commission or status works with defaults
        $this->post(route('brokers.store'), [
            'broker_name' => 'Gari Broker',
            'mobile' => '+92 300 4445566',
            'opening_payable' => 0,
            'address' => 'Mandi Gate 2',
            'notes' => 'Per shipment commission',
        ])->assertRedirect(route('brokers.index'))
            ->assertSessionHas('success');

        $gariBroker = Broker::query()->where('broker_name', 'Gari Broker')->firstOrFail();
        $this->assertSame('BRK-00001', $gariBroker->broker_code);
        $this->assertSame(Broker::APPLICABLE_BOTH, $gariBroker->applicable_on);
        $this->assertSame(Broker::STATUS_ACTIVE, $gariBroker->status);
        $this->assertSame('0.0000', (string) $gariBroker->default_commission_rate);

        $this->post(route('brokers.store'), [
            'broker_name' => 'Karim Dalal',
            'mobile' => '+92 300 7778899',
            'whatsapp' => '+92 300 7778899',
            'email' => 'karim@example.test',
            'city' => 'Multan',
            'applicable_on' => 'both',
            'commission_type' => 'percent',
            'default_commission_rate' => 2.5,
            'opening_payable' => 1500,
            'status' => 'active',
        ])->assertRedirect(route('brokers.index'))
            ->assertSessionHas('success');

        $broker = Broker::query()->where('broker_name', 'Karim Dalal')->firstOrFail();
        $this->assertSame('BRK-00002', $broker->broker_code);
        $this->assertSame('1500.00', (string) $broker->opening_payable);

        $this->createBroker(['broker_name' => 'Lahore Agent', 'city' => 'Lahore', 'applicable_on' => 'sales', 'status' => 'inactive']);

        $this->get(route('brokers.index', ['search' => 'Multan']))
            ->assertSee('Karim Dalal')
            ->assertDontSee('Lahore Agent');

        $this->get(route('brokers.index', ['applicable_on' => 'sales', 'status' => 'inactive']))
            ->assertSee('Lahore Agent')
            ->assertDontSee('Karim Dalal');

        $this->put(route('brokers.update', $broker), [
            'broker_code' => 'BRK-HACK',
            'broker_name' => 'Karim Dalal Updated',
            'mobile' => '+92 300 7778899',
            'applicable_on' => 'sales',
            'commission_type' => 'fixed',
            'default_commission_rate' => 500,
            'opening_payable' => 1200,
            'status' => 'active',
        ])->assertRedirect(route('brokers.index'));

        $broker->refresh();
        $this->assertSame('BRK-00002', $broker->broker_code);
        $this->assertSame('Karim Dalal Updated', $broker->broker_name);
        $this->assertSame('1200.00', (string) $broker->opening_payable);

        $this->get(route('brokers.show', $broker))
            ->assertOk()
            ->assertSee('Karim Dalal Updated')
            ->assertSee('1,200.00');
    }

    public function test_broker_validation_and_delete_protection(): void
    {
        $this->post(route('brokers.store'), [
            'broker_name' => 'Bad Broker',
            'mobile' => '123',
            'applicable_on' => 'both',
            'commission_type' => 'percent',
            'default_commission_rate' => 150,
            'status' => 'active',
        ])->assertSessionHasErrors(['mobile', 'default_commission_rate']);

        $unlinked = $this->createBroker(['broker_name' => 'Unlinked Broker']);
        $this->delete(route('brokers.destroy', $unlinked))
            ->assertRedirect(route('brokers.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('brokers', ['id' => $unlinked->id]);

        $linked = $this->createBroker(['broker_name' => 'Linked Broker']);
        $category = Category::firstOrCreate(['category_name' => 'Grain'], ['category_code' => 'GRN']);
        $unit = Unit::firstOrCreate(['unit_name' => 'Kilogram'], ['short_name' => 'KG']);
        $product = Product::create([
            'product_name' => 'Wheat',
            'sku' => 'WHT-1',
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'purchase_price' => 50,
            'sale_price' => 60,
            'opening_stock' => 100,
            'minimum_stock' => 5,
            'status' => Product::STATUS_ACTIVE,
        ]);
        ProductStock::create(['product_id' => $product->id, 'quantity' => 100]);
        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Customer A',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03001112233',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->post(route('sales.store'), [
            'party_id' => $customer->id,
            'broker_id' => $linked->id,
            'broker_commission_type' => 'percent',
            'broker_commission_rate' => 2,
            'sale_date' => '2026-12-01',
            'discount_type' => 'fixed',
            'discount_value' => 0,
            'paid_amount' => 0,
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'sale_price' => 60, 'discount' => 0]],
        ])->assertSessionHasNoErrors();

        $this->delete(route('brokers.destroy', $linked))
            ->assertRedirect(route('brokers.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('brokers', ['id' => $linked->id]);
    }

    public function test_module_brokers_permission_is_enforced_when_role_assigned(): void
    {
        (new RolesAndPermissionsSeeder)->run();
        $this->assertDatabaseHas('permissions', ['slug' => 'module.brokers']);

        $inventoryRole = Role::where('slug', 'inventory-staff')->firstOrFail();
        $inventoryUser = User::factory()->create(['role_id' => $inventoryRole->id]);

        $this->actingAs($inventoryUser)->get(route('brokers.index'))->assertForbidden();

        $brokerPerm = Permission::where('slug', 'module.brokers')->firstOrFail();
        $inventoryRole->permissions()->syncWithoutDetaching([$brokerPerm->id]);

        $this->actingAs($inventoryUser->fresh())->get(route('brokers.index'))->assertOk();
    }
}
