@extends('layouts.admin')

@section('title', 'Add Party — ProWave Technologies')
@section('page_title', 'Parties')
@section('page_subtitle', 'Add a new party')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
@endpush

@section('content')
    <div class="party-compact-header">
        <x-admin.page-header title="Add New Party" subtitle="Register a customer, supplier or both.">
            <x-slot:actions>
                <a href="{{ route('parties.index') }}" class="btn btn-outline btn-sm">&larr; Back to parties</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    <section class="card party-form-card party-form-card--compact" aria-label="Add party form">
        <div class="card-body">
            @include('parties.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/parties.js') }}" defer></script>
@endpush
