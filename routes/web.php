<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\AdminReservationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarEntryController;
use App\Http\Controllers\VenueController;
use App\Http\Controllers\AdminVenueController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\DeanReservationController;
use App\Http\Controllers\AdminDeanController;
use App\Http\Controllers\Auth\DeanLoginController;

// Public landing page
Route::get('/', function () {
    return view('welcome');
});

// Dashboard
Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', PreventBackHistory::class])
    ->name('dashboard');

// Authenticated user routes
Route::middleware([
    'auth',
    PreventBackHistory::class
])->group(function () {

    // Profile
    Route::patch('/profile/complete', [
        ProfileController::class,
        'completeStudentProfile'
    ])->name('profile.complete');

    Route::get('/profile', [
        ProfileController::class,
        'edit'
    ])->name('profile.edit');

    Route::patch('/profile', [
        ProfileController::class,
        'update'
    ])->name('profile.update');

    Route::delete('/profile', [
        ProfileController::class,
        'destroy'
    ])->name('profile.destroy');

    // Reservation PDF printing
    Route::get('/reservations/{reservation}/print', [
        ReservationController::class,
        'print'
    ])->name('reservations.print');

    // Notices (students: messages from CPDO; CPDO: new requests and cancellations)
    Route::get('/notifications', [
        NotificationController::class,
        'index'
    ])->name('notifications.index');

});

// Student routes (deans can also make reservations of their own)
Route::middleware([
    'auth',
    'role:student,dean,walk_in',
    PreventBackHistory::class
])->group(function () {

    Route::get('/reservations', [
        ReservationController::class,
        'index'
    ])->name('reservations.index');

    Route::get('/reservations/create', [
        ReservationController::class,
        'create'
    ])->name('reservations.create');

    Route::post('/reservations', [
        ReservationController::class,
        'store'
    ])->name('reservations.store');

    // Student cancels their own reservation, and asks to talk to a double-booking holder
    Route::patch('/reservations/{reservation}/cancel', [
        ReservationController::class,
        'cancel'
    ])->name('reservations.cancel');

    Route::post('/reservations/contact', [
        ReservationController::class,
        'contact'
    ])->name('reservations.contact');

    // Browse venues and see their details
    Route::get('/venues', [
        VenueController::class,
        'index'
    ])->name('venues.index');

    Route::get('/venues/{venue}', [
        VenueController::class,
        'show'
    ])->name('venues.show');

});

// Dean routes: a dean reviews the reservation requests of their own department before CPDO
Route::middleware([
    'auth',
    'role:dean',
    PreventBackHistory::class
])
    ->prefix('dean')
    ->name('dean.')
    ->group(function () {

        Route::get('/reservations', [
            DeanReservationController::class,
            'index'
        ])->name('reservations.index');

        Route::patch('/reservations/{reservation}/approve', [
            DeanReservationController::class,
            'approve'
        ])->name('reservations.approve');

        Route::patch('/reservations/{reservation}/reject', [
            DeanReservationController::class,
            'reject'
        ])->name('reservations.reject');

        // The calendar, view only (CPDO is the only one who can change it)
        Route::get('/calendar', [
            CalendarController::class,
            'index'
        ])->name('calendar');

    });

