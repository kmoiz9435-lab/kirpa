@extends('layouts.admin')

@section('title', 'Edit User — ProWave Technologies')
@section('page_title', 'User Management')
@section('page_subtitle', 'Edit User')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Edit User: '.$user->name" subtitle="Update details, role, status or reset password.">
        <x-slot:actions><a href="{{ route('users.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    <section class="settings-section">
        <div class="card-body">
            <form method="POST" action="{{ route('users.update', $user) }}">
                @csrf @method('PUT')
                @include('users._form', ['user' => $user, 'roles' => $roles])
                <div class="form-actions"><button type="submit" class="btn btn-primary">Save Changes</button><a href="{{ route('users.index') }}" class="btn btn-outline">Cancel</a></div>
            </form>
        </div>
    </section>
@endsection
