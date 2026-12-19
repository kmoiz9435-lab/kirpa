@extends('layouts.admin')

@section('title', 'Edit Warehouse — ProWave Technologies')
@section('page_title', 'Warehouses')
@section('page_subtitle', 'Update '.$warehouse->name)

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Edit: '.$warehouse->name" subtitle="Update warehouse details.">
        <x-slot:actions>
            <a href="{{ route('warehouses.index') }}" class="btn btn-outline">&larr; Warehouses</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-form-card">
        <div class="card-body">
            @include('stock.partials.flash')
            <form method="POST" action="{{ route('warehouses.update', $warehouse) }}">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="form-field">
                        <label for="name" class="form-label">Warehouse Name <span class="required">*</span></label>
                        <input type="text" id="name" name="name" class="form-control" value="{{ old('name', $warehouse->name) }}" required maxlength="120">
                    </div>
                    <div class="form-field">
                        <label for="code" class="form-label">Code <span class="required">*</span></label>
                        <input type="text" id="code" name="code" class="form-control" value="{{ old('code', $warehouse->code) }}" required maxlength="40">
                    </div>
                    <div class="form-field">
                        <label for="location" class="form-label">Location</label>
                        <input type="text" id="location" name="location" class="form-control" value="{{ old('location', $warehouse->location) }}" maxlength="255">
                    </div>
                    <div class="form-field">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone', $warehouse->phone) }}" maxlength="40">
                    </div>
                    <div class="form-field">
                        <label for="status" class="form-label">Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="active" @selected(old('status', $warehouse->status) === 'active')>Active</option>
                            <option value="inactive" @selected(old('status', $warehouse->status) === 'inactive')>Inactive</option>
                        </select>
                    </div>
                    <div class="form-field" style="justify-content: flex-end;">
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $warehouse->is_default))>
                            <span>Set as Default Warehouse</span>
                        </label>
                    </div>
                </div>
                <div class="form-footer">
                    <a href="{{ route('warehouses.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary">Update Warehouse</button>
                </div>
            </form>
        </div>
    </section>
@endsection
