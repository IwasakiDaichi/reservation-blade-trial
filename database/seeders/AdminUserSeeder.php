<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('services.cpdo_admin.email');
        $password = config('services.cpdo_admin.password');

        if (! is_string($email) || trim($email) === '' || ! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException(
                'Configure CPDO_ADMIN_EMAIL and a CPDO_ADMIN_PASSWORD of at least 12 characters before seeding.'
            );
        }

        $admin = User::firstOrCreate(
            ['email' => trim($email)],
            [
                'name' => 'CPDO Administrator',
                'password' => Hash::make($password),
                'role' => 'cpdo_admin',
                'email_verified_at' => now(),
            ]
        );

        if ($admin->role !== 'cpdo_admin') {
            throw new RuntimeException(sprintf(
                'CPDO_ADMIN_EMAIL "%s" already belongs to an account with role "%s"; configure an unused email for the CPDO administrator.',
                $admin->email,
                $admin->role
            ));
        }
    }
}
