<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect()
    {
        // Remember which sign in page started this (the dean page shares the same Google callback).
        session(['login_portal' => 'student']);

        return $this->googleRedirect();
    }

    /** Starts the Google sign in for the dean page. */
    public function redirectForDean()
    {
        session(['login_portal' => 'dean']);

        return $this->googleRedirect();
    }

    private function googleRedirect()
    {
        return Socialite::driver('google')
            ->scopes([
                'openid',
                'email',
                'profile',
                'https://www.googleapis.com/auth/user.phonenumbers.read',
            ])
            ->with([
                'include_granted_scopes' => 'true',
            ])
            ->redirect();
    }

    /** True only when the email matches a configured UB domain or its subdomain. */
    private function isUbEmail(string $email): bool
    {
        $domains = config('reservation.ub_email_domains', []);

        if (! is_array($domains) || $domains === []) {
            return false;
        }

        $at = strrpos($email, '@');

        if ($at === false || $at === strlen($email) - 1) {
            return false;
        }

        $host = strtolower(substr($email, $at + 1));

        foreach ($domains as $domain) {
            if (! is_string($domain) || trim($domain) === '') {
                continue;
            }

            $domain = strtolower(trim($domain));

            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /** Only accounts that CPDO registered as deans can sign in here. */
    private function deanCallback(string $email)
    {
        $dean = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->where('role', 'dean')->first();

        if (! $dean) {
            return redirect()->route('dean.login')->with('login_error', 'This email is not registered as a dean account. Please ask CPDO to add you.');
        }

        Auth::login($dean);
        request()->session()->regenerate();
        request()->session()->forget('url.intended');

        return redirect()->route('dashboard');
    }

    public function callback()
    {
        $googleUser = Socialite::driver('google')->user();

        $email = strtolower(trim((string) $googleUser->getEmail()));

        if (!$email || !($googleUser->user['email_verified'] ?? false)) {
            abort(403, 'A verified Google email address is required.');
        }

        $portal = session()->pull('login_portal', 'student');

        if (! $this->isUbEmail($email)) {
            return redirect('/')->with('login_error', 'Please log in with your University of Baguio account (for example name@s.ubaguio.edu). Other Google accounts cannot be used.');
        }

        if ($portal === 'dean') {
            return $this->deanCallback($email);
        }

        // Deans have their own sign in page.
        if (User::whereRaw('LOWER(email) = ?', [strtolower($email)])->where('role', 'dean')->exists()) {
            return redirect()->route('dean.login')->with('login_error', 'This is a dean account. Please sign in here with your UB account.');
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user && in_array($user->role, ['cpdo_admin', 'walk_in'], true)) {
            return redirect('/')->with('login_error', 'This account is a CPDO account. Please use "CPDO sign in" with your email and password.');
        }

        if (!$user) {
            $user = User::create([
                'name' => $googleUser->getName() ?: 'Student',
                'email' => $email,
                'password' => bcrypt(Str::random(32)),
                'role' => 'student',
                'email_verified_at' => now(),
            ]);
        }

        // Retrieve the phone number from Google People API.
        $response = Http::withToken($googleUser->token)
            ->get('https://people.googleapis.com/v1/people/me', [
                'personFields' => 'phoneNumbers',
            ]);

        if ($response->successful() && blank($user->mobile_number)) {
            $phoneNumbers = collect(
                $response->json('phoneNumbers', [])
            );

            $selectedPhone = $phoneNumbers->first(
                fn ($phone) => data_get($phone, 'metadata.primary')
            ) ?? $phoneNumbers->first();

            $googlePhone = data_get($selectedPhone, 'canonicalForm')
                ?: data_get($selectedPhone, 'value');

            if (filled($googlePhone)) {
                $user->mobile_number = $googlePhone;
                $user->save();
            }
        }

        Auth::login($user);
        request()->session()->regenerate();

        request()->session()->forget('url.intended');

        return redirect()->route('dashboard');
    }
}
