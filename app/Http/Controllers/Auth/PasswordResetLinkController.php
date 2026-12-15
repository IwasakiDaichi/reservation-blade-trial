<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $email = strtolower(trim($validated['email']));
        $walkIn = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('role', 'walk_in')
            ->exists();

        if (! $walkIn) {
            Password::sendResetLink(['email' => $email]);
        }

        // Use the same public response for walk-in, valid, and unknown addresses.
        return back()->with('status', __(Password::RESET_LINK_SENT));
    }
}
