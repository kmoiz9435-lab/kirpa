@extends('layouts.admin')

@section('title', 'Units — ProWave Technologies')
@section('page_title', 'Units')
@section('page_subtitle', 'Units of measurement')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Units"
        subtitle="Define the units of measurement used by your products."
    >
        <x-slot:actions>
            <a href="{{ route('units.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>Add Unit</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('taxonomy.partials.flash')

    <section class="card taxonomy-card" aria-label="Unit list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Units</h2>
                <p class="card-subtitle">{{ $units->total() }} unit{{ $units->total() === 1 ? '' : 's' }} defined</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Catalogue</span></div>
        </div>

        <form method="GET" action="{{ route('units.index') }}" class="taxonomy-filters" id="unitFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="unitSearch" class="sr-only">Search units</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="unitSearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search name or short name" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="unitStatus" class="sr-only">Filter by status</label>
                <select id="unitStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('units.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table taxonomy-table">
                <thead>
                    <tr>
                        <th scope="col">Unit Name</th>
                        <th scope="col">Short Name</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-right">Products</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($units as $unit)
                        <tr>
                            <td><span class="record-name">{{ $unit->unit_name }}</span></td>
                            <td><code class="record-code">{{ $unit->short_name }}</code></td>
                            <td class="record-description">{{ $unit->description ?: '—' }}</td>
                            <td class="text-right numeric">
                                <a href="{{ route('units.show', $unit) }}" class="count-pill" title="View products">{{ $unit->products_count }}</a>
                            </td>
                            <td>
                                <span class="status-badge status-badge--{{ $unit->status }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($unit->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('units.show', $unit) }}" class="btn btn-sm btn-outline" aria-label="View {{ $unit->unit_name }}">View</a>
                                    <a href="{{ route('units.edit', $unit) }}" class="btn btn-sm btn-outline" aria-label="Edit {{ $unit->unit_name }}">Edit</a>
                                    <form id="delete-unit-{{ $unit->id }}" method="POST" action="{{ route('units.destroy', $unit) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-danger js-delete-record"
                                                data-form="delete-unit-{{ $unit->id }}"
                                                data-name="{{ $unit->unit_name }}"
                                                aria-label="Delete {{ $unit->unit_name }}">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No units found"
                                    :description="$hasFilters ? 'Try a different search term or reset the filters.' : 'Add your first unit to define product measurements.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="taxonomy-table-footer">
            {{ $units->links('taxonomy.partials.pagination', ['label' => 'units']) }}
        </div>
    </section>

    @include('taxonomy.partials.delete-modal', ['label' => 'unit'])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
