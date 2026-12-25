@extends('layouts.admin')

@section('title', 'Parties — ProWave Technologies')
@section('page_title', 'Parties')
@section('page_subtitle', 'Customers, suppliers and both')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/parties.css') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Parties"
        subtitle="Manage customers, suppliers and business contacts."
    >
        <x-slot:actions>
            <a href="{{ route('parties.create') }}" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                <span>Add New Party</span>
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @include('parties.partials.flash')

    <section class="card party-card" aria-label="Party list">
        <div class="card-header">
            <div class="card-header-text">
                <h2 class="card-title">All Parties</h2>
                <p class="card-subtitle">{{ $parties->total() }} {{ $parties->total() === 1 ? 'party' : 'parties' }} registered</p>
            </div>
            <div class="card-actions"><span class="badge badge-subtle">Contacts</span></div>
        </div>

        <form method="GET" action="{{ route('parties.index') }}" class="party-filters" id="partyFilters" role="search">
            <div class="filter-field filter-field--search">
                <label for="partySearch" class="sr-only">Search parties</label>
                <svg class="filter-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="search" id="partySearch" name="search" class="filter-input filter-input--search"
                       value="{{ $search }}" placeholder="Search name, code or mobile" autocomplete="off">
            </div>
            <div class="filter-field">
                <label for="partyTypeFilter" class="sr-only">Filter by party type</label>
                <select id="partyTypeFilter" name="party_type" class="filter-input js-auto-submit">
                    <option value="">All types</option>
                    <option value="customer" @selected($partyType === 'customer')>Customer</option>
                    <option value="supplier" @selected($partyType === 'supplier')>Supplier</option>
                    <option value="both" @selected($partyType === 'both')>Both</option>
                </select>
            </div>
            <div class="filter-field">
                <label for="partyStatusFilter" class="sr-only">Filter by status</label>
                <select id="partyStatusFilter" name="status" class="filter-input js-auto-submit">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                @if ($hasFilters)
                    <a href="{{ route('parties.index') }}" class="btn btn-outline btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="table-responsive">
            <table class="data-table party-table">
                <thead>
                    <tr>
                        <th scope="col">Party Code</th>
                        <th scope="col">Party Name</th>
                        <th scope="col">Party Type</th>
                        <th scope="col">Mobile</th>
                        <th scope="col" class="text-right">Opening Debit (Dr)</th>
                        <th scope="col" class="text-right">Opening Credit (Cr)</th>
                        <th scope="col" class="text-right">Current Balance</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="col-actions text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($parties as $party)
                        @php $currentBalance = (float) ($balances[$party->id] ?? 0); @endphp
                        <tr>
                            <td><a href="{{ route('parties.show', $party) }}" class="record-code">{{ $party->party_code }}</a></td>
                            <td>
                                <span class="record-name">{{ $party->party_name }}</span>
                                @if ($party->city)
                                    <span class="record-subtitle">{{ $party->city }}</span>
                                @endif
                            </td>
                            <td><span class="type-badge type-badge--{{ $party->party_type }}">{{ ucfirst($party->party_type) }}</span></td>
                            <td class="numeric">{{ $party->mobile }}</td>
                            <td class="text-right numeric">{{ number_format((float) $party->opening_receivable, 2) }}</td>
                            <td class="text-right numeric">{{ number_format((float) $party->opening_payable, 2) }}</td>
                            <td class="text-right numeric" style="white-space: nowrap;">
                                <strong style="color: {{ $currentBalance > 0.004 ? '#1d4ed8' : ($currentBalance < -0.004 ? '#b91c1c' : '#334155') }};">
                                    {{ \App\Services\LedgerService::formatDrCr($currentBalance) }}
                                </strong>
                            </td>
                            <td>
                                <span class="status-badge status-badge--{{ $party->status }}">
                                    <span class="status-badge-dot" aria-hidden="true"></span>
                                    {{ ucfirst($party->status) }}
                                </span>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <details class="party-action-menu" style="position: relative; display: inline-block; text-align: left;">
                                    <summary class="btn btn-sm btn-outline" style="list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                        Actions <span aria-hidden="true" style="font-size: 10px;">&#9662;</span>
                                    </summary>
                                    <div style="position: absolute; right: 0; top: calc(100% + 4px); z-index: 30; min-width: 120px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 8px 20px rgba(15,23,42,0.12); padding: 4px; display: flex; flex-direction: column; gap: 2px;">
                                        <a href="{{ route('parties.show', $party) }}" class="btn btn-sm btn-outline" style="border: 0; justify-content: flex-start; width: 100%;" aria-label="View {{ $party->party_name }}">View</a>
                                        <a href="{{ route('parties.edit', $party) }}" class="btn btn-sm btn-outline" style="border: 0; justify-content: flex-start; width: 100%;" aria-label="Edit {{ $party->party_name }}">Edit</a>
                                        <form id="delete-party-{{ $party->id }}" method="POST" action="{{ route('parties.destroy', $party) }}" style="margin: 0;">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="btn btn-sm btn-danger js-delete-record"
                                                    style="border: 0; background: transparent; color: #b91c1c; justify-content: flex-start; width: 100%;"
                                                    data-form="delete-party-{{ $party->id }}"
                                                    data-name="{{ $party->party_name }}"
                                                    aria-label="Delete {{ $party->party_name }}">Delete</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="table-empty-cell">
                                <x-admin.empty-state
                                    title="No parties found"
                                    :description="$hasFilters ? 'Try a different search term or reset the filters.' : 'Add your first customer or supplier to start managing contacts.'"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="party-table-footer">
            {{ $parties->links('parties.partials.pagination') }}
        </div>
    </section>

    @include('parties.partials.delete-modal')
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/parties.js') }}" defer></script>
@endpush
