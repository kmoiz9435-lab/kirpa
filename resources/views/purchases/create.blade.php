@extends('layouts.admin')

@section('title', 'New Purchase — TradeAxis BMS')
@section('page_title', 'Purchases')
@section('page_subtitle', 'Create purchase invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Purchase" subtitle="Record a supplier invoice and receive stock.">
        <x-slot:actions>
            <a href="{{ route('purchases.index') }}" class="btn btn-outline">&larr; Back to purchases</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('purchases.partials._form')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/purchases.js') }}" defer></script>
@endpush
