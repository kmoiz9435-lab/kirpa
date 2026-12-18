@extends('layouts.admin')

@section('title', 'Add Custom Role — ProWave Technologies')
@section('page_title', 'Role Management')
@section('page_subtitle', 'Add Custom Role')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add Custom Role" subtitle="Create a custom role and choose module permissions.">
        <x-slot:actions><a href="{{ route('roles.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    <section class="settings-section">
        <div class="card-body">
            <form method="POST" action="{{ route('roles.store') }}">
                @csrf
                @include('roles._form', ['role' => $role, 'modules' => $modules, 'selected' => $selected])
                <div class="form-actions"><button type="submit" class="btn btn-primary">Create Role</button><a href="{{ route('roles.index') }}" class="btn btn-outline">Cancel</a></div>
            </form>
        </div>
    </section>
@endsection
