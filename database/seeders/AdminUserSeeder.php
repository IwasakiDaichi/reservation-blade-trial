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

        $email = strtolower(trim($email));

        $accounts = User::whereRaw('LOWER(email) = ?', [$email])->get();

        if ($accounts->count() > 1) {
            throw new RuntimeException('CPDO_ADMIN_EMAIL matches multiple existing accounts; resolve the email collision before seeding.');
        }

        $admin = $accounts->first();

        if (! $admin) {
            $admin = User::create([
                'name' => 'CPDO Administrator',
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'cpdo_admin',
                'email_verified_at' => now(),
            ]);
        } elseif ($admin->role !== 'cpdo_admin') {
            throw new RuntimeException(sprintf(
                'CPDO_ADMIN_EMAIL "%s" already belongs to an account with role "%s"; configure an unused email for the CPDO administrator.',
                $admin->email,
                $admin->role
            ));
        } elseif ($admin->email !== $email) {
            $admin->email = $email;
            $admin->save();
        }
    }
}
