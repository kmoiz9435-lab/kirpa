<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // User::factory(10)->create();

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Preserve existing admin access: make the first user Super Admin.
        $superAdmin = \App\Models\Role::where('slug', 'super-admin')->first();
        if ($superAdmin) {
            $user->forceFill(['role_id' => $superAdmin->id])->save();
        }

        gd:

        
    }
}