// CPDO Admin routes
Route::middleware([
    'auth',
    'role:cpdo_admin',
    PreventBackHistory::class
])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        // Reservation management
        Route::get('/reservations', [
            AdminReservationController::class,
            'index'
        ])->name('reservations.index');

        // Manage reservation signatures
        Route::get('/reservations/{reservation}/signatures', [
            AdminReservationController::class,
            'editSignatures'
        ])->name('reservations.signatures.edit');

        Route::put('/reservations/{reservation}/signatures', [
            AdminReservationController::class,
            'updateSignatures'
        ])->name('reservations.signatures.update');

        // CPDO cancels a reservation (with a reason the student can read)
        Route::patch('/reservations/{reservation}/cancel', [
            AdminReservationController::class,
            'cancel'
        ])->name('reservations.cancel');

        // Approve or reject reservations
        Route::patch('/reservations/{reservation}/{status}', [
            AdminReservationController::class,
            'updateStatus'
        ])
            ->whereIn('status', ['approved', 'rejected'])
            ->name('reservations.updateStatus');

        // Admin dashboard
        Route::get('/dashboard', [
            AdminDashboardController::class,
            'index'
        ])->name('dashboard');
        // Calendar of Activities (admin only)
        Route::get('/calendar', [
            CalendarController::class,
            'index'
        ])->name('calendar');

        Route::post('/calendar/entries', [
            CalendarEntryController::class,
            'store'
        ])->name('calendar.entries.store');

        Route::patch('/calendar/entries/{entry}', [
            CalendarEntryController::class,
            'update'
        ])->name('calendar.entries.update');

        Route::delete('/calendar/entries/{entry}', [
            CalendarEntryController::class,
            'destroy'
        ])->name('calendar.entries.destroy');

        Route::patch('/calendar/reservations/{reservation}/remarks', [
            CalendarEntryController::class,
            'remarks'
        ])->name('calendar.remarks');

        // Dean accounts (which account approves which department's requests first)
        Route::get('/deans', [
            AdminDeanController::class,
            'index'
        ])->name('deans.index');

        Route::post('/deans', [
            AdminDeanController::class,
            'store'
        ])->name('deans.store');

        Route::delete('/deans/{dean}', [
            AdminDeanController::class,
            'destroy'
        ])->name('deans.destroy');

        // Venue management (details and Active / Maintenance / Deactivated)
        Route::resource('venues', AdminVenueController::class)
            ->except(['show', 'destroy']);

        Route::patch('/venues/{venue}/status', [
            AdminVenueController::class,
            'status'
        ])->name('venues.status');

    });

// Dean sign in page (deans use their UB Google account, same as students, but on their own page)
Route::get('/dean/login', [
    DeanLoginController::class,
    'create'
])->name('dean.login');

Route::get('/auth/google/dean', [
    GoogleAuthController::class,
    'redirectForDean'
])->name('dean.google.redirect');

// Google Authentication
Route::get('/auth/google', [
    GoogleAuthController::class,
    'redirect'
])->name('google.redirect');

Route::get('/auth/google/callback', [
    GoogleAuthController::class,
    'callback'
])->name('google.callback');

// ---------------------------------------------------------------------------
// TEMPORARY TEST LOGIN FOR WALK-IN DESK: /walkinaccount (same rules as /deansaccount below).
// ---------------------------------------------------------------------------
Route::get('/walkinaccount', function (\Illuminate\Http\Request $request) {
    abort_unless(app()->environment('local'), 404);

    $desk = \App\Models\User::firstOrCreate(
        ['email' => 'reservations@e.ubaguio.edu'],
        ['name' => 'CPDO Walk-in Desk', 'password' => bcrypt(\Illuminate\Support\Str::random(40)), 'role' => 'walk_in', 'email_verified_at' => now()]
    );
    abort_unless($desk->role === 'walk_in', 403);

    \Illuminate\Support\Facades\Auth::login($desk);
    $request->session()->regenerate();

    return redirect()->route('venues.index');
});

// ---------------------------------------------------------------------------
// TEMPORARY TEST LOGIN FOR DEANS - delete this whole block before going live.
// Only works when APP_ENV=local. Visit /deansaccount (first department) or
// /deansaccount?department=3 (a specific department id) to be signed in as a test dean.
// ---------------------------------------------------------------------------
Route::get('/deansaccount', function (\Illuminate\Http\Request $request) {
    abort_unless(app()->environment('local'), 404);

    $department = $request->filled('department')
        ? \App\Models\Department::findOrFail($request->query('department'))
        : \App\Models\Department::where('is_listed', true)->orderBy('id')->firstOrFail();

    $dean = \App\Models\User::firstOrNew(['email' => 'test.dean'.$department->id.'@e.ubaguio.edu']);
    $dean->forceFill([
        'name' => 'Test Dean ('.$department->name.')',
        'role' => 'dean',
        'department_id' => $department->id,
        'password' => $dean->password ?: bcrypt(\Illuminate\Support\Str::random(32)),
        'email_verified_at' => $dean->email_verified_at ?? now(),
    ])->save();

    \Illuminate\Support\Facades\Auth::login($dean);
    $request->session()->regenerate();

    return redirect()->route('dean.reservations.index');
});

// Authentication routes
require __DIR__.'/auth.php';
