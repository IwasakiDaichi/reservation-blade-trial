<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ReservationNotice;
use Illuminate\Support\Facades\Notification;

/** In-app notices for CPDO staff and deans. A notice problem never blocks the action behind it. */
class ReservationAlerts
{
    /** Tells every CPDO account about something that needs attention. */
    public static function cpdo(string $title, string $message, ?string $url = null): void
    {
        $admins = User::where('role', 'cpdo_admin')->get();

        if ($admins->isEmpty()) {
            return;
        }

        try {
            Notification::send($admins, new ReservationNotice($title, $message, $url ?? route('admin.reservations.index', ['status' => 'pending'])));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Tells the deans of the reservation's department that a request is waiting for them. */
    public static function deans(Reservation $reservation, string $title, string $message): void
    {
        $deans = User::where('role', 'dean')->where('department_id', $reservation->department_id)->get();

        if ($deans->isEmpty()) {
            return;
        }

        try {
            Notification::send($deans, new ReservationNotice($title, $message, route('dean.reservations.index')));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** "Juan Dela Cruz requested Gym on Dec 05, 2026, 9:00 AM - 11:00 AM for "Foundation Day"." */
    public static function requestSummary(Reservation $reservation): string
    {
        $reservation->loadMissing('venue');

        $time = $reservation->start_time && $reservation->end_time
            ? \Carbon\Carbon::createFromFormat('H:i', substr((string) $reservation->start_time, 0, 5))->format('g:i A')
                .' - '.\Carbon\Carbon::createFromFormat('H:i', substr((string) $reservation->end_time, 0, 5))->format('g:i A')
            : (string) $reservation->time;

        return $reservation->applicantName().' requested '.$reservation->venueName().' on '
            .$reservation->dateText().', '.$time.' for "'.$reservation->purpose.'".';
    }
}
