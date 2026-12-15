<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const EMAIL = 'reservations@e.ubaguio.edu';

    /** The shared CPDO account that walk-in applicants use on the device CPDO hands them. */
    public function up(): void
    {
        if (DB::table('users')->whereRaw('LOWER(email) = ?', [self::EMAIL])->exists()) {
            return; // never touch an account that already exists
        }

        DB::table('users')->insert([
            'name' => 'CPDO Walk-in Desk',
            'email' => self::EMAIL,
            'password' => null, // the deployment seeder provisions the CPDO login credential
            'role' => 'walk_in',
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // The account may have existed before this migration, so never delete it on rollback.
    }
};
