<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }
public function test_dashboard_renders_within_admin_layout(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        // Existing admin layout + dashboard-scoped stylesheet/JS
        $response->assertSee('assets/css/admin.css', false);
        $response->assertSee('assets/js/admin.js', false);
        $response->assertSee('assets/css/dashboard.css', false);
        $response->assertSee('assets/js/dashboard.js', false);
        $response->assertSee('app-shell', false);
        $response->assertSee('adminSidebar', false);
    }

    public function test_top_summary_cards_are_present(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);

        $metrics = [
            'Total Sales',
            'Total Purchases',
            'Total Customers',
            'Total Suppliers',
            'Total Products',
            'Total Stock Value',
            'Total Receivables',
            'Total Payables',
        ];

        foreach ($metrics as $metric) {
            $response->assertSee($metric);
        }
    }

    public function test_sales_and_purchase_overview_is_present(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Sales &amp; Purchase Overview', false);
        $response->assertSee('Daily Sales Summary');
        $response->assertSee('Monthly Sales Summary');
        $response->assertSee('Purchase Overview');
        // Vanilla JS + CSS graphical chart target
        $response->assertSee('salesPurchaseChart', false);
        $response->assertSee('chartColumns', false);
    }

    public function test_recent_transactions_are_present_with_placeholder_states(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Recent Sales');
        $response->assertSee('Recent Purchases');
        $response->assertSee('Invoice Number');
        $response->assertSee('Party Name');
        $response->assertSee('Date');
        $response->assertSee('Amount');
        $response->assertSee('Payment Status');
        // Backend not implemented yet -> clearly marked empty states, no fake records
        $response->assertSee('No sales invoices yet');
        $response->assertSee('No purchase bills yet');
    }

    public function test_quick_actions_are_present(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('New Sale');
        $response->assertSee('New Purchase');
        $response->assertSee('Add Product');
        $response->assertSee('Add Party');
    }

    public function test_stock_overview_is_present(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Stock Overview');
        $response->assertSee('Total Products');
        $response->assertSee('Low Stock Products');
        $response->assertSee('Out of Stock Products');
        $response->assertSee('Available Stock');
    }

    public function test_dashboard_filters_are_present(): void
    {
        $response = $this->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Today');
        $response->assertSee('This Week');
        $response->assertSee('This Month');
        $response->assertSee('Custom Date Range');
        $response->assertSee('customDateForm', false);
    }
}
