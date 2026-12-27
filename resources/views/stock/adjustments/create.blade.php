@extends('layouts.admin')

@section('title', 'Adjust Stock — ProWave Technologies')
@section('page_title', 'Stock')
@section('page_subtitle', 'New stock adjustment')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@section('content')
    <x-admin.page-header title="Adjust Stock" subtitle="Every adjustment is recorded with a reason and a movement.">
        <x-slot:actions>
            <a href="{{ route('stock.adjustments.index') }}" class="btn btn-outline">&larr; Adjustment history</a>
        </x-slot:actions>
    </x-admin.page-header>

    <section class="card stock-form-card" aria-label="Stock adjustment form">
        <div class="card-body">
            @include('stock.partials.flash')

            <form method="POST" action="{{ route('stock.adjustments.store') }}" class="stock-form js-adjustment-form">
                @csrf

                <div class="form-grid">
                    <div class="form-field">
                        <label for="product_id" class="form-label">Product <span class="required" aria-hidden="true">*</span></label>
                        <select id="product_id" name="product_id" class="form-control js-adjust-product @error('product_id') is-invalid @enderror" required>
                            <option value="" disabled>Select product</option>
                            @foreach ($products as $option)
                                <option value="{{ $option->id }}"
                                        data-quantity="{{ number_format((float) ($option->stock?->quantity ?? 0), 3, '.', '') }}"
                                    data-warehouses='@json($option->warehouseStocks->pluck("quantity", "warehouse_id"))'
                                        @selected($product && $product->id === $option->id)>{{ $option->product_name }} ({{ $option->sku }})</option>
                            @endforeach
                        </select>
                        @error('product_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-field">
                        <label for="warehouse_id" class="form-label">Warehouse</label>
                        <select id="warehouse_id" name="warehouse_id" class="form-control js-adjust-warehouse @error('warehouse_id') is-invalid @enderror">
                            <option value="">All / General Stock</option>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected((int) old('warehouse_id') === $wh->id)>{{ $wh->name }} ({{ $wh->code }})</option>
                            @endforeach
                        </select>
                        @error('warehouse_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <span class="form-label">Current quantity</span>
                        <div class="form-control form-control-static js-current-quantity">{{ $currentQuantity !== null ? number_format($currentQuantity, 3) : '—' }}</div>
                    </div>

                    <div class="form-field">
                        <label for="adjustment_type" class="form-label">Adjustment type <span class="required" aria-hidden="true">*</span></label>
                        <select id="adjustment_type" name="adjustment_type" class="form-control js-adjust-type @error('adjustment_type') is-invalid @enderror" required>
                            <option value="increase" @selected(old('adjustment_type') === 'increase')>Increase</option>
                            <option value="decrease" @selected(old('adjustment_type') === 'decrease')>Decrease</option>
                        </select>
                        @error('adjustment_type') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="quantity" class="form-label">Adjustment quantity <span class="required" aria-hidden="true">*</span></label>
                        <input type="number" id="quantity" name="quantity"
                               class="form-control js-adjust-quantity @error('quantity') is-invalid @enderror"
                               value="{{ old('quantity') }}" step="0.001" min="0.001" required inputmode="decimal">
                        @error('quantity') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <span class="form-label">New quantity (calculated)</span>
                        <div class="form-control form-control-static js-new-quantity">{{ $currentQuantity !== null ? number_format($currentQuantity, 3) : '—' }}</div>
                        <p class="form-help js-adjust-warning" hidden>Adjustment cannot make stock negative.</p>
                    </div>

                    <div class="form-field">
                        <label for="reason" class="form-label">Reason <span class="required" aria-hidden="true">*</span></label>
                        <input type="text" id="reason" name="reason" list="reasonSuggestions"
                               class="form-control @error('reason') is-invalid @enderror"
                               value="{{ old('reason') }}" maxlength="100" required
                               placeholder="e.g. Physical count correction">
                        <datalist id="reasonSuggestions">
                            <option value="Physical count correction">
                            <option value="Damaged goods">
                            <option value="Found stock">
                            <option value="Opening balance correction">
                        </datalist>
                        @error('reason') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field">
                        <label for="adjustment_date" class="form-label">Date <span class="required" aria-hidden="true">*</span></label>
                        <input type="date" id="adjustment_date" name="adjustment_date"
                               class="form-control @error('adjustment_date') is-invalid @enderror"
                               value="{{ old('adjustment_date', now()->toDateString()) }}" required>
                        @error('adjustment_date') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="form-field form-field--wide">
                        <label for="remarks" class="form-label">Remarks</label>
                        <textarea id="remarks" name="remarks" rows="3" maxlength="1000"
                                  class="form-control @error('remarks') is-invalid @enderror"
                                  placeholder="Optional additional notes">{{ old('remarks') }}</textarea>
                        @error('remarks') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="form-footer">
                    <a href="{{ route('stock.adjustments.index') }}" class="btn btn-outline">Cancel</a>
                    <button type="submit" class="btn btn-primary js-submit-btn">Record adjustment</button>
                </div>
            </form>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/stock.js') }}" defer></script>
@endpush
