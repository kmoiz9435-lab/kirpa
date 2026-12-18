@extends('layouts.admin')

@section('title', 'My Profile — ProWave Technologies')
@section('page_title', 'Settings')
@section('page_subtitle', 'User Profile')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="My Profile" subtitle="Update your name, email, phone and password.">
        <x-slot:actions><a href="{{ route('settings.index') }}" class="btn btn-outline">Settings</a></x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif

    <section class="settings-section">
        <div class="card-body">
            @if ($user)
                <p style="margin-bottom:16px;">
                    <span class="badge">Role: {{ $user->role?->name ?? '—' }}</span>
                    <span class="status-badge status-{{ $user->status ?? 'active' }}">{{ ucfirst($user->status ?? 'active') }}</span>
                </p>

                <form method="POST" action="{{ route('users.profile.update') }}">
                    @csrf @method('PATCH')
                    <div class="form-grid">
                        <div class="field"><label class="field-label" for="name">Full Name</label><input type="text" id="name" name="name" class="field-input" value="{{ old('name', $user->name) }}" required></div>
                        <div class="field"><label class="field-label" for="email">Email</label><input type="email" id="email" name="email" class="field-input" value="{{ old('email', $user->email) }}" required></div>
                        <div class="field"><label class="field-label" for="phone">Phone</label><input type="text" id="phone" name="phone" class="field-input" value="{{ old('phone', $user->phone) }}"></div>
                        <div class="field"><label class="field-label" for="password">New Password</label><input type="password" id="password" name="password" class="field-input" autocomplete="new-password" minlength="8"><span class="password-note">Leave blank to keep current. Existing password never shown.</span></div>
                        <div class="field field-full"><label class="field-label" for="password_confirmation">Confirm New Password</label><input type="password" id="password_confirmation" name="password_confirmation" class="field-input" autocomplete="new-password"></div>
                    </div>
                    <div class="form-actions"><button type="submit" class="btn btn-primary">Update Profile</button></div>
                </form>
            @else
                <x-admin.empty-state title="Not signed in" description="No authenticated user. Profile editing requires an authenticated account." />
            @endif
        </div>
    </section>
@endsection
