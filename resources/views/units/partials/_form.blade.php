@php
    $isEdit = $unit->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $unit->{$field});
@endphp

<form method="POST" action="{{ $isEdit ? route('units.update', $unit) : route('units.store') }}"
      class="taxonomy-form js-taxonomy-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('taxonomy.partials.flash')

    <div class="form-grid">
        <div class="form-field">
            <label for="unit_name" class="form-label">Unit name <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="unit_name" name="unit_name"
                   class="form-control @error('unit_name') is-invalid @enderror"
                   value="{{ $value('unit_name') }}" maxlength="100" required autofocus autocomplete="off"
                   placeholder="e.g. Kilogram">
            @error('unit_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="short_name" class="form-label">Short name <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="short_name" name="short_name"
                   class="form-control @error('short_name') is-invalid @enderror"
                   value="{{ $value('short_name') }}" maxlength="20" required autocomplete="off"
                   placeholder="e.g. KG">
            @error('short_name') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Unique abbreviation, saved in uppercase.</p> @enderror
        </div>

        <div class="form-field form-field--wide">
            <label for="description" class="form-label">Description</label>
            <textarea id="description" name="description" rows="4" maxlength="255"
                      class="form-control @error('description') is-invalid @enderror"
                      placeholder="Optional notes about this unit">{{ $value('description') }}</textarea>
            @error('description') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                <option value="active" @selected($value('status') === 'active')>Active</option>
                <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
            </select>
            @error('status') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Inactive units cannot be selected for new products.</p> @enderror
        </div>
    </div>

    <div class="form-footer">
        <a href="{{ route('units.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create unit' }}</span>
        </button>
    </div>
</form>
