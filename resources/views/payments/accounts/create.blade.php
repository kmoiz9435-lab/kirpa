@extends('layouts.admin')

@section('title', 'Add Account — ProWave Technologies')
@section('page_title', 'Payments')
@section('page_subtitle', 'Add cash or bank account')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/payments.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add Account" subtitle="Create a cash or bank account for payments.">
        <x-slot:actions>
            <a href="{{ route('payments.accounts.index') }}" class="btn btn-outline">&larr; Back to accounts</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card payment-form-card" aria-label="Add account form">
        <div class="card-body">
            @include('payments.accounts._form', ['account' => new App\Models\CashAccount(['status' => 'active'])])
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/payments.js') }}" defer></script>
@endpush
