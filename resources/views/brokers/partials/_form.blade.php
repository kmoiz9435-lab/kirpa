@php
    $isEdit = $broker->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $broker->{$field});
@endphp

<form method="POST" action="{{ $isEdit ? route('brokers.update', $broker) : route('brokers.store') }}"
      class="party-form party-form--compact js-broker-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <input type="hidden" name="status" value="{{ $value('status', 'active') }}">
    <input type="hidden" name="applicable_on" value="{{ $value('applicable_on', 'both') }}">
    <input type="hidden" name="commission_type" value="{{ $value('commission_type', 'percent') }}">
    <input type="hidden" name="default_commission_rate" value="{{ $value('default_commission_rate', 0) }}">

    @include('brokers.partials.flash')

    <div class="form-grid form-grid--3">
        <div class="form-field">
            <label for="broker_name" class="form-label">Broker name <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="broker_name" name="broker_name"
                   class="form-control @error('broker_name') is-invalid @enderror"
                   value="{{ $value('broker_name') }}" maxlength="150" required autofocus autocomplete="off">
            @error('broker_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="mobile" class="form-label">Mobile <span class="required" aria-hidden="true">*</span></label>
            <input type="tel" id="mobile" name="mobile"
                   class="form-control @error('mobile') is-invalid @enderror"
                   value="{{ $value('mobile') }}" maxlength="20" required autocomplete="tel">
            @error('mobile') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="opening_payable" class="form-label">Opening payable</label>
            <input type="number" id="opening_payable" name="opening_payable"
                   class="form-control @error('opening_payable') is-invalid @enderror"
                   value="{{ $value('opening_payable', $isEdit ? $broker->opening_payable : 0) }}" step="0.01" min="0" inputmode="decimal">
            @error('opening_payable') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="form-grid" style="margin-top: 10px;">
        <div class="form-field">
            <label for="address" class="form-label">Address</label>
            <textarea id="address" name="address" rows="1" maxlength="500"
                      class="form-control form-control--textarea-compact @error('address') is-invalid @enderror"
                      placeholder="Street / market address">{{ $value('address') }}</textarea>
            @error('address') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="notes" class="form-label">Notes</label>
            <textarea id="notes" name="notes" rows="1" maxlength="2000"
                      class="form-control form-control--textarea-compact @error('notes') is-invalid @enderror"
                      placeholder="Optional internal notes">{{ $value('notes') }}</textarea>
            @error('notes') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="form-footer">
        <a href="{{ route('brokers.index') }}" class="btn btn-outline btn-sm">Cancel</a>
        <button type="submit" class="btn btn-primary btn-sm js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create broker' }}</span>
        </button>
    </div>
</form>
