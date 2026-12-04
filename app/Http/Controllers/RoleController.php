<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Step 12 — Role Management + module-wise Permission Management. */
class RoleController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly PermissionService $permissions)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Role::class);

        $search = trim((string) $request->input('search', ''));

        $roles = Role::query()->withCount('users')->with('permissions')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate((int) config('settings.per_page', 15))
            ->withQueryString();

        return view('roles.index', ['roles' => $roles, 'search' => $search]);
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);

        return view('roles.create', [
            'role' => new Role(['is_custom' => true, 'status' => Role::STATUS_ACTIVE]),
            'modules' => $this->permissions->modules(),
            'selected' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Role::class);

        $validated = $this->validated($request);

        $role = Role::create([
            'name' => $validated['name'],
            'slug' => $this->uniqueSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_custom' => true,
            'status' => $validated['status'],
        ]);

        $role->permissions()->sync($request->input('permissions', []));

        return redirect()->route('roles.index')->with('success', 'Role "'.$role->name.'" created.');
    }

    public function edit(Role $role): View
    {
        $this->authorize('update', $role);

        return view('roles.edit', [
            'role' => $role->load('permissions'),
            'modules' => $this->permissions->modules(),
            'selected' => $role->permissions->pluck('id')->all(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('update', $role);

        $validated = $this->validated($request, $role);

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            // slug kept stable for built-in roles
        ]);

        $role->permissions()->sync($request->input('permissions', []));

        return redirect()->route('roles.index')->with('success', 'Role updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', Role::class);

        // protect system roles
        if (! $role->is_custom) {
            return back()->with('error', 'Built-in roles cannot be deleted.');
        }

        $role->users()->update(['role_id' => null]);
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role removed.');
    }

    /** @return array{name:string,description:?string,status:string} */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in([Role::STATUS_ACTIVE, Role::STATUS_INACTIVE])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', Rule::exists('permissions', 'id')],
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (Role::where('slug', $slug)->exists()) $slug = $base.'-'.$i++;
        return $slug;
    }
}
