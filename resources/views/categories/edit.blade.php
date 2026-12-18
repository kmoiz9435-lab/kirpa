@extends('layouts.admin')

@section('title', 'Edit Category — ProWave Technologies')
@section('page_title', 'Categories')
@section('page_subtitle', 'Edit category details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Category" subtitle="Update this category's information and status.">
        <x-slot:actions>
            <a href="{{ route('categories.index') }}" class="btn btn-outline">&larr; Back to categories</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card taxonomy-form-card" aria-label="Edit category form">
        <div class="card-body">
            @include('categories.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
