@extends('layouts.admin')

@section('title', 'Add Category — ProWave Technologies')
@section('page_title', 'Categories')
@section('page_subtitle', 'Add a new category')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add Category" subtitle="Define a new product category.">
        <x-slot:actions>
            <a href="{{ route('categories.index') }}" class="btn btn-outline">&larr; Back to categories</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card taxonomy-form-card" aria-label="Add category form">
        <div class="card-body">
            @include('categories.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
