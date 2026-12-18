@extends('layouts.admin')

@section('title', 'Add Product — ProWave Technologies')
@section('page_title', 'Products')
@section('page_subtitle', 'Add a new product')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/products.css') }}?v={{ filemtime(public_path('assets/css/products.css')) }}">
@endpush

@section('content')
    <div class="product-compact-header">
        <x-admin.page-header title="Add Product">
            <x-slot:actions>
                <a href="{{ route('products.index') }}" class="btn btn-outline btn-sm">&larr; Back to products</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    <section class="card product-form-card product-form-card--compact" aria-label="Add product form">
        <div class="card-body">
            @include('products.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/products.js') }}?v={{ filemtime(public_path('assets/js/products.js')) }}" defer></script>
@endpush
