<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** CPDO decides which accounts are the deans (and of which department). */
class AdminDeanController extends Controller
{
    public function index()
    {
        $departments = Department::where('is_listed', true)->orderBy('id')->with('deans')->get();

        return view('admin.deans.index', compact('departments'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'department_id' => ['required', Rule::exists('departments', 'id')->where('is_listed', true)],
        ]);

        $email = strtolower(trim($validated['email']));
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing && $existing->role !== 'dean') {
            return back()->withInput()->withErrors([
                'email' => 'That email already belongs to a '.($existing->role === 'cpdo_admin' ? 'CPDO staff' : 'student').' account.',
            ]);
        }

        $dean = $existing ?? new User(['email' => $email, 'password' => bcrypt(Str::random(32))]);
        $dean->forceFill([
            'name' => trim($validated['name']),
            'role' => 'dean',
            'department_id' => $validated['department_id'],
            'email_verified_at' => $dean->email_verified_at ?? now(),
        ])->save();

        // Requests that were sent straight to CPDO because this department had no dean stay with CPDO.
        return redirect()->route('admin.deans.index')->with('success', 'Dean saved. They can now sign in from the home page with "Dean sign in".');
    }

    public function destroy(User $dean)
    {
        abort_unless($dean->role === 'dean', 404);

        $departmentId = $dean->department_id;
        $dean->delete();

        // If that was the department's last dean, requests still waiting for a dean go to CPDO instead.
        $released = 0;
        if (! User::where('role', 'dean')->where('department_id', $departmentId)->exists()) {
            $stuck = Reservation::where('department_id', $departmentId)->where('status', 'awaiting_dean')->get();

            foreach ($stuck as $reservation) {
                $reservation->update(['status' => 'pending']);
                ReservationAlerts::cpdo('New reservation request', ReservationAlerts::requestSummary($reservation).' (The department has no dean account, so it came straight to CPDO.)');
                $released++;
            }
        }

        return redirect()->route('admin.deans.index')->with('success', 'Dean removed.'.($released ? " {$released} waiting request(s) were sent to CPDO." : ''));
    }
}
