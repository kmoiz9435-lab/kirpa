@extends('layouts.admin')

@section('title', 'New Purchase Order — ProWave Technologies')
@section('page_title', 'Purchase Orders')
@section('page_subtitle', 'Create purchase order')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Purchase Order" subtitle="Record an order with a supplier before stock arrives.">
        <x-slot:actions>
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline">&larr; Purchase Orders</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card">
        <div class="card-body" style="padding: 20px;">
            @include('partials._order-form', [
                'action' => route('purchase-orders.store'),
                'cancelUrl' => route('purchase-orders.index'),
                'partyLabel' => 'Supplier',
                'dateField' => 'expected_date',
                'dateLabel' => 'Expected Date',
                'parties' => $parties,
                'brokers' => $brokers,
                'products' => $products,
                'submitLabel' => 'Save Purchase Order',
            ])
        </div>
    </section>
@endsection
