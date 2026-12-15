<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\WalkInDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class WalkInDeskCredentialTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'reservations@e.ubaguio.edu';

    public function test_walk_in_migrations_use_lowercase_email_and_do_not_set_a_password(): void
    {
        $desk = User::where('email', self::EMAIL)->firstOrFail();

        $this->assertSame('walk_in', $desk->role);
        $this->assertNull($desk->password);
    }

    public function test_walk_in_account_migration_does_not_overwrite_an_existing_other_role(): void
    {
        User::where('email', self::EMAIL)->delete();
        $existing = User::factory()->create([
            'email' => self::EMAIL,
            'name' => 'Existing Student',
            'role' => 'student',
            'password' => Hash::make('Existing-Student-Password-123'),
        ]);
        $existingHash = $existing->password;

        $migration = require database_path('migrations/2026_12_14_100000_create_walk_in_desk_account.php');
        $migration->up();

        $existing->refresh();
        $this->assertSame('Existing Student', $existing->name);
        $this->assertSame('student', $existing->role);
        $this->assertSame($existingHash, $existing->password);
        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', [self::EMAIL])->count());
    }

    public function test_walk_in_migration_rollback_does_not_delete_an_existing_account(): void
    {
        $desk = User::where('email', self::EMAIL)->firstOrFail();
        $migration = require database_path('migrations/2026_12_14_100000_create_walk_in_desk_account.php');

        $migration->down();

        $this->assertDatabaseHas('users', [
            'id' => $desk->id,
            'email' => self::EMAIL,
            'role' => 'walk_in',
        ]);
    }

    public function test_forward_migration_canonicalizes_and_clears_a_legacy_walk_in_credential(): void
    {
        $desk = User::where('email', self::EMAIL)->firstOrFail();
        $desk->forceFill([
            'email' => 'Reservations@e.ubaguio.edu',
            'password' => 'Legacy-Password-From-Previous-Migration',
        ])->save();

        $migration = require database_path('migrations/2026_12_15_100000_prepare_walk_in_desk_credentials.php');
        $migration->up();

        $desk->refresh();
        $this->assertSame(self::EMAIL, $desk->email);
        $this->assertNull($desk->password);
        $this->assertSame('walk_in', $desk->role);
    }

    public function test_walk_in_desk_seeder_requires_a_deployment_password_and_sets_it_without_logging_it(): void
    {
        config(['services.walk_in_desk.password' => 'Configured-Walkin-Password-123']);

        app(WalkInDeskSeeder::class)->run();

        $desk = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertTrue(Hash::check('Configured-Walkin-Password-123', $desk->password));

        $desk->update(['password' => 'Temporary-Profile-Password-456']);
        app(WalkInDeskSeeder::class)->run();

        $this->assertTrue(Hash::check('Configured-Walkin-Password-123', $desk->fresh()->password));
    }

    public function test_walk_in_desk_seeder_does_not_take_over_another_role(): void
    {
        config(['services.walk_in_desk.password' => 'Configured-Walkin-Password-123']);
        User::where('email', self::EMAIL)->delete();
        $student = User::factory()->create([
            'email' => self::EMAIL,
            'role' => 'student',
        ]);
        $originalHash = $student->password;

        try {
            app(WalkInDeskSeeder::class)->run();
            $this->fail('Expected the seeder to reject an email owned by another role.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('belongs to another role', $exception->getMessage());
        }

        $student->refresh();
        $this->assertSame('student', $student->role);
        $this->assertSame($originalHash, $student->password);
    }

    public function test_walk_in_desk_seeder_rejects_missing_empty_and_whitespace_only_passwords(): void
    {
        foreach ([null, '', '                '] as $password) {
            config(['services.walk_in_desk.password' => $password]);

            try {
                app(WalkInDeskSeeder::class)->run();
                $this->fail('Expected missing or blank deployment credentials to be rejected.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('WALK_IN_DESK_PASSWORD', $exception->getMessage());
            }
        }

        $this->assertNull(User::where('email', self::EMAIL)->value('password'));
    }

    public function test_walk_in_desk_seeder_rejects_passwords_shorter_than_twelve_characters(): void
    {
        config(['services.walk_in_desk.password' => 'Short-123']);

        try {
            app(WalkInDeskSeeder::class)->run();
            $this->fail('Expected a deployment password shorter than 12 characters to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('WALK_IN_DESK_PASSWORD', $exception->getMessage());
        }

        $this->assertNull(User::where('email', self::EMAIL)->value('password'));
    }
}
