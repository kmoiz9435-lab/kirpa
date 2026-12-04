@php $isEdit = $user->exists; @endphp

<div class="form-grid">
    <div class="field">
        <label class="field-label" for="name">Full Name <span class="req">*</span></label>
        <input type="text" id="name" name="name" class="field-input" value="{{ old('name', $user->name) }}" required maxlength="150">
        @error('name')<span class="field-error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label class="field-label" for="email">Email <span class="req">*</span></label>
        <input type="email" id="email" name="email" class="field-input" value="{{ old('email', $user->email) }}" required maxlength="150">
        @error('email')<span class="field-error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label class="field-label" for="phone">Phone</label>
        <input type="text" id="phone" name="phone" class="field-input" value="{{ old('phone', $user->phone) }}" maxlength="20">
    </div>
    <div class="field">
        <label class="field-label" for="role_id">Role</label>
        <select id="role_id" name="role_id" class="field-input">
            <option value="">No role</option>
            @foreach ($roles as $role)
                <option value="{{ $role->id }}" @selected((string) old('role_id', $user->role_id) === (string) $role->id)>{{ $role->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label class="field-label" for="status">Status <span class="req">*</span></label>
        <select id="status" name="status" class="field-input" required>
            <option value="active" @selected(old('status', $user->status ?? 'active') === 'active')>Active</option>
            <option value="inactive" @selected(old('status', $user->status ?? 'active') === 'inactive')>Inactive</option>
        </select>
    </div>

    <div class="field field-full">
        <label class="field-label" for="password">Password @if (! $isEdit)<span class="req">*</span>@endif</label>
        <input type="password" id="password" name="password" class="field-input" autocomplete="new-password" @if (! $isEdit) required minlength="8" @endif>
        <span class="password-note">
            @if ($isEdit) Leave blank to keep current password. @else Minimum 8 characters. @endif
            Existing passwords are never displayed.
        </span>
        @error('password')<span class="field-error">{{ $message }}</span>@enderror
    </div>
    <div class="field field-full">
        <label class="field-label" for="password_confirmation">Confirm Password</label>
        <input type="password" id="password_confirmation" name="password_confirmation" class="field-input" autocomplete="new-password">
    </div>
</div>
