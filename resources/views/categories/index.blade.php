@extends('layouts.admin')

@section('title', 'Categories — ProWave Technologies')
@section('page_title', 'Categories')
@section('page_subtitle', 'Product categories')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/taxonomy.css') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Categories"
        subtitle="Organise products into categories and control their availability."
    >
        <x-slot:actions>
            <a href="{{ route('categories.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>Add Category</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('taxonomy.partials.flash')

    <section class="card taxonomy-card" aria-label="Category list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Categories</h2>
                <p class="card-subtitle">{{ $categories->total() }} categor{{ $categories->total() === 1 ? 'y' : 'ies' }} in the catalogue</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Catalogue</span></div>
        </div>

        <form method="GET" action="{{ route('categories.index') }}" class="taxonomy-filters" id="categoryFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="categorySearch" class="sr-only">Search categories</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="categorySearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search name or code" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="categoryStatus" class="sr-only">Filter by status</label>
                <select id="categoryStatus" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('categories.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table taxonomy-table">
                <thead>
                    <tr>
                        <th scope="col">Category Name</th>
                        <th scope="col">Code</th>
                        <th scope="col">Description</th>
                        <th scope="col" class="text-right">Products</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr>
                            <td><span class="record-name">{{ $category->category_name }}</span></td>
                            <td><code class="record-code">{{ $category->category_code }}</code></td>
                            <td class="record-description">{{ $category->description ?: '—' }}</td>
                            <td class="text-right numeric">
                                <a href="{{ route('categories.show', $category) }}" class="count-pill" title="View products">{{ $category->products_count }}</a>
                            </td>
                            <td>
                                <span class="status-badge status-badge--{{ $category->status }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($category->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a href="{{ route('categories.show', $category) }}" class="btn btn-sm btn-outline" aria-label="View {{ $category->category_name }}">View</a>
                                    <a href="{{ route('categories.edit', $category) }}" class="btn btn-sm btn-outline" aria-label="Edit {{ $category->category_name }}">Edit</a>
                                    <form id="delete-category-{{ $category->id }}" method="POST" action="{{ route('categories.destroy', $category) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="btn btn-sm btn-danger js-delete-record"
                                                data-form="delete-category-{{ $category->id }}"
                                                data-name="{{ $category->category_name }}"
                                                aria-label="Delete {{ $category->category_name }}">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No categories found"
                                    :description="$hasFilters ? 'Try a different search term or reset the filters.' : 'Add your first category to organise the product catalogue.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="taxonomy-table-footer">
            {{ $categories->links('taxonomy.partials.pagination', ['label' => 'categories']) }}
        </div>
    </section>

    @include('taxonomy.partials.delete-modal', ['label' => 'category'])
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/taxonomy.js') }}" defer></script>
@endpush
