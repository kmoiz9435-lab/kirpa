@extends('layouts.admin')

@section('title', 'Edit Party — TradeAxis BMS')
@section('page_title', 'Parties')
@section('page_subtitle', 'Edit party details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Edit Party" subtitle="Update contact details and opening balances without creating duplicates.">
        <x-slot:actions>
            <a href="{{ route('parties.show', $party) }}" class="btn btn-outline">View profile</a>
            <a href="{{ route('parties.index') }}" class="btn btn-outline">&larr; Back to parties</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card party-form-card" aria-label="Edit party form">
        <div class="card-body">
            @include('parties.partials._form')
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/parties.js') }}" defer></script>
@endpush
