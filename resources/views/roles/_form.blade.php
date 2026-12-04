@php $isEdit = $role->exists; @endphp

<div class="form-grid">
    <div class="field">
        <label class="field-label" for="name">Role Name <span class="req">*</span></label>
        <input type="text" id="name" name="name" class="field-input" value="{{ old('name', $role->name) }}" required maxlength="100">
        @error('name')<span class="field-error">{{ $message }}</span>@enderror
    </div>
    <div class="field">
        <label class="field-label" for="status">Status <span class="req">*</span></label>
        <select id="status" name="status" class="field-input" required>
            <option value="active" @selected(old('status', $role->status ?? 'active') === 'active')>Active</option>
            <option value="inactive" @selected(old('status', $role->status ?? 'active') === 'inactive')>Inactive</option>
        </select>
    </div>
    <div class="field field-full">
        <label class="field-label" for="description">Description</label>
        <textarea id="description" name="description" class="field-input" maxlength="1000">{{ old('description', $role->description) }}</textarea>
    </div>
</div>

<h3 class="card-title" style="margin:20px 0 10px;">Module-wise Permissions</h3>
<p class="field-hint" style="margin-bottom:12px;">Grant access to modules. Super Admin always has full access.</p>

<div class="perm-matrix">
    @foreach ($modules as $module => $perms)
        <div class="perm-group">
            <p class="perm-group-title">{{ \Illuminate\Support\Str::headline($module) }}</p>
            @foreach ($perms as $p)
                <label class="perm-item">
                    <input type="checkbox" name="permissions[]" value="{{ $p->id }}" @checked(in_array($p->id, old('permissions', $selected), true))>
                    <span>{{ $p->name }}</span>
                </label>
            @endforeach
        </div>
    @endforeach
</div>
