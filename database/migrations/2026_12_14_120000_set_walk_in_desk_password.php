<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    private const EMAIL = 'reservations@e.ubaguio.edu';

    /**
     * The walk-in desk account signs in on the "CPDO sign in" page with this email and a password.
     * The password below is for testing: change it before going live (Profile > Password, or tinker).
     */
    public function up(): void
    {
        $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [self::EMAIL])->first();

        if ($existing && $existing->role !== 'walk_in') {
            return; // never take over a real staff or student account
        }

        $values = [
            'name' => 'CPDO Walk-in Desk',
            'role' => 'walk_in',
            'password' => Hash::make('Walkintry'),
            'email_verified_at' => now(),
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update($values);
        } else {
            DB::table('users')->insert($values + ['email' => self::EMAIL, 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the account itself belongs to the earlier migration.
    }
};
