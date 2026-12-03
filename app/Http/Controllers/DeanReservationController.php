<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\ReservationAlerts;
use Illuminate\Http\Request;

/** A dean reviews the reservation requests of their own department before they go to CPDO. */
class DeanReservationController extends Controller
{
    public function index(Request $request)
    {
        $dean = $request->user();
        $tab = $request->query('tab') === 'all' ? 'all' : 'waiting';

        $base = Reservation::with('user', 'venue', 'department', 'equipment', 'dean')
            ->where('department_id', $dean->department_id);

        $waitingCount = (clone $base)->where('status', 'awaiting_dean')->count();

        $reservations = $base
            ->when($tab === 'waiting', fn ($q) => $q->where('status', 'awaiting_dean'))
            ->latest()
            ->get();

        return view('dean.reservations.index', compact('reservations', 'tab', 'waitingCount'));
    }

    public function approve(Request $request, Reservation $reservation)
    {
        $this->authorizeReview($request, $reservation);

        $reservation->update([
            'status' => 'pending', // now waits for CPDO
            'dean_reviewed_by' => $request->user()->id,
            'dean_reviewed_at' => now(),
        ]);

        $reservation->notifyApplicant(
            'Your dean approved your request',
            'Dean '.$request->user()->name.' approved reservation #'.$reservation->id.' ("'.$reservation->purpose.'"). It now goes to CPDO for the final decision.',
        );

        ReservationAlerts::cpdo(
            'New reservation request (dean approved)',
            ReservationAlerts::requestSummary($reservation).' Approved by Dean '.$request->user()->name.'.'
        );

        return redirect()->route('dean.reservations.index')
            ->with('success', 'Approved. The request was sent to CPDO and the student was notified.');
    }

    public function reject(Request $request, Reservation $reservation)
    {
        $this->authorizeReview($request, $reservation);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
        ]);

        $reservation->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'dean_reviewed_by' => $request->user()->id,
            'dean_reviewed_at' => now(),
        ]);

        $reservation->notifyApplicant(
            'Your dean did not approve your request',
            'Dean '.$request->user()->name.' did not approve reservation #'.$reservation->id.' ("'.$reservation->purpose.'"). Reason: '.$validated['rejection_reason'],
        );

        return redirect()->route('dean.reservations.index')
            ->with('success', 'Rejected. The student was told why.');
    }

    /** Only the deans of the student's own department can decide, and only while the request waits for a dean. */
    private function authorizeReview(Request $request, Reservation $reservation): void
    {
        abort_unless($reservation->department_id !== null && $reservation->department_id === $request->user()->department_id, 403);

        abort_unless($reservation->isAwaitingDean(), 409, 'This request is no longer waiting for a dean.');
    }
}
