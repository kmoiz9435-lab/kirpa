@extends('layouts.admin')

@section('title', 'New Purchase Return — ProWave Technologies')
@section('page_title', 'Purchase Returns')
@section('page_subtitle', 'Create return voucher')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/returns.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Purchase Return" subtitle="Select a purchase invoice, choose products and post the return.">
        <x-slot:actions>
            <a href="{{ route('purchase-returns.index') }}" class="btn btn-outline">&larr; Back to returns</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('returns.partials._form', [
        'kind' => 'purchase',
        'action' => route('purchase-returns.store'),
        'cancelUrl' => route('purchase-returns.index'),
        'invoice' => $purchase,
        'invoices' => $purchases,
        'invoiceParam' => 'purchase_id',
        'invoiceLabel' => 'Purchase Invoice',
        'partyLabel' => 'Supplier',
        'priceLabel' => 'Original Purchase Price',
        'idField' => 'purchase_item_id',
        'invoiceUrl' => route('purchase-returns.invoice-data', ['purchase' => '__ID__']),
        'settlements' => [
            \App\Models\PurchaseReturn::SETTLEMENT_INVOICE => 'Adjust against invoice (reduces payable)',
            \App\Models\PurchaseReturn::SETTLEMENT_CREDIT => 'Supplier credit balance (paid invoice)',
            \App\Models\PurchaseReturn::SETTLEMENT_CASH => 'Supplier refund — cash received',
            \App\Models\PurchaseReturn::SETTLEMENT_BANK => 'Supplier refund — bank received',
        ],
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/returns.js') }}" defer></script>
@endpush
