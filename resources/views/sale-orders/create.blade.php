@extends('layouts.admin')

@section('title', 'New Sale Order — ProWave Technologies')
@section('page_title', 'Sale Orders')
@section('page_subtitle', 'Create sale order')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Sale Order" subtitle="Record a customer order before dispatching stock.">
        <x-slot:actions>
            <a href="{{ route('sale-orders.index') }}" class="btn btn-outline">&larr; Sale Orders</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card">
        <div class="card-body" style="padding: 20px;">
            @include('partials._order-form', [
                'action' => route('sale-orders.store'),
                'cancelUrl' => route('sale-orders.index'),
                'partyLabel' => 'Customer',
                'dateField' => 'delivery_date',
                'dateLabel' => 'Delivery Date',
                'parties' => $parties,
                'brokers' => $brokers,
                'products' => $products,
                'submitLabel' => 'Save Sale Order',
            ])
        </div>
    </section>
@endsection
