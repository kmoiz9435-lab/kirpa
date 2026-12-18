@extends('layouts.admin')

@section('title', 'Edit Purchase — ProWave Technologies')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Edit purchase invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}?v={{ filemtime(public_path('assets/css/purchases.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/invoice-sheet.css') }}?v={{ filemtime(public_path('assets/css/invoice-sheet.css')) }}">
@endpush

@section('content')
    <div class="purchase-compact-header">
        <x-admin.page-header title="Edit Purchase">
            <x-slot:actions>
                <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-outline btn-sm">View invoice</a>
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
