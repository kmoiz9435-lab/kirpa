@php
    $isEdit = $category->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $category->{$field});
@endphp

<form method="POST" action="{{ $isEdit ? route('categories.update', $category) : route('categories.store') }}"
      class="taxonomy-form js-taxonomy-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('taxonomy.partials.flash')

    <div class="form-grid">
        <div class="form-field">
            <label for="category_name" class="form-label">Category name <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="category_name" name="category_name"
                   class="form-control @error('category_name') is-invalid @enderror"
                   value="{{ $value('category_name') }}" maxlength="100" required autofocus autocomplete="off">
            @error('category_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="category_code" class="form-label">Category code <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="category_code" name="category_code"
                   class="form-control @error('category_code') is-invalid @enderror"
                   value="{{ $value('category_code') }}" maxlength="50" required autocomplete="off"
                   placeholder="e.g. ELECTRONICS">
            @error('category_code') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Unique code, saved in uppercase.</p> @enderror
        </div>

        <div class="form-field form-field--wide">
            <label for="description" class="form-label">Description</label>
            <textarea id="description" name="description" rows="4" maxlength="255"
                      class="form-control @error('description') is-invalid @enderror"
                      placeholder="Optional notes about this category">{{ $value('description') }}</textarea>
            @error('description') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                <option value="active" @selected($value('status') === 'active')>Active</option>
                <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
            </select>
            @error('status') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Inactive categories cannot be selected for new products.</p> @enderror
        </div>
    </div>

    <div class="form-footer">
        <a href="{{ route('categories.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create category' }}</span>
        </button>
    </div>
</form>
