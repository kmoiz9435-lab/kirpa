@extends('layouts.admin')

@section('title', 'Add Expense — ProWave Technologies')
@section('page_title', 'Expenses')
@section('page_subtitle', 'Add Expense')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Add Expense" subtitle="Record an expense; posts to accounting &amp; reduces cash/bank.">
        <x-slot:actions><a href="{{ route('expenses.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    <section class="settings-section"><div class="card-body">
        <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data">
            @csrf
            @include('expenses._form', ['expense' => $expense, 'categories' => $categories, 'accounts' => $accounts, 'suggestedNumber' => $suggestedNumber])
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save Expense</button><a href="{{ route('expenses.index') }}" class="btn btn-outline">Cancel</a></div>
        </form>
    </div></section>
@endsection
