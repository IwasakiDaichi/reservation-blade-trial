<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_is_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertStatus(404);

        $this->assertGuest();
    }

    public function test_registration_normalizes_a_new_email_address(): void
    {
        Route::post('/_test/register', [RegisteredUserController::class, 'store'])->middleware('web');

        $this->post('/_test/register', [
            'name' => 'Test User',
            'email' => 'New.User@Example.com',
            'password' => 'Strong-Password-123!',
            'password_confirmation' => 'Strong-Password-123!',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', [
            'email' => 'new.user@example.com',
            'role' => 'student',
        ]);
    }

    public function test_registration_rejects_an_existing_email_with_different_capitalization(): void
    {
        Route::post('/_test/register', [RegisteredUserController::class, 'store'])->middleware('web');
        User::factory()->create(['email' => 'Existing.User@Example.com']);

        $this->from('/_test/register')->post('/_test/register', [
            'name' => 'Duplicate User',
            'email' => 'existing.user@example.com',
            'password' => 'Strong-Password-123!',
            'password_confirmation' => 'Strong-Password-123!',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::whereRaw('LOWER(email) = ?', ['existing.user@example.com'])->count());
    }
}
