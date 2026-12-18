@extends('layouts.admin')

@section('title', 'Role Management — ProWave Technologies')
@section('page_title', 'Settings')
@section('page_subtitle', 'Role & Permission Management')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Role Management" subtitle="Built-in roles, custom roles and module-wise permissions.">
        <x-slot:actions>
            <a href="{{ route('settings.index') }}" class="btn btn-outline">Settings</a>
            <a href="{{ route('users.index') }}" class="btn btn-outline">Users</a>
            <a href="{{ route('roles.create') }}" class="btn btn-primary">+ Add Custom Role</a>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="report-flash report-flash-error">{{ session('error') }}</div>@endif

    <section class="settings-section">
        <div class="card-body">
            <form class="filter-bar" method="GET" action="{{ route('roles.index') }}">
                <div class="field field-search"><label class="field-label" for="search">Search</label><input type="search" id="search" name="search" class="field-input" value="{{ $search }}"></div>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>Role</th><th>Type</th><th>Users</th><th>Permissions</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($roles as $role)
                            <tr>
                                <td><strong>{{ $role->name }}</strong><div class="field-hint">{{ $role->slug }}</div></td>
                                <td><span class="badge">{{ $role->is_custom ? 'Custom' : 'Built-in' }}</span></td>
                                <td>{{ $role->users_count }}</td>
                                <td>{{ $role->permissions->count() }} module(s)</td>
                                <td><span class="status-badge status-{{ $role->status }}">{{ ucfirst($role->status) }}</span></td>
                                <td class="text-right">
                                    <div class="actions-cell" style="justify-content:flex-end;">
                                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-outline">Edit &amp; Permissions</a>
                                        @if ($role->is_custom)
                                            <form method="POST" action="{{ route('roles.destroy', $role) }}" style="display:inline;" onsubmit="return confirm('Delete this custom role?');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="table-empty-cell">No roles found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="margin-top:14px;">{{ $roles->links() }}</div>
        </div>
    </section>

    <section class="settings-section" style="margin-top:20px;">
        <div class="card-header"><h2 class="card-title">Module-wise Permissions</h2><p class="card-subtitle">Permissions assignable to roles.</p></div>
        <div class="card-body">
            <div class="perm-matrix">
                @foreach (\App\Models\Permission::orderBy('module')->orderBy('name')->get()->groupBy('module') as $module => $perms)
                    <div class="perm-group">
                        <p class="perm-group-title">{{ \Illuminate\Support\Str::headline($module) }}</p>
                        @foreach ($perms as $p)<div class="perm-item"><span>{{ $p->name }}</span><code class="field-hint">{{ $p->slug }}</code></div>@endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
