<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: one admin, from ADMIN_* in .env, and nothing else, in every
     * environment. There is no demo data seeder; owners, buildings and money are entered in the app.
     * Safe to run again: an existing admin keeps its password.
     */
    public function run(): void
    {
        $config = config('building.admin');

        foreach (['username', 'phone', 'password'] as $key) {
            if (blank($config[$key])) {
                throw new RuntimeException('Set ADMIN_'.strtoupper($key).' in .env before seeding.');
            }
        }

        // Production: the admin password must pass the strong rule (12+ characters, mixed case, numbers,
        // symbols, not in a known breach): the admin account reaches every owner's data.
        $check = Validator::make(['password' => $config['password']], ['password' => [Password::default()]]);
        if (app()->isProduction() && $check->fails()) {
            throw new RuntimeException('ADMIN_PASSWORD is too weak: '.implode(' ', $check->errors()->all()));
        }

        $admin = User::firstOrNew(['username' => Str::lower(trim($config['username']))]);

        $admin->forceFill([
            'name' => $config['name'],
            'role' => Role::Admin,
            'phone' => $config['phone'],
        ]);

        if (! $admin->exists) {
            $admin->password = $config['password'];
            $admin->password_set_at = now();
        }

        $admin->save();
    }
}
