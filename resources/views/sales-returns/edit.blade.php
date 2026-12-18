@extends('layouts.admin')

@section('title', 'Edit Sales Return — ProWave Technologies')
@section('page_title', 'Sales Returns')
@section('page_subtitle', 'Edit return voucher')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/returns.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Sales Return {{ $return->return_number }}" subtitle="Reverses the old effects, then restates the return.">
        <x-slot:actions>
            <a href="{{ route('sales-returns.show', $return) }}" class="btn btn-outline">&larr; Back to return</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('returns.partials._form', [
        'kind' => 'sale',
        'action' => route('sales-returns.update', $return),
        'cancelUrl' => route('sales-returns.show', $return),
        'invoice' => $sale,
        'invoices' => $sales,
        'invoiceParam' => 'sale_id',
        'invoiceLabel' => 'Sales Invoice',
        'partyLabel' => 'Customer',
        'priceLabel' => 'Original Sale Price',
        'idField' => 'sale_item_id',
        'invoiceUrl' => route('sales-returns.invoice-data', ['sale' => '__ID__']),
        'settlements' => [
            \App\Models\SaleReturn::SETTLEMENT_INVOICE => 'Adjust against invoice (reduces receivable)',
            \App\Models\SaleReturn::SETTLEMENT_CREDIT => 'Customer credit balance (paid invoice)',
            \App\Models\SaleReturn::SETTLEMENT_CASH => 'Cash refund (decreases cash)',
            \App\Models\SaleReturn::SETTLEMENT_BANK => 'Bank refund (decreases bank)',
        ],
    ])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/returns.js') }}" defer></script>
@endpush
