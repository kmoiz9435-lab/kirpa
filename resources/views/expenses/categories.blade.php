@extends('layouts.admin')

@section('title', 'Expense Categories — ProWave Technologies')
@section('page_title', 'Expenses')
@section('page_subtitle', 'Expense Categories')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Expense Categories" subtitle="Default + custom categories.">
        <x-slot:actions><a href="{{ route('expenses.index') }}" class="btn btn-outline">Back</a></x-slot:actions>
    </x-admin.page-header>

    @if (session('success'))<div class="report-flash report-flash-success">{{ session('success') }}</div>@endif

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
        <section class="settings-section"><div class="card-body">
            <h2 class="card-title" style="margin-bottom:12px;">Add custom category</h2>
            <form method="POST" action="{{ route('expenses.categories.store') }}">
                @csrf
                <div class="field"><label class="field-label" for="name">Name</label><input type="text" id="name" name="name" class="field-input" required maxlength="100">@error('name')<span class="field-error">{{ $message }}</span>@enderror</div>
                <div class="field" style="margin-top:10px;"><label class="field-label" for="description">Description</label><textarea id="description" name="description" class="field-input"></textarea></div>
                <div class="form-actions"><button type="submit" class="btn btn-primary">Add Category</button></div>
            </form>
        </div></section>

        <section class="settings-section"><div class="card-body">
            <h2 class="card-title" style="margin-bottom:12px;">Categories</h2>
            <div class="table-responsive"><table class="data-table">
                <thead><tr><th>Name</th><th>Status</th></tr></thead><tbody>
                    @foreach($categories as $c)<tr><td>{{ $c->name }}</td><td><span class="status-badge status-{{ $c->status }}">{{ ucfirst($c->status) }}</span></td></tr>@endforeach
                </tbody>
            </table></div>
        </div></section>
    </div>
@endsection
