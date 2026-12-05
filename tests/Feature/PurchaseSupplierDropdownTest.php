<?php

namespace Tests\Feature;

use App\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: Purchase Supplier dropdown shows active Supplier + Both, excludes
 * Customer-only + inactive. (Root cause was data, not query/binding/JS.)
 */
class PurchaseSupplierDropdownTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }

    public function test_active_supplier_and_both_appear_customer_and_inactive_excluded(): void
    {
        Party::create(['party_code' => 'C', 'party_name' => 'Acme Customer', 'party_type' => 'customer', 'mobile' => '1111111', 'status' => 'active']);
        Party::create(['party_code' => 'S', 'party_name' => 'Acme Supplier', 'party_type' => 'supplier', 'mobile' => '2222222', 'status' => 'active']);
        Party::create(['party_code' => 'B', 'party_name' => 'Acme Both', 'party_type' => 'both', 'mobile' => '3333333', 'status' => 'active']);
        Party::create(['party_code' => 'I', 'party_name' => 'Inactive Supplier', 'party_type' => 'supplier', 'mobile' => '4444444', 'status' => 'inactive']);

        $res = $this->get(route('purchases.create'));
        $res->assertStatus(200);
        $html = $res->getContent();

        $this->assertStringContainsString('name="party_id"', $html);
        $this->assertStringContainsString('Acme Supplier', $html);
        $this->assertStringContainsString('Acme Both', $html);
        $this->assertStringNotContainsString('Acme Customer', $html);
        $this->assertStringNotContainsString('Inactive Supplier', $html);
    }
}
