@extends('layouts.admin')

@section('title', 'New Purchase — ProWave Technologies')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Create purchase invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}?v={{ filemtime(public_path('assets/css/purchases.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="purchase-compact-header">
        <x-admin.page-header title="New Purchase">
            <x-slot:actions>
                <span class="badge bg-light text-dark border" style="font-size:0.85rem; padding:6px 10px;">
                    Invoice # <code class="record-code">{{ $purchase->invoice_number }}</code>
                </span>
                <a href="{{ route('purchases.index') }}" class="btn btn-outline btn-sm">&larr; Back to purchases</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @include('purchases.partials._form')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/invoice-sheet.js') }}?v={{ filemtime(public_path('assets/js/invoice-sheet.js')) }}" defer></script>
    <script src="{{ asset('assets/js/purchases.js') }}?v={{ filemtime(public_path('assets/js/purchases.js')) }}" defer></script>
@endpush
