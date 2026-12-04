@php
    $isEdit = $party->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $party->{$field});
@endphp

<form method="POST" action="{{ $isEdit ? route('parties.update', $party) : route('parties.store') }}"
      class="party-form js-party-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    @include('parties.partials.flash')

    <div class="party-code-banner">
        <span class="party-code-label">Party code</span>
        @if ($isEdit)
            <code class="record-code">{{ $party->party_code }}</code>
            <span class="party-code-hint">Generated automatically and locked.</span>
        @else
            <span class="party-code-hint">Generated automatically when the party is saved.</span>
        @endif
    </div>

    <section class="party-form-section">
        <div class="party-form-heading">
            <h2 class="party-form-title">Party information</h2>
            <p class="party-form-subtitle">Identity and classification of this party.</p>
        </div>
        <div class="form-grid">
            <div class="form-field">
                <label for="party_name" class="form-label">Party name <span class="required" aria-hidden="true">*</span></label>
                <input type="text" id="party_name" name="party_name"
                       class="form-control @error('party_name') is-invalid @enderror"
                       value="{{ $value('party_name') }}" maxlength="150" required autofocus autocomplete="off">
                @error('party_name') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="party_type" class="form-label">Party type <span class="required" aria-hidden="true">*</span></label>
                <select id="party_type" name="party_type" class="form-control @error('party_type') is-invalid @enderror" required>
                    <option value="customer" @selected($value('party_type') === 'customer')>Customer</option>
                    <option value="supplier" @selected($value('party_type') === 'supplier')>Supplier</option>
                    <option value="both" @selected($value('party_type') === 'both')>Both</option>
                </select>
                @error('party_type') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Choose "Both" for a party that buys and sells with you.</p> @enderror
            </div>
        </div>
    </section>

    <section class="party-form-section">
        <div class="party-form-heading">
            <h2 class="party-form-title">Contact details</h2>
            <p class="party-form-subtitle">How to reach this party.</p>
        </div>
        <div class="form-grid">
            <div class="form-field">
                <label for="mobile" class="form-label">Mobile <span class="required" aria-hidden="true">*</span></label>
                <input type="tel" id="mobile" name="mobile"
                       class="form-control @error('mobile') is-invalid @enderror"
                       value="{{ $value('mobile') }}" maxlength="20" required autocomplete="tel">
                @error('mobile') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="whatsapp" class="form-label">WhatsApp</label>
                <input type="tel" id="whatsapp" name="whatsapp"
                       class="form-control @error('whatsapp') is-invalid @enderror"
                       value="{{ $value('whatsapp') }}" maxlength="20" autocomplete="off">
                @error('whatsapp') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email"
                       class="form-control @error('email') is-invalid @enderror"
                       value="{{ $value('email') }}" maxlength="150" autocomplete="email">
                @error('email') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="city" class="form-label">City</label>
                <input type="text" id="city" name="city"
                       class="form-control @error('city') is-invalid @enderror"
                       value="{{ $value('city') }}" maxlength="100" autocomplete="address-level2">
                @error('city') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field form-field--wide">
                <label for="address" class="form-label">Address</label>
                <textarea id="address" name="address" rows="2" maxlength="500"
                          class="form-control @error('address') is-invalid @enderror"
                          placeholder="Optional street address">{{ $value('address') }}</textarea>
                @error('address') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>

    <section class="party-form-section">
        <div class="party-form-heading">
            <h2 class="party-form-title">Opening balances &amp; status</h2>
            <p class="party-form-subtitle">Receivable and payable are stored separately. Editing replaces these values; it never adds them twice.</p>
        </div>
        <div class="form-grid">
            <div class="form-field">
                <label for="opening_receivable" class="form-label">Opening receivable</label>
                <input type="number" id="opening_receivable" name="opening_receivable"
                       class="form-control @error('opening_receivable') is-invalid @enderror"
                       value="{{ $value('opening_receivable', $isEdit ? $party->opening_receivable : 0) }}" step="0.01" min="0" inputmode="decimal">
                @error('opening_receivable') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Amount this party owes you. Zero is allowed.</p> @enderror
            </div>

            <div class="form-field">
                <label for="opening_payable" class="form-label">Opening payable</label>
                <input type="number" id="opening_payable" name="opening_payable"
                       class="form-control @error('opening_payable') is-invalid @enderror"
                       value="{{ $value('opening_payable', $isEdit ? $party->opening_payable : 0) }}" step="0.01" min="0" inputmode="decimal">
                @error('opening_payable') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Amount you owe this party. Used with "Both" type.</p> @enderror
            </div>

            <div class="form-field form-field--wide">
                <label for="notes" class="form-label">Notes</label>
                <textarea id="notes" name="notes" rows="3" maxlength="2000"
                          class="form-control @error('notes') is-invalid @enderror"
                          placeholder="Optional internal notes">{{ $value('notes') }}</textarea>
                @error('notes') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-control @error('status') is-invalid @enderror">
                    <option value="active" @selected($value('status') === 'active')>Active</option>
                    <option value="inactive" @selected($value('status') === 'inactive')>Inactive</option>
                </select>
                @error('status') <p class="form-error">{{ $message }}</p> @else <p class="form-help">Inactive is a safe alternative to deleting a party.</p> @enderror
            </div>
        </div>
    </section>

    <div class="form-footer">
        <a href="{{ route('parties.index') }}" class="btn btn-outline">Cancel</a>
        <button type="submit" class="btn btn-primary js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create party' }}</span>
        </button>
    </div>
</form>
