<?php

namespace App\Http\Controllers;

use App\Models\Todo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TodoController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        if (! in_array($status, ['all', 'pending', 'completed'], true)) {
            $status = 'pending';
        }

        $search = trim($request->string('search')->toString());

        $query = Todo::query()->with('user:id,name');

        if ($status === 'pending') {
            $query->pending();
        } elseif ($status === 'completed') {
            $query->completed();
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%');
            });
        }

        $todos = $query
            ->orderBy('is_completed')
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $today = now()->startOfDay()->toDateString();
        $counts = [
            'all' => Todo::query()->count(),
            'pending' => Todo::query()->pending()->count(),
            'completed' => Todo::query()->completed()->count(),
            'overdue' => Todo::query()->pending()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->count(),
        ];

        return view('todos.index', [
            'todos' => $todos,
            'status' => $status,
            'search' => $search,
            'counts' => $counts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'due_date' => ['nullable', 'date'],
            'priority' => ['nullable', 'in:low,normal,high'],
        ]);

        Todo::create([
            'user_id' => auth()->id(),
            'title' => trim($data['title']),
            'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            'due_date' => $data['due_date'] ?? null,
            'priority' => $data['priority'] ?? Todo::PRIORITY_NORMAL,
            'is_completed' => false,
        ]);

        return back()->with('success', 'Task added to To-Do List.');
    }

    public function toggle(Todo $todo): RedirectResponse
    {
        $completed = ! $todo->is_completed;
        $todo->update([
            'is_completed' => $completed,
            'completed_at' => $completed ? now() : null,
        ]);

        return back()->with('success', $completed ? 'Task marked as completed.' : 'Task reopened.');
    }

    public function destroy(Todo $todo): RedirectResponse
    {
        $todo->delete();

        return back()->with('success', 'Task deleted.');
    }
}
