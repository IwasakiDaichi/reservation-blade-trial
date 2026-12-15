<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class UbAccountLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['reservation.ub_email_domains' => ['ubaguio.edu']]);
    }

    private function fakeGoogleUser(string $email): void
    {
        $googleUser = new SocialiteUser();
        $googleUser->map(['id' => '123', 'name' => 'Juan Cruz', 'email' => $email]);
        $googleUser->user = ['email_verified' => true];
        $googleUser->token = 'token';

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        Http::fake();
    }

    public function test_home_page_offers_both_ways_in(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Log in with your student account')
            ->assertSee('CPDO sign in');
    }

    public function test_ub_email_can_log_in_and_becomes_a_student(): void
    {
        $this->fakeGoogleUser('20162499@s.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => '20162499@s.ubaguio.edu', 'role' => 'student']);
    }

    public function test_approved_base_ub_domain_can_log_in(): void
    {
        $this->fakeGoogleUser('student@ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_google_account_lookup_is_case_insensitive_without_changing_the_stored_email(): void
    {
        $user = User::factory()->create([
            'email' => 'Student.Name@s.ubaguio.edu',
            'role' => 'student',
        ]);
        $this->fakeGoogleUser('student.name@s.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'Student.Name@s.ubaguio.edu',
        ]);
    }

    public function test_a_cpdo_staff_email_is_sent_back_to_the_staff_sign_in(): void
    {
        User::factory()->create(['email' => 'staff@ubaguio.edu', 'role' => 'cpdo_admin']);
        $this->fakeGoogleUser('staff@ubaguio.edu');

        $this->get(route('google.callback'))
            ->assertRedirect('/')
            ->assertSessionHas('login_error');

        $this->assertGuest();
    }

    public function test_non_ub_google_account_is_turned_away(): void
    {
        $this->fakeGoogleUser('someone@gmail.com');

        $this->get(route('google.callback'))
            ->assertRedirect('/')
            ->assertSessionHas('login_error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'someone@gmail.com']);
    }

    public function test_lookalike_domain_is_turned_away(): void
    {
        $this->fakeGoogleUser('someone@notubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_empty_domain_list_rejects_google_login(): void
    {
        config(['reservation.ub_email_domains' => []]);
        $this->fakeGoogleUser('student@s.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect('/')->assertSessionHas('login_error');

        $this->assertGuest();
    }

    public function test_whitespace_only_domain_list_rejects_google_login(): void
    {
        config(['reservation.ub_email_domains' => ['  ', "\t"]]);
        $this->fakeGoogleUser('student@s.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect('/')->assertSessionHas('login_error');

        $this->assertGuest();
    }

    public function test_missing_domain_configuration_rejects_google_login(): void
    {
        $this->app['config']->offsetUnset('reservation.ub_email_domains');
        $this->fakeGoogleUser('student@s.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect('/')->assertSessionHas('login_error');

        $this->assertGuest();
    }

    public function test_unapproved_domain_is_rejected_from_the_dean_portal_too(): void
    {
        User::factory()->create(['email' => 'dean@example.com', 'role' => 'dean']);
        $this->fakeGoogleUser('dean@example.com');

        $this->withSession(['login_portal' => 'dean'])
            ->get(route('google.callback'))
            ->assertRedirect('/')
            ->assertSessionHas('login_error');

        $this->assertGuest();
    }
}
