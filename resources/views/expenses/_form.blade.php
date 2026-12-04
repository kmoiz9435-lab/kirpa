@php $isEdit = $expense->exists; @endphp

<div class="form-grid">
    <div class="field"><label class="field-label" for="expense_number">Expense Number</label>
        <input type="text" class="field-input" value="{{ $suggestedNumber ?? $expense->expense_number ?? 'Auto' }}" disabled readonly>
        <span class="field-hint">Auto-generated</span></div>

    <div class="field"><label class="field-label" for="expense_date">Expense Date <span class="req">*</span></label>
        <input type="date" id="expense_date" name="expense_date" class="field-input" value="{{ old('expense_date', $expense->expense_date?->format('Y-m-d') ?? now()->toDateString()) }}" required>@error('expense_date')<span class="field-error">{{ $message }}</span>@enderror</div>

    <div class="field"><label class="field-label" for="expense_category_id">Expense Category <span class="req">*</span></label>
        <select id="expense_category_id" name="expense_category_id" class="field-input" required>
            <option value="">Select category</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" @selected((string)old('expense_category_id',$expense->expense_category_id)===(string)$c->id)>{{ $c->name }}</option>@endforeach
        </select>@error('expense_category_id')<span class="field-error">{{ $message }}</span>@enderror</div>

    <div class="field"><label class="field-label" for="title">Expense Title <span class="req">*</span></label>
        <input type="text" id="title" name="title" class="field-input" value="{{ old('title', $expense->title) }}" required maxlength="200">@error('title')<span class="field-error">{{ $message }}</span>@enderror</div>

    <div class="field"><label class="field-label" for="amount">Amount <span class="req">*</span></label>
        <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="field-input" value="{{ old('amount', $expense->amount) }}" required>@error('amount')<span class="field-error">{{ $message }}</span>@enderror</div>

    <div class="field"><label class="field-label" for="payment_method">Payment Method <span class="req">*</span></label>
        <select id="payment_method" name="payment_method" class="field-input" required>
            <option value="cash" @selected(old('payment_method',$expense->payment_method ?? 'cash')==='cash')>Cash</option>
            <option value="bank" @selected(old('payment_method',$expense->payment_method ?? 'cash')==='bank')>Bank</option>
        </select></div>

    <div class="field"><label class="field-label" for="account_id">Cash/Bank Account <span class="req">*</span></label>
        <select id="account_id" name="account_id" class="field-input" required>
            <option value="">Select account</option>
            @foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string)old('account_id',$expense->account_id)===(string)$a->id)>{{ $a->account_name }} ({{ ucfirst($a->account_type) }})</option>@endforeach
        </select>@error('account_id')<span class="field-error">{{ $message }}</span>@enderror</div>

    <div class="field"><label class="field-label" for="reference_number">Reference Number</label><input type="text" id="reference_number" name="reference_number" class="field-input" value="{{ old('reference_number', $expense->reference_number) }}" maxlength="100"></div>

    <div class="field field-full"><label class="field-label" for="description">Description</label><textarea id="description" name="description" class="field-input" maxlength="2000">{{ old('description', $expense->description) }}</textarea></div>

    <div class="field field-full"><label class="field-label" for="attachment">Attachment / Receipt (optional)</label><input type="file" id="attachment" name="attachment" class="field-input" accept="image/*,application/pdf" style="height:auto;padding:8px;"><span class="field-hint">JPG/PNG/WebP/PDF, max 4 MB.</span>@error('attachment')<span class="field-error">{{ $message }}</span>@enderror</div>
</div>
