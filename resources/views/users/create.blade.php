@extends('layouts.admin')

@section('title', 'Add User — ProWave Technologies')
@section('page_title', 'User Management')
@section('page_subtitle', 'Add New User')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add New User" subtitle="Create a workspace user and assign a role.">
        <x-slot:actions><a href="{{ route('users.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    <section class="settings-section">
        <div class="card-body">
            <form method="POST" action="{{ route('users.store') }}">
                @csrf
                @include('users._form', ['user' => $user, 'roles' => $roles])
                <div class="form-actions"><button type="submit" class="btn btn-primary">Create User</button><a href="{{ route('users.index') }}" class="btn btn-outline">Cancel</a></div>
            </form>
        </div>
    </section>
@endsection
