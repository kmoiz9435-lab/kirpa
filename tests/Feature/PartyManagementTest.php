<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class PartyManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'party_code' => Party::generateCode(),
            'party_name' => 'Acme Traders',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '+971 50 123 4567',
            'whatsapp' => null,
            'email' => 'acme@example.test',
            'address' => '12 Main Street',
            'city' => 'Dubai',
            'opening_receivable' => '1500.00',
            'opening_payable' => '0',
            'notes' => 'Preferred customer.',
            'status' => Party::STATUS_ACTIVE,
        ], $overrides);
    }

    public function test_customer_party_can_be_added_with_generated_code(): void
    {
        $response = $this->post(route('parties.store'), $this->payload());

        $response->assertRedirect(route('parties.index'));
        $response->assertSessionHas('success');

        $party = Party::query()->where('party_name', 'Acme Traders')->firstOrFail();
        $this->assertMatchesRegularExpression('/^PTY-\d{5}$/', $party->party_code);
        $this->assertSame(Party::TYPE_CUSTOMER, $party->party_type);
        $this->assertSame('1500.00', (string) $party->opening_receivable);
        $this->assertSame('0.00', (string) $party->opening_payable);
        $response->assertSessionHas('success');
    }

    public function test_supplier_party_can_be_added_with_opening_payable(): void
    {
        $this->post(route('parties.store'), $this->payload([
            'party_name' => 'Global Supplies',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '+971 50 222 3333',
            'email' => 'supplies@example.test',
            'opening_receivable' => 0,
            'opening_payable' => '2500.50',
        ]))->assertSessionHasNoErrors();

        $party = Party::query()->where('party_name', 'Global Supplies')->firstOrFail();
        $this->assertSame(Party::TYPE_SUPPLIER, $party->party_type);
        $this->assertSame('0.00', (string) $party->opening_receivable);
        $this->assertSame('2500.50', (string) $party->opening_payable);
    }

    public function test_both_type_party_stores_receivable_and_payable_separately(): void
    {
        $this->post(route('parties.store'), $this->payload([
            'party_name' => 'Two Way Partners',
            'party_type' => Party::TYPE_BOTH,
            'mobile' => '+971 50 444 5555',
            'opening_receivable' => '1200.00',
            'opening_payable' => '800.00',
        ]))->assertSessionHasNoErrors();

        $party = Party::query()->where('party_name', 'Two Way Partners')->firstOrFail();
        $this->assertSame(Party::TYPE_BOTH, $party->party_type);
        $this->assertSame('1200.00', (string) $party->opening_receivable);
        $this->assertSame('800.00', (string) $party->opening_payable);
    }

    public function test_generated_party_codes_are_unique(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post(route('parties.store'), $this->payload([
                'party_name' => 'Party Number '.$i,
                'mobile' => '050123'.$i.'000',
                'email' => "party{$i}@example.test",
            ]))->assertSessionHasNoErrors();
        }

        $codes = Party::query()->pluck('party_code');
        $this->assertCount(3, $codes);
        $this->assertSame($codes->count(), $codes->unique()->count());
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^PTY-\d{5}$/', $code);
        }
    }

    public function test_duplicate_party_name_and_mobile_are_rejected(): void
    {
        $this->post(route('parties.store'), $this->payload())->assertSessionHasNoErrors();

        $this->post(route('parties.store'), $this->payload([
            'mobile' => '+971 50 999 0000',
        ]))->assertSessionHasErrors('party_name');

        $this->post(route('parties.store'), $this->payload([
            'party_name' => 'Different Name',
        ]))->assertSessionHasErrors('mobile');

        $this->assertSame(1, Party::query()->count());
    }

    public function test_required_fields_email_mobile_and_negative_balances_are_validated(): void
    {
        $this->post(route('parties.store'), [
            'party_name' => '',
            'party_type' => '',
            'mobile' => '',
            'status' => 'active',
        ])->assertSessionHasErrors(['party_name', 'party_type', 'mobile']);

        $this->post(route('parties.store'), $this->payload([
            'email' => 'not-an-email',
        ]))->assertSessionHasErrors('email');

        $this->post(route('parties.store'), $this->payload([
            'mobile' => 'abc',
        ]))->assertSessionHasErrors('mobile');

        $this->post(route('parties.store'), $this->payload([
            'opening_receivable' => -10,
        ]))->assertSessionHasErrors('opening_receivable');

        $this->post(route('parties.store'), $this->payload([
            'opening_payable' => -5,
        ]))->assertSessionHasErrors('opening_payable');

        $this->assertSame(0, Party::query()->count());
    }

    public function test_party_can_be_edited_without_duplicating_opening_balances(): void
    {
        $party = Party::create($this->payload());

        $response = $this->put(route('parties.update', $party), $this->payload([
            'party_name' => 'Acme Traders LLC',
            'party_type' => Party::TYPE_BOTH,
            'mobile' => '+971 50 777 8888',
            'city' => 'Abu Dhabi',
            'opening_receivable' => '2000.00',
            'opening_payable' => '300.00',
        ]));

        $response->assertRedirect(route('parties.index'));
        $response->assertSessionHasNoErrors();

        $party->refresh();
        $this->assertSame('Acme Traders LLC', $party->party_name);
        $this->assertSame(Party::TYPE_BOTH, $party->party_type);
        $this->assertSame('+971 50 777 8888', $party->mobile);
        $this->assertSame('Abu Dhabi', $party->city);
        $this->assertSame('2000.00', (string) $party->opening_receivable);
        $this->assertSame('300.00', (string) $party->opening_payable);
        $this->assertSame(1, Party::query()->count());
    }

    public function test_party_edit_accepts_own_name_and_mobile_but_rejects_others(): void
    {
        $party = Party::create($this->payload());
        $other = Party::create($this->payload([
            'party_name' => 'Second Party',
            'mobile' => '+971 50 111 2222',
            'email' => 'second@example.test',
        ]));

        $this->put(route('parties.update', $party), $this->payload([
            'party_name' => 'acme traders',
        ]))->assertSessionHasNoErrors();

        $this->put(route('parties.update', $party), $this->payload([
            'party_name' => $other->party_name,
        ]))->assertSessionHasErrors('party_name');

        $this->put(route('parties.update', $party), $this->payload([
            'mobile' => $other->mobile,
        ]))->assertSessionHasErrors('mobile');
    }

    public function test_party_search_and_filters_work(): void
    {
        $customer = Party::create($this->payload());
        $supplier = Party::create($this->payload([
            'party_name' => 'Search Supplier',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '+971 50 333 4444',
            'email' => 'search-supplier@example.test',
        ]));
        $inactive = Party::create($this->payload([
            'party_name' => 'Dormant Party',
            'mobile' => '+971 50 555 6666',
            'email' => 'dormant@example.test',
            'status' => Party::STATUS_INACTIVE,
        ]));

        foreach (['Acme', $customer->party_code, '123 4567'] as $term) {
            $response = $this->get(route('parties.index', ['search' => $term]));
            $response->assertOk();
            $response->assertSee($customer->party_name);
            $response->assertDontSee($supplier->party_name);
        }

        $this->get(route('parties.index', ['party_type' => Party::TYPE_SUPPLIER]))
            ->assertSee($supplier->party_name)
            ->assertDontSee($customer->party_name);

        $this->get(route('parties.index', ['status' => Party::STATUS_INACTIVE]))
            ->assertSee($inactive->party_name)
            ->assertDontSee($customer->party_name);
    }

    public function test_party_list_is_paginated(): void
    {
        foreach (range(1, 18) as $i) {
            Party::create($this->payload([
                'party_name' => 'Paged Party '.$i,
                'mobile' => '0500'.$i.'1234',
                'email' => "paged{$i}@example.test",
            ]));
        }

        $response = $this->get(route('parties.index'));
        $paginator = $response->viewData('parties');

        $response->assertOk();
        $this->assertSame(15, $paginator->perPage());
        $this->assertCount(15, $paginator->items());
    }

    public function test_party_profile_shows_real_data_and_empty_states_for_missing_modules(): void
    {
        $party = Party::create($this->payload([
            'party_type' => Party::TYPE_BOTH,
            'opening_payable' => '450.00',
        ]));

        $response = $this->get(route('parties.show', $party));
        $response->assertOk();

        foreach (['Party Information', 'Contact Information', 'Opening Balances', 'Accounting Summary', 'Transaction History', 'Party Ledger'] as $section) {
            $response->assertSee($section);
        }

        $response->assertSee($party->party_code);
        $response->assertSee('1,500.00');
        $response->assertSee('450.00');
        $response->assertSee('No transactions recorded');
        $response->assertSee('Ledger not connected yet');
        $response->assertSee('Awaiting Sales module');
        $response->assertSee('Awaiting Purchases module');
        $response->assertSee('Awaiting Payments module');

        $summary = $response->viewData('summary');
        $this->assertSame(0.0, $summary['total_sales']);
        $this->assertSame(0.0, $summary['total_purchases']);
        $this->assertSame(0.0, $summary['total_received']);
        $this->assertSame(0.0, $summary['total_paid']);
        $this->assertSame(1500.0, $summary['current_receivable']);
        $this->assertSame(450.0, $summary['current_payable']);
        $this->assertFalse($summary['transactions_integrated']);
    }

    public function test_party_without_transactions_can_be_deleted(): void
    {
        $party = Party::create($this->payload());

        $this->delete(route('parties.destroy', $party))
            ->assertRedirect(route('parties.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('parties', ['id' => $party->id]);
    }

    public function test_party_with_linked_transactions_cannot_be_deleted(): void
    {
        $party = Party::create($this->payload());

        Schema::create('party_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_id');
            $table->decimal('amount', 10, 2)->default(0);
        });

        DB::table('party_ledger_entries')->insert(['party_id' => $party->id, 'amount' => 10]);

        $this->delete(route('parties.destroy', $party))
            ->assertRedirect(route('parties.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('parties', ['id' => $party->id]);

        Schema::drop('party_ledger_entries');
    }

    public function test_list_page_renders_required_assets_and_columns(): void
    {
        Party::create($this->payload());

        $response = $this->get(route('parties.index'));

        $response->assertOk();
        $response->assertSee('assets/css/parties.css', false);
        $response->assertSee('assets/js/parties.js', false);
        foreach (['Party Code', 'Party Name', 'Party Type', 'Mobile', 'Opening Receivable', 'Opening Payable', 'Status', 'Actions'] as $column) {
            $response->assertSee($column);
        }
        $response->assertSee('Add New Party');
        $response->assertSee(route('parties.create'), false);

        $this->get(route('parties.create'))
            ->assertOk()
            ->assertSee('party-form-card--compact', false)
            ->assertSee('form-grid--4', false)
            ->assertSee('<option value="both" selected>', false)
            ->assertDontSee('name="whatsapp"', false)
            ->assertDontSee('name="email"', false)
            ->assertDontSee('name="city"', false);
    }

    public function test_unauthorized_access_is_blocked_when_public_workspace_is_disabled(): void
    {
        auth()->logout();
        $this->get(route('parties.index'))->assertRedirect(route('login'));
        $this->get(route('parties.create'))->assertRedirect(route('login'));
        $this->post(route('parties.store'), $this->payload())->assertRedirect(route('login'));

        $user = User::create([
            'name' => 'Admin',
            'email' => 'party-admin@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($user)->get(route('parties.index'))->assertOk();
    }

    public function test_party_styles_include_responsive_breakpoints(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/parties.css'));

        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('@media (max-width: 575px)', $css);
        $this->assertStringContainsString('.party-table', $css);
    }
}
