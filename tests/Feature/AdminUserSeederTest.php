<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'cpdo.admin@example.com';

    public function test_it_creates_the_cpdo_account_from_configured_credentials(): void
    {
        config([
            'services.cpdo_admin.email' => self::EMAIL,
            'services.cpdo_admin.password' => 'Initial-Cpdo-Password-123',
        ]);

        app(AdminUserSeeder::class)->run();

        $admin = User::where('email', self::EMAIL)->firstOrFail();

        $this->assertSame('CPDO Administrator', $admin->name);
        $this->assertSame('cpdo_admin', $admin->role);
        $this->assertTrue(Hash::check('Initial-Cpdo-Password-123', $admin->password));
    }

    public function test_reseeding_does_not_overwrite_existing_cpdo_credentials(): void
    {
        config([
            'services.cpdo_admin.email' => self::EMAIL,
            'services.cpdo_admin.password' => 'Initial-Cpdo-Password-123',
        ]);

        $seeder = app(AdminUserSeeder::class);
        $seeder->run();

        $admin = User::where('email', self::EMAIL)->firstOrFail();
        $admin->update([
            'name' => 'Existing CPDO Account',
            'password' => Hash::make('Existing-Credentials-456'),
        ]);
        $existingPasswordHash = $admin->fresh()->password;

        config(['services.cpdo_admin.password' => 'Replacement-Password-789']);
        $seeder->run();

        $admin->refresh();
        $this->assertSame('Existing CPDO Account', $admin->name);
        $this->assertSame($existingPasswordHash, $admin->password);
        $this->assertTrue(Hash::check('Existing-Credentials-456', $admin->password));
    }

    public function test_it_fails_when_the_configured_email_belongs_to_a_non_cpdo_account(): void
    {
        config([
            'services.cpdo_admin.email' => self::EMAIL,
            'services.cpdo_admin.password' => 'Configured-Cpdo-Password-123',
        ]);

        $existingPasswordHash = Hash::make('Student-Password-456');
        $student = User::factory()->create([
            'email' => self::EMAIL,
            'name' => 'Existing Student',
            'role' => 'student',
            'password' => $existingPasswordHash,
        ]);

        try {
            app(AdminUserSeeder::class)->run();
            $this->fail('Expected the seeder to reject an email owned by a non-CPDO account.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('already belongs to an account with role "student"', $exception->getMessage());
        }

        $student->refresh();
        $this->assertSame('Existing Student', $student->name);
        $this->assertSame('student', $student->role);
        $this->assertSame($existingPasswordHash, $student->password);
    }

    public function test_it_fails_for_missing_or_invalid_credentials(): void
    {
        $invalidConfigurations = [
            ['email' => null, 'password' => 'Configured-Cpdo-Password-123'],
            ['email' => self::EMAIL, 'password' => null],
            ['email' => self::EMAIL, 'password' => 'short'],
        ];

        foreach ($invalidConfigurations as $credentials) {
            config([
                'services.cpdo_admin.email' => $credentials['email'],
                'services.cpdo_admin.password' => $credentials['password'],
            ]);

            try {
                app(AdminUserSeeder::class)->run();
                $this->fail('Expected invalid CPDO credentials to be rejected.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('CPDO_ADMIN_EMAIL', $exception->getMessage());
            }
        }

        $this->assertDatabaseMissing('users', ['role' => 'cpdo_admin']);
    }
}
