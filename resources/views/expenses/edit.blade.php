@extends('layouts.admin')

@section('title', 'Edit Expense — ProWave Technologies')
@section('page_title', 'Expenses')
@section('page_subtitle', 'Edit Expense')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header :title="'Edit Expense: '.$expense->expense_number" subtitle="Editing reverses previous accounting &amp; re-posts.">
        <x-slot:actions><a href="{{ route('expenses.show', $expense) }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    <section class="settings-section"><div class="card-body">
        <form method="POST" action="{{ route('expenses.update', $expense) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            @include('expenses._form', ['expense' => $expense, 'categories' => $categories, 'accounts' => $accounts, 'suggestedNumber' => $expense->expense_number])
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save Changes</button><a href="{{ route('expenses.show', $expense) }}" class="btn btn-outline">Cancel</a></div>
        </form>
    </div></section>
@endsection
