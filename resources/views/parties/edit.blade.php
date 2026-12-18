@extends('layouts.admin')

@section('title', 'Edit Party — ProWave Technologies')
@section('page_title', 'Parties')
@section('page_subtitle', 'Edit party details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
@endpush

@section('content')
    <div class="party-compact-header">
        <x-admin.page-header title="Edit Party" subtitle="Update contact details and opening balances.">
            <x-slot:actions>
                <a href="{{ route('parties.show', $party) }}" class="btn btn-outline btn-sm">View profile</a>
                <a href="{{ route('parties.index') }}" class="btn btn-outline btn-sm">&larr; Back to parties</a>
            </x-slot:actions>
        </x-admin.page-header>
    </div>

    <section class="card party-form-card party-form-card--compact" aria-label="Edit party form">
        <div class="card-body">
            @include('parties.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/parties.js') }}" defer></script>
@endpush
