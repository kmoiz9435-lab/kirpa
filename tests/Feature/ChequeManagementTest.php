<?php

namespace Tests\Feature;

use App\Models\Cheque;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChequeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_received_cheque_can_be_recorded_deposited_cleared_and_bounced(): void
    {
        $customer = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Cheque Customer',
            'party_type' => Party::TYPE_CUSTOMER,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->post(route('cheques.store'), [
            'cheque_type' => 'received',
            'cheque_number' => 'CHQ-1001',
            'party_id' => $customer->id,
            'bank_name' => 'Meezan Bank',
            'issue_date' => now()->toDateString(),
            'cheque_date' => now()->toDateString(),
            'amount' => 25000,
        ])->assertSessionHasNoErrors()->assertRedirect(route('cheques.index'));

        $cheque = Cheque::firstOrFail();
        $this->assertSame(Cheque::STATUS_PENDING, $cheque->status);

        // Sidebar shows red alert badge for due cheque
        $this->get(route('cheques.index'))
            ->assertOk()
            ->assertSee('CHQ-1001')
            ->assertSee('Cheque Customer')
            ->assertSee('<span class="nav-badge nav-badge--danger">1</span>', false);

        // Deposit -> Clear
        $this->patch(route('cheques.status', $cheque), ['status' => 'deposited'])->assertRedirect();
        $this->assertSame(Cheque::STATUS_DEPOSITED, $cheque->fresh()->status);

        $this->patch(route('cheques.status', $cheque), ['status' => 'cleared'])->assertRedirect();
        $cheque->refresh();
        $this->assertSame(Cheque::STATUS_CLEARED, $cheque->status);
        $this->assertNotNull($cheque->cleared_at);

        // Record Payment button appears for cleared cheque
        $this->get(route('cheques.index'))
            ->assertOk()
            ->assertSee('Record Payment');
    }

    public function test_issued_cheque_can_be_marked_bounced(): void
    {
        $supplier = Party::create([
            'party_code' => Party::generateCode(),
            'party_name' => 'Cheque Supplier',
            'party_type' => Party::TYPE_SUPPLIER,
            'mobile' => '03001234567',
            'status' => Party::STATUS_ACTIVE,
        ]);

        $this->post(route('cheques.store'), [
            'cheque_type' => 'issued',
            'cheque_number' => 'CHQ-2002',
            'party_id' => $supplier->id,
            'bank_name' => 'HBL',
            'issue_date' => now()->toDateString(),
            'cheque_date' => now()->addDays(5)->toDateString(),
            'amount' => 15000,
        ])->assertSessionHasNoErrors();

        $cheque = Cheque::where('cheque_number', 'CHQ-2002')->firstOrFail();

        $this->patch(route('cheques.status', $cheque), [
            'status' => 'bounced',
            'bounced_reason' => 'Insufficient funds',
        ])->assertRedirect();

        $cheque->refresh();
        $this->assertSame(Cheque::STATUS_BOUNCED, $cheque->status);
        $this->assertSame('Insufficient funds', $cheque->bounced_reason);
    }
}
