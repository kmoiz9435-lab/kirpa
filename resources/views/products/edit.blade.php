@extends('layouts.admin')

@section('title', 'Edit Product — TradeAxis BMS')
@section('page_title', 'Products')
@section('page_subtitle', 'Edit product details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/products.css') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Edit Product"
        subtitle="Update catalogue information without changing stock history."
    >
        <x-slot:actions>
            <a href="{{ route('products.index') }}" class="btn btn-outline">&larr; Back to products</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card product-form-card" aria-label="Edit product form">
        <div class="card-body">
            @include('products.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/products.js') }}" defer></script>
@endpush
