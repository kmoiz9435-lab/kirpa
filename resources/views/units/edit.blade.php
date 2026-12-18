@extends('layouts.admin')

@section('title', 'Edit Unit — ProWave Technologies')
@section('page_title', 'Units')
@section('page_subtitle', 'Edit unit details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Unit" subtitle="Update this unit's information and status.">
        <x-slot:actions>
            <a href="{{ route('units.index') }}" class="btn btn-outline">&larr; Back to units</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card taxonomy-form-card" aria-label="Edit unit form">
        <div class="card-body">
            @include('units.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
