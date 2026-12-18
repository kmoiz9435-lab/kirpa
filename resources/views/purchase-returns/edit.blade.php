@extends('layouts.admin')

@section('title', 'Edit Purchase Return — ProWave Technologies')
@section('page_title', 'Purchase Returns')
@section('page_subtitle', 'Edit return voucher')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/returns.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Purchase Return {{ $return->return_number }}" subtitle="Reverses the old effects, then restates the return.">
        <x-slot:actions>
            <a href="{{ route('purchase-returns.show', $return) }}" class="btn btn-outline">&larr; Back to return</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('returns.partials._form', [
        'kind' => 'purchase',
        'action' => route('purchase-returns.update', $return),
        'cancelUrl' => route('purchase-returns.show', $return),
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
