<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Operator Satu', 'operator1@example.test', UserRole::Operator],
            ['Operator Dua', 'operator2@example.test', UserRole::Operator],
            ['Verifikator', 'verifikator@example.test', UserRole::Verifikator],
            ['Viewer', 'viewer@example.test', UserRole::Viewer],
        ] as [$name, $email, $role]) {
            User::firstOrNew(['email' => $email])->forceFill([
                'name' => $name,
                'password' => config('trade.seed_password'),
                'role' => $role,
                'is_active' => true,
            ])->save();
        }
    }
}
