<?php

namespace Tests\Feature;

use App\Models\Broker;
use App\Models\BrokerCommission;
use App\Models\BrokerPayment;
use App\Models\CashAccount;
use App\Models\ChartOfAccount;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\BrokerCommissionService;
use App\Services\CashAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrokerPaymentCashTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function accountNet(string $code): float
    {
        $id = ChartOfAccount::where('code', $code)->value('id');
        return round((float) JournalLine::where('chart_account_id', $id)->sum('debit') - (float) JournalLine::where('chart_account_id', $id)->sum('credit'), 2);
    }

    public function test_broker_payout_allocates_opening_and_commissions_and_updates_cash_and_accounting(): void
    {
        $bank = CashAccount::create([
            'account_name' => 'Broker Bank',
            'account_type' => 'bank',
            'opening_balance' => 1000,
            'status' => 'active',
        ]);

        $broker = Broker::create([
            'broker_code' => Broker::generateCode(),
            'broker_name' => 'Payout Broker',
            'mobile' => '03005556677',
            'applicable_on' => 'both',
            'commission_type' => 'fixed',
            'default_commission_rate' => 100,
            'opening_payable' => 200,
            'status' => 'active',
        ]);

        $comm = app(BrokerCommissionService::class)->createManual([
            'broker_id' => $broker->id,
            'commission_date' => '2026-12-03',
            'commission_type' => 'fixed',
            'commission_rate' => 300,
        ], null);

        // Insufficient balance blocked
        $this->post(route('brokers.payments.store'), [
            'broker_id' => $broker->id,
            'payment_date' => '2026-12-05',
            'amount' => 1200,
            'method' => 'bank_transfer',
            'account_id' => $bank->id,
            'opening_amount' => 200,
            'allocations' => [$comm->id => 300],
        ])->assertSessionHasErrors('account_id');

        // Pay 150 opening + 250 commission = 400
        $this->post(route('brokers.payments.store'), [
            'broker_id' => $broker->id,
            'payment_date' => '2026-12-05',
            'amount' => 400,
            'method' => 'bank_transfer',
            'account_id' => $bank->id,
            'reference' => 'CHQ-101',
            'opening_amount' => 150,
            'allocations' => [$comm->id => 250],
        ])->assertSessionHasNoErrors();

        $payment = BrokerPayment::latest('id')->firstOrFail();
        $this->assertSame('BPY-00001', $payment->transaction_number);
        $this->assertSame(600.0, app(CashAccountService::class)->balance($bank->fresh()));

        $comm->refresh();
        $this->assertSame('250.00', (string) $comm->paid_amount);
        $this->assertSame('50.00', (string) $comm->due_amount);
        $this->assertSame(BrokerCommission::PAYMENT_PARTIAL, $comm->payment_status);

        // 1310 Broker Commission Payable: Cr 300 (comm) + Dr 400 (payment) = +100 net
        $this->assertSame(100.0, $this->accountNet('1310'));

        // Linked cash account cannot be deleted
        $this->delete(route('payments.accounts.destroy', $bank))->assertSessionHas('error');
        $this->assertDatabaseHas('cash_accounts', ['id' => $bank->id]);

        // Print voucher renders
        $this->get(route('brokers.payments.print', $payment))
            ->assertOk()
            ->assertSee('BPY-00001');

        // Cancelling payment restores cash balance, commission balance, and reverses journal
        $this->post(route('brokers.payments.cancel', $payment))->assertSessionHasNoErrors();

        $this->assertSame(BrokerPayment::STATUS_CANCELLED, $payment->fresh()->status);
        $this->assertSame(1000.0, app(CashAccountService::class)->balance($bank->fresh()));
        $this->assertSame('0.00', (string) $comm->fresh()->paid_amount);
        $this->assertSame('300.00', (string) $comm->fresh()->due_amount);
        $this->assertSame(BrokerCommission::PAYMENT_UNPAID, $comm->fresh()->payment_status);
        $this->assertSame(-300.0, $this->accountNet('1310'));
    }
}
