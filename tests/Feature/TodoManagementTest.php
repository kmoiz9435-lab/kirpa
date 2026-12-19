<?php

namespace Tests\Feature;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_user_can_create_toggle_and_delete_todos(): void
    {
        $this->post(route('todos.store'), [
            'title' => 'Call supplier for rate confirmation',
            'notes' => 'Check rice stock rates',
            'due_date' => now()->addDays(2)->toDateString(),
            'priority' => 'high',
        ])->assertRedirect();

        $todo = Todo::firstOrFail();
        $this->assertSame('Call supplier for rate confirmation', $todo->title);
        $this->assertSame('high', $todo->priority);
        $this->assertFalse($todo->is_completed);

        $this->get(route('todos.index'))
            ->assertOk()
            ->assertSee('Call supplier for rate confirmation')
            ->assertSee('Pending (1)');

        // Toggle complete
        $this->patch(route('todos.toggle', $todo))->assertRedirect();
        $todo->refresh();
        $this->assertTrue($todo->is_completed);
        $this->assertNotNull($todo->completed_at);

        $this->get(route('todos.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Call supplier for rate confirmation');

        // Delete
        $this->delete(route('todos.destroy', $todo))->assertRedirect();
        $this->assertDatabaseCount('todos', 0);
    }

    public function test_overdue_todo_shows_red_alert_in_sidebar_and_appears_on_dashboard(): void
    {
        Todo::create([
            'title' => 'Collect overdue cheque',
            'due_date' => now()->subDay()->toDateString(),
            'priority' => 'high',
            'is_completed' => false,
        ]);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('To-Do List')
            ->assertSee('Collect overdue cheque')
            ->assertSee('Overdue')
            ->assertSee('<span class="nav-badge nav-badge--danger">1</span>', false);
    }
}
