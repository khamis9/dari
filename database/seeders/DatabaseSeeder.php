<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: one admin, from ADMIN_* in .env.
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

        $admin = User::firstOrNew(['username' => Str::lower(trim($config['username']))]);

        $admin->forceFill([
            'name' => $config['name'],
            'role' => Role::Admin,
            'phone' => $config['phone'],
        ]);

        if (! $admin->exists) {
            $admin->password = $config['password'];
        }

        $admin->save();
    }
}
