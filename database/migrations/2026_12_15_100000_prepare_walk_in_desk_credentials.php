<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EMAIL = 'reservations@e.ubaguio.edu';

    public function up(): void
    {
        Schema::table('users', function ($table) {
            $table->string('password')->nullable()->change();
        });

        $accounts = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [self::EMAIL])
            ->get();

        $walkIns = $accounts->where('role', 'walk_in');

        if ($walkIns->count() > 1) {
            throw new RuntimeException('Multiple walk-in desk accounts use the configured email; resolve the duplicate accounts before continuing.');
        }

        $walkIn = $walkIns->first();

        if (! $walkIn) {
            return;
        }

        $canonicalEmailInUse = $accounts->contains(fn ($account) => $account->id !== $walkIn->id);

        if ($canonicalEmailInUse) {
            throw new RuntimeException('The lowercase walk-in email belongs to another account; resolve the account conflict before continuing.');
        }

        DB::table('users')->where('id', $walkIn->id)->update([
            'email' => self::EMAIL,
            'password' => null,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Intentionally irreversible: restoring an unknown credential would be unsafe.
    }
};
