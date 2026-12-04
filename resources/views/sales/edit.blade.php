@extends('layouts.admin')

@section('title', 'Edit Sale — TradeAxis BMS')
@section('page_title', 'Sales')
@section('page_subtitle', 'Edit sale invoice')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Sale" subtitle="Saving reverses the old stock effect before applying the new one.">
        <x-slot:actions>
            <a href="{{ route('sales.show', $sale) }}" class="btn btn-outline">View invoice</a>
            <a href="{{ route('sales.index') }}" class="btn btn-outline">&larr; Back to sales</a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('sales.partials._form')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/sales.js') }}" defer></script>
@endpush
