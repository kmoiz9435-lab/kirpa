<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AdminLayoutTest extends TestCase
{
    use RefreshDatabase;

    
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User::factory()->create());
    }
public function test_admin_panel_base_layout_renders_successfully(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('assets/css/admin.css', false);
        $response->assertSee('assets/js/admin.js', false);
        $response->assertSee('name="viewport"', false);
        $response->assertDontSee('&amp;amp;', false);

        $navItems = [
            'Dashboard',
            'Products',
            'Categories',
            'Units',
            'Parties',
            'Purchases',
            'Sales',
            'Stock',
            'Payments',
            'Reports',
            'Settings',
        ];

        foreach ($navItems as $item) {
            $response->assertSee($item);
        }
    }

    public function test_admin_and_dashboard_routes_redirect_to_root(): void
    {
        $this->get('/admin')->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/');
    }
}
