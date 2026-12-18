@extends('layouts.admin')

@section('title', 'Add Broker — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Register a new broker')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <div class="party-compact-header">
        <x-admin.page-header title="Add Broker" subtitle="Register a new commission agent.">
            <x-slot:actions>
                <a href="{{ route('brokers.index') }}" class="btn btn-outline btn-sm">&larr; Back to brokers</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    <section class="card party-form-card party-form-card--compact" aria-label="Create broker form">
        <div class="card-body">
            @include('brokers.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
