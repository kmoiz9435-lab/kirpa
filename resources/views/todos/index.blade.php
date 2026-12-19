@extends('layouts.admin')

@section('title', 'To-Do List — ProWave Technologies')
@section('page_title', 'To-Do List')
@section('page_subtitle', 'Track daily tasks, follow-ups, and reminders')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/todos.css') }}?v={{ filemtime(public_path('assets/css/todos.css')) }}">
@endpush

@section('content')
    <x-admin.page-header title="To-Do List" subtitle="Add tasks, set due dates &amp; priorities, and mark items complete.">
        <x-slot:actions>
            <div class="todo-summary-pills">
                <span class="badge badge-subtle">{{ $counts['pending'] }} Pending</span>
                @if ($counts['overdue'] > 0)
                    <span class="badge notif-badge-urgent">{{ $counts['overdue'] }} Overdue</span>
                @endif
                <span class="badge badge-neutral">{{ $counts['completed'] }} Completed</span>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul style="margin: 0; padding-left: 18px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="card todo-create-card" aria-label="Add new task">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">Add Task</h2>
                <p class="card-subtitle">Create a new reminder or action item.</p>
            </div>
        </div>
        <form action="{{ route('todos.store') }}" method="POST" class="todo-form">
            @csrf
            <div class="todo-form-grid">
                <div class="todo-field todo-field--title">
                    <label for="todoTitle" class="form-label">Task Title <span class="required">*</span></label>
                    <input type="text" id="todoTitle" name="title" class="form-control" value="{{ old('title') }}" placeholder="e.g., Follow up with customer for due payment" required maxlength="255">
                </div>
                <div class="todo-field">
                    <label for="todoDueDate" class="form-label">Due Date</label>
                    <input type="date" id="todoDueDate" name="due_date" class="form-control" value="{{ old('due_date') }}">
                </div>
                <div class="todo-field">
                    <label for="todoPriority" class="form-label">Priority</label>
                    <select id="todoPriority" name="priority" class="form-control">
                        <option value="normal" @selected(old('priority', 'normal') === 'normal')>Normal</option>
                        <option value="high" @selected(old('priority') === 'high')>High</option>
                        <option value="low" @selected(old('priority') === 'low')>Low</option>
                    </select>
                </div>
                <div class="todo-field todo-field--notes">
                    <label for="todoNotes" class="form-label">Notes (optional)</label>
                    <input type="text" id="todoNotes" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Extra details..." maxlength="1000">
                </div>
                <div class="todo-field todo-field--submit">
                    <button type="submit" class="btn btn-primary">Add Task</button>
                </div>
            </div>
        </form>
    </section>

    <section class="card" aria-label="Task list">
        <div class="card-header todo-list-header">
            <div class="todo-filter-tabs" role="tablist" aria-label="Filter tasks">
                <a href="{{ route('todos.index', ['status' => 'pending', 'search' => $search]) }}" class="todo-tab {{ $status === 'pending' ? 'is-active' : '' }}">Pending ({{ $counts['pending'] }})</a>
                <a href="{{ route('todos.index', ['status' => 'completed', 'search' => $search]) }}" class="todo-tab {{ $status === 'completed' ? 'is-active' : '' }}">Completed ({{ $counts['completed'] }})</a>
                <a href="{{ route('todos.index', ['status' => 'all', 'search' => $search]) }}" class="todo-tab {{ $status === 'all' ? 'is-active' : '' }}">All ({{ $counts['all'] }})</a>
            </div>
            <form action="{{ route('todos.index') }}" method="GET" class="todo-search-form">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" placeholder="Search tasks..." aria-label="Search tasks">
                <button type="submit" class="btn btn-outline btn-sm">Search</button>
            </form>
        </div>

        <div class="todo-items">
            @forelse ($todos as $todo)
                @php
                    $overdue = $todo->isOverdue();
                    $dueToday = $todo->isDueToday();
                @endphp
                <div class="todo-row {{ $todo->is_completed ? 'is-completed' : '' }} {{ $overdue ? 'is-overdue' : '' }}">
                    <form action="{{ route('todos.toggle', $todo) }}" method="POST" class="todo-toggle-form">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="todo-check-btn {{ $todo->is_completed ? 'is-checked' : '' }}" aria-label="{{ $todo->is_completed ? 'Mark as pending' : 'Mark as completed' }}" title="{{ $todo->is_completed ? 'Reopen task' : 'Complete task' }}">
                            @if ($todo->is_completed)
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12" /></svg>
                            @endif
                        </button>
                    </form>

                    <div class="todo-main">
                        <div class="todo-title-line">
                            <span class="todo-title">{{ $todo->title }}</span>
                            <span class="todo-priority todo-priority--{{ $todo->priority }}">{{ ucfirst($todo->priority) }}</span>
                            @if ($overdue)
                                <span class="stock-badge stock-badge--out">Overdue</span>
                            @elseif ($dueToday)
                                <span class="stock-badge stock-badge--low">Due Today</span>
                            @elseif ($todo->due_date)
                                <span class="todo-due-chip">Due {{ $todo->due_date->format('d M Y') }}</span>
                            @endif
                        </div>
                        @if ($todo->notes)
                            <p class="todo-notes">{{ $todo->notes }}</p>
                        @endif
                    </div>

                    <form action="{{ route('todos.destroy', $todo) }}" method="POST" class="todo-delete-form" onsubmit="return confirm('Delete this task?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline btn-sm todo-delete-btn" title="Delete task">Delete</button>
                    </form>
                </div>
            @empty
                <div class="todo-empty">
                    <x-admin.empty-state title="No tasks found" description="Add a task above to keep track of your daily work." />
                </div>
            @endforelse
        </div>

        @if ($todos->hasPages())
            <div class="card-footer">
                {{ $todos->links() }}
            </div>
        @endif
    </section>
@endsection
