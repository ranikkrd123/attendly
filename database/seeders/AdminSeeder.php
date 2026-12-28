<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\WeakPasswords;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('ADMIN_PASSWORD');

        if (strlen($password) < 10 || WeakPasswords::matches($password)) {
            throw new \RuntimeException('Set ADMIN_PASSWORD in .env to a strong password (10+ characters) before seeding.');
        }

        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@example.com')],
            [
                'name' => 'System Admin',
                'password' => $password,
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );
    }
}
