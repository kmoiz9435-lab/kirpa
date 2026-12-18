@extends('layouts.admin')

@section('title', 'Edit Broker — ProWave Technologies')
@section('page_title', 'Brokers')
@section('page_subtitle', 'Update broker details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/brokers.css') }}">
@endpush

@section('content')
    <div class="party-compact-header">
        <x-admin.page-header title="Edit {{ $broker->broker_name }}" subtitle="Code: {{ $broker->broker_code }}">
            <x-slot:actions>
                <a href="{{ route('brokers.show', $broker) }}" class="btn btn-outline btn-sm">View profile</a>
                <a href="{{ route('brokers.index') }}" class="btn btn-outline btn-sm">&larr; Back to brokers</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    <section class="card party-form-card party-form-card--compact" aria-label="Edit broker form">
        <div class="card-body">
            @include('brokers.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/brokers.js') }}" defer></script>
@endpush
