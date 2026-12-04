<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Step 12 — User Management. Reuses existing `users` + Laravel auth; passwords never shown. */
class UserController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $search = trim((string) $request->input('search', ''));
        $roleId = $request->integer('role_id') ?: null;
        $status = in_array($request->input('status'), [User::STATUS_ACTIVE, User::STATUS_INACTIVE], true) ? $request->input('status') : null;

        $users = User::query()->with('role')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
            ->when($roleId, fn ($q) => $q->where('role_id', $roleId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate((int) config('settings.per_page', 15))
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => Role::query()->orderBy('name')->get(['id', 'name']),
            'search' => $search,
            'roleId' => $roleId,
            'status' => $status,
            'hasFilters' => $search !== '' || $roleId || $status,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('users.create', ['roles' => $this->roles(), 'user' => new User(['status' => User::STATUS_ACTIVE])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')],
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE])],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role_id' => $validated['role_id'] ?? null,
            'status' => $validated['status'],
        ]);

        return redirect()->route('users.index')->with('success', 'User "'.$user->name.'" created.');
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return view('users.edit', ['user' => $user, 'roles' => $this->roles()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')],
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_INACTIVE])],
            // password optional; never shown; blank = keep existing
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role_id' => $validated['role_id'] ?? null,
            'status' => $validated['status'],
        ];

        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    /** Toggle active/inactive. */
    public function toggleStatus(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->status = $user->isActive() ? User::STATUS_INACTIVE : User::STATUS_ACTIVE;
        $user->save();

        return back()->with('success', 'User "'.$user->name.'" is now '.$user->status.'.');
    }

    /** Reset password (generates a new secure password; never displays old). */
    public function resetPassword(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $new = Str::password(12);
        $user->forceFill(['password' => Hash::make($new)])->save();

        // Password is hashed; never shown. Communicate reset occurred.
        return back()->with('success', 'Password reset for "'.$user->name.'". The new password must be shared out-of-band; it is never displayed.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return redirect()->route('users.index')->with('success', 'User removed.');
    }

    /** User profile (own). */
    public function profile(Request $request): View
    {
        return view('users.profile', ['user' => $request->user(), 'roles' => $this->roles()]);
    }

    /** Update own profile (name/email/phone; password optional; role/status not self-editable). */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if(! $user, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $data = ['name' => $validated['name'], 'email' => $validated['email'], 'phone' => $validated['phone'] ?? null];
        if (! empty($validated['password'])) $data['password'] = Hash::make($validated['password']);

        $user->update($data);

        return back()->with('success', 'Profile updated.');
    }

    private function roles()
    {
        return Role::query()->where('status', Role::STATUS_ACTIVE)->orderBy('name')->get();
    }
}
