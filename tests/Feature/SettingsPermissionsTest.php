<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new \Database\Seeders\RolesAndPermissionsSeeder)->run();
        $admin = User::factory()->create();
        $superAdmin = Role::where('slug', 'super-admin')->first();
        if ($superAdmin) {
            $admin->forceFill(['role_id' => $superAdmin->id])->save();
        }
        $this->actingAs($admin->fresh());
    }

    /* ---- Company Settings ---- */

    public function test_settings_page_renders(): void
    {
        $this->get(route('settings.index'))->assertStatus(200);
    }

    public function test_company_settings_can_be_saved_and_defaults(): void
    {
        $this->put(route('settings.update'), [
            'company_name' => 'TradeAxis Trading Co',
            'company_address' => '123 Market St',
            'company_phone' => '12345',
            'company_email' => 'info@tradeaxis.test',
            'company_website' => 'https://tradeaxis.test',
            'tax_registration_number' => 'NTN-123',
            'currency' => 'PKR',
            'date_format' => 'Y-m-d',
            'timezone' => 'Asia/Karachi',
        ])->assertRedirect(route('settings.index'));

        $s = Setting::current();
        $this->assertSame('TradeAxis Trading Co', $s->company_name);
        $this->assertSame('PKR', $s->currency);
        $this->assertSame('Asia/Karachi', $s->timezone);
        $this->assertSame('NTN-123', $s->tax_registration_number);

        $company = app(CompanyService::class);
        $this->assertSame('TradeAxis Trading Co', $company->name());
    }

    public function test_currency_defaults_to_pkr_and_timezone_karachi(): void
    {
        $s = Setting::current();
        $this->assertSame('PKR', $s->currency);
        $this->assertSame('Asia/Karachi', $s->timezone);
    }

    public function test_invalid_company_email_rejected(): void
    {
        $this->put(route('settings.update'), ['company_email' => 'not-an-email', 'currency' => 'PKR', 'date_format' => 'd M Y', 'timezone' => 'Asia/Karachi'])
            ->assertSessionHasErrors('company_email');
    }

    /* ---- Roles & Permissions ---- */

    public function test_default_roles_seeded(): void
    {
        foreach (['Super Admin','Admin','Manager','Accountant','Sales Staff','Purchase Staff','Inventory Staff'] as $name) {
            $this->assertDatabaseHas('roles', ['name' => $name]);
        }
        $this->assertDatabaseHas('permissions', ['slug' => 'module.dashboard']);
        $this->assertDatabaseHas('permissions', ['slug' => 'module.user-management']);
        $this->assertDatabaseHas('permissions', ['slug' => 'module.settings']);
        $this->assertDatabaseHas('permissions', ['slug' => 'module.brokers']);
        // 15 module permissions
        $this->assertSame(15, Permission::count());
    }

    public function test_super_admin_has_all_permissions(): void
    {
        $user = $this->userWithRole('super-admin');
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->hasPermission('module.settings'));
        $this->assertTrue($user->hasPermission('module.anything-at-all'));
    }

    public function test_role_permission_check(): void
    {
        $user = $this->userWithRole('sales-staff');
        $this->assertTrue($user->hasPermission('module.sales'));
        $this->assertFalse($user->hasPermission('module.settings'));
    }

    public function test_roles_pages_render(): void
    {
        $this->get(route('roles.index'))->assertStatus(200);
        $this->get(route('roles.create'))->assertStatus(200);
    }

    public function test_custom_role_can_be_created_with_permissions(): void
    {
        $permIds = Permission::whereIn('slug', ['module.sales', 'module.reports'])->pluck('id')->all();

        $this->post(route('roles.store'), [
            'name' => 'Sales Manager',
            'description' => 'Custom',
            'status' => 'active',
            'permissions' => $permIds,
        ])->assertRedirect(route('roles.index'));

        $role = Role::where('name', 'Sales Manager')->first();
        $this->assertNotNull($role);
        $this->assertTrue($role->is_custom);
        $this->assertEqualsCanonicalizing($permIds, $role->permissions->pluck('id')->all());
    }

    public function test_builtin_role_cannot_be_deleted(): void
    {
        $role = Role::where('slug', 'super-admin')->first();
        $this->delete(route('roles.destroy', $role))->assertSessionHas('error');
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_permissions_are_editable(): void
    {
        $role = Role::where('slug', 'manager')->first();
        $perm = Permission::where('slug', 'module.settings')->first();

        $this->put(route('roles.update', $role), ['name' => $role->name, 'status' => 'active', 'permissions' => [$perm->id]])
            ->assertRedirect(route('roles.index'));

        $this->assertEqualsCanonicalizing([$perm->id], $role->fresh()->permissions->pluck('id')->all());
    }

    /* ---- User Management ---- */

    public function test_user_management_renders(): void
    {
        $this->get(route('users.index'))->assertStatus(200);
        $this->get(route('users.create'))->assertStatus(200);
    }

    public function test_user_can_be_created_with_role_and_status(): void
    {
        $role = Role::where('slug', 'admin')->first();

        $this->post(route('users.store'), [
            'name' => 'Jane Doe',
            'email' => 'jane@test.com',
            'phone' => '555',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role_id' => $role->id,
            'status' => 'active',
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'jane@test.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('Jane Doe', $user->name);
        $this->assertSame($role->id, $user->role_id);
        $this->assertTrue($user->isActive());
        // password hashed, never plaintext
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertNotSame('secret123', $user->password);
    }

    public function test_email_is_unique(): void
    {
        $this->userWithRole('admin', 'dup@test.com');

        $this->post(route('users.store'), [
            'name' => 'Other', 'email' => 'dup@test.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'status' => 'active',
        ])->assertSessionHasErrors('email');
    }

    public function test_password_is_required_on_create_and_min_8(): void
    {
        $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@test.com', 'status' => 'active'])->assertSessionHasErrors('password');
        $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@test.com', 'password' => 'short', 'password_confirmation' => 'short', 'status' => 'active'])->assertSessionHasErrors('password');
    }

    public function test_user_can_be_edited_without_changing_password(): void
    {
        $user = $this->userWithRole('admin');
        $originalHash = $user->password;

        $this->put(route('users.update', $user), [
            'name' => 'New Name', 'email' => $user->email, 'phone' => '999', 'status' => 'active', 'role_id' => $user->role_id,
            // no password
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('999', $user->phone);
        $this->assertSame($originalHash, $user->password, 'password should not change when blank');
    }

    public function test_activate_deactivate_user(): void
    {
        $user = $this->userWithRole('admin');
        $this->assertTrue($user->isActive());

        $this->patch(route('users.toggle-status', $user));
        $this->assertFalse($user->fresh()->isActive());

        $this->patch(route('users.toggle-status', $user));
        $this->assertTrue($user->fresh()->isActive());
    }

    public function test_reset_password_hashes_and_does_not_display(): void
    {
        $user = $this->userWithRole('admin');
        $old = $user->password;

        $response = $this->post(route('users.reset-password', $user));

        $user->refresh();
        $this->assertNotSame($old, $user->password);
        // response must not contain plaintext new password / old password
        $response->assertSessionHas('success');
        $this->assertStringNotContainsString($old, $response->getContent());
    }

    public function test_search_filters_and_pagination(): void
    {
        $this->userWithRole('admin', 'alice@test.com');
        $this->userWithRole('manager', 'bob@test.com');

        $this->get(route('users.index', ['search' => 'alice']))->assertStatus(200)->assertSee('alice@test.com')->assertDontSee('bob@test.com');
        $this->get(route('users.index', ['status' => 'inactive']))->assertStatus(200);
        $this->get(route('users.index', ['role_id' => Role::where('slug','manager')->first()->id]))->assertStatus(200);
    }

    public function test_passwords_are_never_displayed(): void
    {
        $user = $this->userWithRole('admin', 'sec@test.com');
        $this->get(route('users.edit', $user))->assertStatus(200)->assertDontSee($user->password);
    }

    /* ---- Permission service ---- */

    public function test_permission_service_modules(): void
    {
        $modules = app(PermissionService::class)->modules();
        $this->assertTrue($modules->has('dashboard'));
        $this->assertTrue($modules->has('sales'));
    }

    /* ---- helper ---- */
    private function userWithRole(string $slug, string $email = null): User
    {
        $role = Role::where('slug', $slug)->first();
        return User::create([
            'name' => 'Test '.$slug,
            'email' => $email ?? $slug.'@test.com',
            'password' => Hash::make('secret123'),
            'role_id' => $role?->id,
            'status' => 'active',
        ]);
    }
}
