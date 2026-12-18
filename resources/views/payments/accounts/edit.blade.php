@extends('layouts.admin')

@section('title', 'Edit Account — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Edit cash or bank account')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Account" subtitle="Update account details and status.">
        <x-slot:actions>
            <a href="{{ route('payments.accounts.index') }}" class="btn btn-outline">&larr; Back to accounts</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card payment-form-card" aria-label="Edit account form">
        <div class="card-body">
            @include('payments.accounts._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
