@extends('layouts.admin')

@section('title', 'Settings — ProWave Technologies')
@section('page_title', 'Settings')
@section('page_subtitle', 'Company profile, localization & workspace')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Company Settings" subtitle="Company information shown on invoices, receipts, vouchers & printable reports.">
        <x-slot:actions>
            <a href="{{ route('users.index') }}" class="btn btn-outline">User Management</a>
            <a href="{{ route('roles.index') }}" class="btn btn-outline">Roles &amp; Permissions</a>
        </x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="report-flash report-flash-error">{{ session('error') }}</div>@endif

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="settings-section">
        @csrf
        @method('PUT')

        <div class="card-body">
            <h2 class="card-title" style="margin-bottom:14px;">Company Information</h2>

            <div class="form-grid">
                <div class="field field-full">
                    <label class="field-label" for="company_name">Company Name</label>
                    <input type="text" id="company_name" name="company_name" class="field-input" value="{{ old('company_name', $setting->company_name) }}" maxlength="150">
                    @error('company_name')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field field-full">
                    <label class="field-label" for="company_logo">Company Logo</label>
                    @if ($setting->company_logo && $company->logoUrl())
                        <img src="{{ $company->logoUrl() }}" alt="Company logo" class="company-logo-preview">
                    @endif
                    <input type="file" id="company_logo" name="company_logo" class="field-input" accept="image/*" style="height:auto;padding:8px;">
                    <span class="field-hint">JPG/PNG/WebP/SVG, max 2 MB. Leave empty to keep current logo.</span>
                    @error('company_logo')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field field-full">
                    <label class="field-label" for="company_address">Company Address</label>
                    <textarea id="company_address" name="company_address" class="field-input" maxlength="1000">{{ old('company_address', $setting->company_address) }}</textarea>
                </div>

                <div class="field">
                    <label class="field-label" for="company_phone">Phone Number</label>
                    <input type="text" id="company_phone" name="company_phone" class="field-input" value="{{ old('company_phone', $setting->company_phone) }}" maxlength="20">
                </div>

                <div class="field">
                    <label class="field-label" for="company_email">Email Address</label>
                    <input type="email" id="company_email" name="company_email" class="field-input" value="{{ old('company_email', $setting->company_email) }}" maxlength="150">
                    @error('company_email')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field">
                    <label class="field-label" for="company_website">Website</label>
                    <input type="text" id="company_website" name="company_website" class="field-input" value="{{ old('company_website', $setting->company_website) }}" maxlength="150" placeholder="https://">
                </div>

                <div class="field">
                    <label class="field-label" for="tax_registration_number">Tax / Registration Number <span class="field-hint">(optional)</span></label>
                    <input type="text" id="tax_registration_number" name="tax_registration_number" class="field-input" value="{{ old('tax_registration_number', $setting->tax_registration_number) }}" maxlength="100">
                </div>
            </div>

            <h2 class="card-title" style="margin:22px 0 14px;">Localization</h2>
            <div class="form-grid">
                <div class="field">
                    <label class="field-label" for="currency">Currency <span class="req">*</span></label>
                    <select id="currency" name="currency" class="field-input">
                        @foreach ($currencies as $cur)
                            <option value="{{ $cur }}" @selected(old('currency', $setting->currency ?: 'PKR') === $cur)>{{ $cur }}</option>
                        @endforeach
                    </select>
                    <span class="field-hint">Default PKR</span>
                </div>
                <div class="field">
                    <label class="field-label" for="date_format">Date Format <span class="req">*</span></label>
                    <select id="date_format" name="date_format" class="field-input">
                        @foreach ($dateFormats as $fmt)
                            <option value="{{ $fmt }}" @selected(old('date_format', $setting->date_format ?: 'd M Y') === $fmt)>{{ $fmt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label class="field-label" for="timezone">Time Zone <span class="req">*</span></label>
                    <select id="timezone" name="timezone" class="field-input">
                        @foreach ($timezones as $tz)
                            <option value="{{ $tz }}" @selected(old('timezone', $setting->timezone ?: 'Asia/Karachi') === $tz)>{{ $tz }}</option>
                        @endforeach
                    </select>
                    <span class="field-hint">Default Asia/Karachi</span>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </div>
        </div>
    </form>

    <section class="settings-section" style="margin-top:20px;">
        <div class="card-header"><h2 class="card-title">Workspace Access</h2></div>
        <div class="card-body">
            <p class="field-hint" style="margin-bottom:12px;">Manage users, roles and module-wise permissions. Built-in Super Admin always retains full access.</p>
            <div class="actions-cell">
                <a href="{{ route('users.index') }}" class="btn btn-outline">User Management</a>
                <a href="{{ route('roles.index') }}" class="btn btn-outline">Role Management</a>
                <a href="{{ route('users.profile') }}" class="btn btn-outline">My Profile</a>
            </div>
        </div>
    </section>
@endsection
