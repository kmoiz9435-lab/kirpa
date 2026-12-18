@extends('layouts.admin')

@section('title', 'User Management — ProWave Technologies')
@section('page_title', 'Settings')
@section('page_subtitle', 'User Management')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="User Management" subtitle="Add, edit, activate/deactivate users, reset passwords & assign roles.">
        <x-slot:actions>
            <a href="{{ route('settings.index') }}" class="btn btn-outline">Settings</a>
            <a href="{{ route('roles.index') }}" class="btn btn-outline">Roles</a>
            <a href="{{ route('users.create') }}" class="btn btn-primary">+ Add New User</a>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="report-flash report-flash-error">{{ session('error') }}</div>@endif

    <section class="settings-section">
        <div class="card-body">
            <form class="filter-bar" method="GET" action="{{ route('users.index') }}">
                <div class="field field-search">
                    <label class="field-label" for="search">Search</label>
                    <input type="search" id="search" name="search" class="field-input" placeholder="Name, email or phone" value="{{ $search }}">
                </div>
                <div class="field">
                    <label class="field-label" for="role_id">Role</label>
                    <select id="role_id" name="role_id" class="field-input">
                        <option value="">All roles</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected((string) $roleId === (string) $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="field-label" for="status">Status</label>
                    <select id="status" name="status" class="field-input">
                        <option value="">All statuses</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Filter</button>
                @if ($hasFilters)<a href="{{ route('users.index') }}" class="btn btn-outline">Reset</a>@endif
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr><th>User</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td>
                                    <span style="display:inline-flex;align-items:center;gap:9px;">
                                        <span class="avatar">{{ strtoupper(substr($user->name,0,2)) }}</span>
                                        <strong>{{ $user->name }}</strong>
                                    </span>
                                </td>
                                <td>{{ $user->email }}</td>
                                <td>{{ $user->phone ?: '—' }}</td>
                                <td><span class="badge">{{ $user->role?->name ?? '—' }}</span></td>
                                <td><span class="status-badge status-{{ $user->status ?? 'active' }}">{{ ucfirst($user->status ?? 'active') }}</span></td>
                                <td class="text-right">
                                    <div class="actions-cell" style="justify-content:flex-end;">
                                        <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-outline">Edit</a>
                                        <form method="POST" action="{{ route('users.toggle-status', $user) }}" style="display:inline;">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline">{{ $user->isActive() ? 'Deactivate' : 'Activate' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('users.reset-password', $user) }}" style="display:inline;">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline">Reset Password</button>
                                        </form>
                                        <form method="POST" action="{{ route('users.destroy', $user) }}" style="display:inline;" onsubmit="return confirm('Remove this user?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="table-empty-cell">No users match your filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="password-note" style="margin-top:12px;">Existing passwords are never displayed. Reset Password sets a new secure password.</p>

            <div style="margin-top:14px;">{{ $users->links() }}</div>
        </div>
    </section>
@endsection
