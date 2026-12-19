@extends('layouts.admin')

@section('title', 'Add Warehouse — ProWave Technologies')
@section('page_title', 'Warehouses')
@section('page_subtitle', 'Create warehouse')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add Warehouse" subtitle="Create a new godown or storage location.">
        <x-slot:actions>
            <a href="{{ route('warehouses.index') }}" class="btn btn-outline">&larr; Warehouses</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-form-card">
        <div class="card-body">
            @include('stock.partials.flash')
            <form method="POST" action="{{ route('warehouses.store') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-field">
                        <label for="name" class="form-label">Warehouse Name <span class="required">*</span></label>
                        <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required maxlength="120" placeholder="e.g. City Godown">
                    </div>
                    <div class="form-field">
                        <label for="code" class="form-label">Code <span class="required">*</span></label>
                        <input type="text" id="code" name="code" class="form-control" value="{{ old('code', $warehouse->code) }}" required maxlength="40">
                    </div>
                    <div class="form-field">
                        <label for="location" class="form-label">Location</label>
                        <input type="text" id="location" name="location" class="form-control" value="{{ old('location') }}" maxlength="255" placeholder="Address / area">
                    </div>
                    <div class="form-field">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone') }}" maxlength="40">
                    </div>
                    <div class="form-field">
                        <label for="status" class="form-label">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                            <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="form-field" style="justify-content: flex-end;">
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="is_default" value="1" @checked(old('is_default'))>
                            <span>Set as Default Warehouse</span>
                        </label>
                    </div>
                </div>
                <div class="form-footer">
                    <a href="{{ route('warehouses.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">Save Warehouse</button>
                </div>
            </form>
        </div>
    </section>
@endsection
