@php
    $isEdit = $account->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $account->{$field});
@endphp

<form method="POST" action="{{ $isEdit ? route('payments.accounts.update', $account) : route('payments.accounts.store') }}" class="payment-form js-account-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('payments.partials.flash')

    <div class="form-grid">
        <div class="form-field">
            <label for="account_name" class="form-label">Account name <span class="required" aria-hidden="true">*</span></label>
            <input type="text" id="account_name" name="account_name" class="form-control @error('account_name') is-invalid @enderror"
                   value="{{ $value('account_name') }}" maxlength="100" required autofocus>
            @error('account_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="account_type" class="form-label">Account type <span class="required" aria-hidden="true">*</span></label>
            <select id="account_type" name="account_type" class="form-control @error('account_type') is-invalid @enderror" required>
                <option value="cash" @selected($value('account_type') === 'cash')>Cash</option>
                <option value="bank" @selected($value('account_type') === 'bank')>Bank</option>
            </select>
            @error('account_type') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="opening_balance" class="form-label">Opening balance</label>
            <input type="number" id="opening_balance" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror"
                   value="{{ $value('opening_balance', 0) }}" step="0.01" min="0" inputmode="decimal">
            @error('opening_balance') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="account_number" class="form-label">Account number</label>
            <input type="text" id="account_number" name="account_number" class="form-control @error('account_number') is-invalid @enderror"
                   value="{{ $value('account_number') }}" maxlength="50" autocomplete="off">
            @error('account_number') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="bank_name" class="form-label">Bank name</label>
            <input type="text" id="bank_name" name="bank_name" class="form-control @error('bank_name') is-invalid @enderror"
                   value="{{ $value('bank_name') }}" maxlength="100" autocomplete="off">
            @error('bank_name') <p class="form-error">{{ $message }}</p> @enderror
        </div>

        <div class="form-field">
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                <option value="active" @selected($value('status') === 'active')>Active</option>
                <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
            </select>
            @error('status') <p class="form-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="form-footer">
        <a href="{{ route('payments.accounts.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">{{ $isEdit ? 'Save changes' : 'Create account' }}</button>
    </div>
</form>
