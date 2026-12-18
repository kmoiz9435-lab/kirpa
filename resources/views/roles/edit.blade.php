@extends('layouts.admin')

@section('title', 'Edit Role — ProWave Technologies')
@section('page_title', 'Role Management')
@section('page_subtitle', 'Edit Role')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Edit Role: '.$role->name" :subtitle="$role->is_custom ? 'Custom role' : 'Built-in role'">
        <x-slot:actions><a href="{{ route('roles.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif

    <section class="settings-section">
        <div class="card-body">
            <form method="POST" action="{{ route('roles.update', $role) }}">
                @csrf @method('PUT')
                @include('roles._form', ['role' => $role, 'modules' => $modules, 'selected' => $selected])
                <div class="form-actions"><button type="submit" class="btn btn-primary">Save Role</button><a href="{{ route('roles.index') }}" class="btn btn-outline">Cancel</a></div>
            </form>
        </div>
    </section>
@endsection
