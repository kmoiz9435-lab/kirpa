@extends('layouts.admin')

@section('title', 'New Sale — ProWave Technologies')
@section('page_title', 'Sales')
@section('page_subtitle', 'Create sale invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}?v={{ filemtime(public_path('assets/css/sales.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="invoice-compact-header">
        <x-admin.page-header title="New Sale">
            <x-slot:actions>
                <span class="badge bg-light text-dark border" style="font-size:0.85rem; padding:6px 10px;">
                    Invoice # <code class="record-code">{{ $sale->invoice_number }}</code>
                </span>
                <a href="{{ route('sales.index') }}" class="btn btn-outline btn-sm">&larr; Back to sales</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    @include('sales.partials._form')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/invoice-sheet.js') }}?v={{ filemtime(public_path('assets/js/invoice-sheet.js')) }}" defer></script>
    <script src="{{ asset('assets/js/sales.js') }}?v={{ filemtime(public_path('assets/js/sales.js')) }}" defer></script>
@endpush
