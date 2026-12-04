@extends('layouts.admin')

@section('title', 'New Sale — TradeAxis BMS')
@section('page_title', 'Sales')
@section('page_subtitle', 'Create sale invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="New Sale" subtitle="Record a customer invoice and dispatch stock.">
        <x-slot:actions>
            <a href="{{ route('sales.index') }}" class="btn btn-outline">&larr; Back to sales</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials._form')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/sales.js') }}" defer></script>
@endpush
