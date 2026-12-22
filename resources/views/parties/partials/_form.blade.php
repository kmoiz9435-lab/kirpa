@php
    $isEdit = $party->exists;
    $value = fn (string $field, mixed $default = null) => old($field, $default ?? $party->{$field});
    $selectedType = (string) $value('party_type', 'both');
@endphp

<form method="POST" action="{{ $isEdit ? route('parties.update', $party) : route('parties.store') }}"
      class="party-form party-form--compact js-party-form">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <input type="hidden" name="status" value="{{ $value('status', 'active') }}">

    @include('parties.partials.flash')

    <div class="party-code-banner party-code-banner--compact">
        <span class="party-code-label">Party code</span>
        @if ($isEdit)
            <code class="record-code">{{ $party->party_code }}</code>
            <span class="party-code-hint">Auto-generated &amp; locked</span>
        @else
            <span class="party-code-hint">Auto-generated on save (<code class="record-code">PTY-00001</code>)</span>
        @endif
    </div>

    <section class="party-form-section">
        <div class="form-grid form-grid--3">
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
                    <option value="both" @selected($selectedType === 'both')>Both</option>
                    <option value="customer" @selected($selectedType === 'customer')>Customer</option>
                    <option value="supplier" @selected($selectedType === 'supplier')>Supplier</option>
                </select>
                @error('party_type') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="mobile" class="form-label">Mobile <span class="required" aria-hidden="true">*</span></label>
                <input type="tel" id="mobile" name="mobile"
                       class="form-control @error('mobile') is-invalid @enderror"
                       value="{{ $value('mobile') }}" maxlength="20" required autocomplete="tel">
                @error('mobile') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>

    <section class="party-form-section">
        <div class="party-form-heading party-form-heading--inline">
            <h2 class="party-form-title">Balances, Address &amp; Notes</h2>
            <p class="party-form-subtitle">Opening Debit (Dr) / Credit (Cr) stored separately (editing replaces values).</p>
        </div>

        <div class="form-grid form-grid--4">
            <div class="form-field">
                <label for="opening_receivable" class="form-label">Opening Debit (Dr)</label>
                <input type="number" id="opening_receivable" name="opening_receivable"
                       class="form-control @error('opening_receivable') is-invalid @enderror"
                       value="{{ $value('opening_receivable', $isEdit ? $party->opening_receivable : 0) }}" step="0.01" min="0" inputmode="decimal">
                @error('opening_receivable') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="form-field">
                <label for="opening_payable" class="form-label">Opening Credit (Cr)</label>
                <input type="number" id="opening_payable" name="opening_payable"
                       class="form-control @error('opening_payable') is-invalid @enderror"
                       value="{{ $value('opening_payable', $isEdit ? $party->opening_payable : 0) }}" step="0.01" min="0" inputmode="decimal">
                @error('opening_payable') <p class="form-error">{{ $message }}</p> @enderror
            </div>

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
    </section>

    <div class="form-footer">
        <a href="{{ route('parties.index') }}" class="btn btn-outline btn-sm">Cancel</a>
        <button type="submit" class="btn btn-primary btn-sm js-submit-btn">
            <span class="submit-label">{{ $isEdit ? 'Save changes' : 'Create party' }}</span>
        </button>
    </div>
</form>
