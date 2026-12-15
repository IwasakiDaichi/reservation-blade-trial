<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class WalkInDeskSeeder extends Seeder
{
    private const EMAIL = 'reservations@e.ubaguio.edu';

    public function run(): void
    {
        $password = config('services.walk_in_desk.password');

        if (! is_string($password) || trim($password) === '' || strlen($password) < 12) {
            throw new RuntimeException('Configure WALK_IN_DESK_PASSWORD with at least 12 characters before seeding.');
        }

        $account = User::query()
            ->whereRaw('LOWER(email) = ?', [self::EMAIL])
            ->first();

        if (! $account || $account->role !== 'walk_in') {
            throw new RuntimeException('The configured walk-in desk account is missing or belongs to another role.');
        }

        // Intentional: deployment configuration is authoritative on every db:seed run.
        $account->forceFill([
            'email' => self::EMAIL,
            'password' => $password,
        ])->save();
    }
}
