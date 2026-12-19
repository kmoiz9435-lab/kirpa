@extends('layouts.admin')

@section('title', 'Warehouses — ProWave Technologies')
@section('page_title', 'Warehouses')
@section('page_subtitle', 'Godowns, locations & warehouse-wise stock')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Warehouses" subtitle="Manage storage locations and inspect stock in each warehouse.">
        <x-slot:actions>
            <div class="quick-actions">
                <a href="{{ route('warehouses.create') }}" class="btn btn-primary">+ Add Warehouse</a>
                <a href="{{ route('stock.transfers.create') }}" class="btn btn-outline">Transfer Stock</a>
                <a href="{{ route('stock.opening.index') }}" class="btn btn-outline">Opening Stock</a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    @include('stock.partials.flash')

    <section class="card stock-card" aria-label="Warehouses list">
        <div class="table-responsive">
            <table class="data-table stock-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Warehouse Name</th>
                        <th scope="col">Location</th>
                        <th scope="col">Phone</th>
                        <th scope="col" class="text-right">Products</th>
                        <th scope="col" class="text-right">Total Qty</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($warehouses as $wh)
                        <tr>
                            <td><code class="record-code">{{ $wh->code }}</code></td>
                            <td>
                                <a href="{{ route('warehouses.show', $wh) }}" class="record-name">{{ $wh->name }}</a>
                                @if ($wh->is_default)
                                    <span class="badge badge-subtle">Default</span>
                                @endif
                            </td>
                            <td>{{ $wh->location ?? '—' }}</td>
                            <td>{{ $wh->phone ?? '—' }}</td>
                            <td class="text-right numeric">{{ (int) ($wh->products_count ?? 0) }}</td>
                            <td class="text-right numeric"><strong>{{ number_format((float) ($wh->total_quantity ?? 0), 3) }}</strong></td>
                            <td>
                                <span class="status-badge status-badge--{{ $wh->status }}">{{ ucfirst($wh->status) }}</span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="{{ route('warehouses.show', $wh) }}" class="btn btn-sm btn-outline">Stock</a>
                                    <a href="{{ route('warehouses.edit', $wh) }}" class="btn btn-sm btn-outline">Edit</a>
                                    @if (! $wh->is_default)
                                        <form method="POST" action="{{ route('warehouses.destroy', $wh) }}" onsubmit="return confirm('Delete this warehouse?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="table-empty-cell">No warehouses configured yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
