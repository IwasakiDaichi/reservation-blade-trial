<?php

namespace App\Http\Controllers;

use App\Enums\SignatureRole;
use App\Models\Equipment;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\ReservationNotice;
use Carbon\Carbon;
use App\Services\ReservationAlerts;
use App\Services\ReservationFormPdf;
use App\Enums\VenueStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class ReservationController extends Controller
{
    public function index()
    {
        $reservations = Auth::user()
            ->reservations()
            ->with('venue')
            ->latest()
            ->get();

        return view('reservations.index', compact('reservations'));
    }

    public function create()
    {
        $user = Auth::user();

        if ($user->role !== 'walk_in' && (blank($user->department_id) || blank($user->mobile_number))) {
            return redirect()
                ->route('profile.edit')
                ->with('error', 'Please complete your profile (department and mobile number) before making a reservation.');
        }

        $venues = Venue::visibleToStudents()->orderBy('name')->get();

        return view('reservations.create', [
            'venues' => $venues,
            'selectedVenue' => old('venue_id', request('venue')),
            'earliestDate' => $this->earliestDate()->toDateString(),
        ]);
    }

    /** First day a new reservation may be for (CPDO rule: finalized two weeks before the event). */
    private function earliestDate(): Carbon
    {
        return today()->addDays((int) config('reservation.lead_days'));
    }

    public function store(Request $request)
    {
        return $this->submit($request, Auth::user());
    }

    private function submit(Request $request, User $user)
    {
        $isWalkIn = $user->role === 'walk_in';

        if (! $isWalkIn && (blank($user->department_id) || blank($user->mobile_number))) {
            return redirect()
                ->route('profile.edit')
                ->with('error', 'Please complete your profile (department and mobile number) before submitting a reservation.');
        }

        $validated = $request->validate([
            // Walk-ins book through the shared desk account, so the form asks who they are.
            'applicant_name' => [Rule::requiredIf($isWalkIn), 'nullable', 'string', 'max:255'],
            'applicant_mobile' => [Rule::requiredIf($isWalkIn), 'nullable', 'string', 'max:30'],
            'applicant_email' => [Rule::requiredIf($isWalkIn), 'nullable', 'email', 'max:255'],
            'applicant_department' => [Rule::requiredIf($isWalkIn), 'nullable', 'string', 'max:255'],

            'purpose' => 'required|string|max:2000',
            'venue_id' => [
                'required',
                Rule::when(
                    $request->input('venue_id') !== 'other',
                    [Rule::exists('venues', 'id')->where('status', VenueStatus::Active->value)]
                ),
            ],
            'otherVenue' => 'required_if:venue_id,other|nullable|string|max:255',

            'reservationType' => 'required|in:single,multiple',

            'reservedDate' => 'required_if:reservationType,single|nullable|date|after_or_equal:today',
            'startDate' => 'required_if:reservationType,multiple|nullable|date|after_or_equal:today',
            'endDate' => 'required_if:reservationType,multiple|nullable|date|after_or_equal:startDate',

            'startTime' => 'required|date_format:H:i',
            'endTime' => 'required|date_format:H:i|after:startTime|before_or_equal:'.config('reservation.closing_time'),

            'soundSystem' => 'nullable|string|max:255',
            'microphone' => 'nullable|string|max:255',
            'videoWall' => 'nullable|string|max:255',
            'applicant_signature' => 'required|image|mimes:jpeg,png|max:10240',

            'flags' => 'nullable|in:Yes',
            'podium' => 'nullable|in:Yes',
            'platform' => 'nullable|in:Yes',
            'removalOfRings' => 'nullable|in:Yes',

            'tables' => 'nullable|integer|min:0',
            'chairs' => 'nullable|integer|min:0',

            'otherRequrements1' => 'nullable|string|max:2000',
            'agreed' => 'accepted',
        ], [
            'venue_id.required' => 'Please choose a venue.',
            'endTime.before_or_equal' => 'Activities must end by 9:00 PM.',
            'reservedDate.after_or_equal' => 'The reservation date cannot be in the past.',
            'startDate.after_or_equal' => 'The start date cannot be in the past.',
            'venue_id.exists' => 'That venue is not available for reservation right now.',
            'applicant_signature.uploaded' => 'The signature image could not be uploaded. Please choose a smaller JPG or PNG image and try again.',
            'applicant_signature.max' => 'The applicant signature must be 10 MB or smaller.',
        ]);

        $venue = $validated['venue_id'] === 'other' ? null : Venue::find($validated['venue_id']);

        if ($venue && (int) ($validated['chairs'] ?? 0) > $venue->capacity_max) {
            return back()->withInput()->withErrors([
                'chairs' => $venue->name.' holds up to '.number_format($venue->capacity_max).' people.',
            ]);
        }

        $startDate = $validated['reservationType'] === 'single'
            ? $validated['reservedDate']
            : $validated['startDate'];

        $endDate = $validated['reservationType'] === 'single'
            ? $validated['reservedDate']
            : $validated['endDate'];

        // CPDO rule: student activities are not held on Sundays.
        for ($day = Carbon::parse($startDate); $day->lte(Carbon::parse($endDate)); $day->addDay()) {
            if ($day->isSunday()) {
                $field = $validated['reservationType'] === 'single' ? 'reservedDate' : 'startDate';

                return back()->withInput()->withErrors([
                    $field => 'Student activities cannot be held on Sundays. Please choose another date.',
                ]);
            }
        }

        // Double booking: somebody else already has this venue at that date and time.
        if ($venue) {
            $conflicts = Reservation::conflictsFor(
                $venue->id, $startDate, $endDate, $validated['startTime'], $validated['endTime']
            );

            if ($conflicts->isNotEmpty()) {
                return back()->withInput()->with('conflicts', $this->conflictDetails($conflicts, $venue));
            }
        }

        $signaturePath = null;
        $signatureDisk = config('reservation.signature_disk', 'local');
        if ($request->hasFile('applicant_signature')) {
            $signaturePath = $request->file('applicant_signature')->store(
                'reservations/signatures',
                $signatureDisk
            );
            if (! is_string($signaturePath) || $signaturePath === '') {
                throw new RuntimeException('The applicant signature could not be saved.');
            }
        }

        $reservation = DB::transaction(function () use ($user, $isWalkIn, $validated, $venue, $startDate, $endDate, $signaturePath) {
            $reservation = Reservation::create([
                'user_id' => $user->id,
                'applicant_name' => $isWalkIn ? $validated['applicant_name'] : null,
                'applicant_email' => $isWalkIn ? ($validated['applicant_email'] ?? null) : null,
                'applicant_department' => $isWalkIn ? $validated['applicant_department'] : null,
                'department_id' => $isWalkIn ? null : $user->department_id,
                'mobile_number' => $isWalkIn ? $validated['applicant_mobile'] : $user->mobile_number,
                'purpose' => $validated['purpose'],
                'venue_id' => $venue?->id,
                'other_venue' => $venue ? null : ($validated['otherVenue'] ?? null),

                // Keep the existing fields working with older pages.
                'reserved_date' => $startDate,
                'time' => $validated['startTime'].' - '.$validated['endTime'],

                // New date-range and time-range fields.
                'start_date' => $startDate,
                'end_date' => $endDate,
                'start_time' => $validated['startTime'],
                'end_time' => $validated['endTime'],

                'other_requirements' => $validated['otherRequrements1'] ?? null,
                'agreed' => true,
                // The dean of the student's department approves first; no dean account = straight to CPDO.
                'status' => Reservation::initialStatusFor($user->department_id, $user->role),
            ]);
        try {
            $submission = DB::transaction(function () use ($user, $validated, $venue, $startDate, $endDate, $signaturePath) {
                if ($venue) {
                    $lockedVenue = Venue::query()->lockForUpdate()->findOrFail($venue->id);

                    if (! $lockedVenue->isReservable()) {
                        return [
                            'reservation' => null,
                            'conflicts' => collect(),
                            'error' => 'That venue is no longer available for reservation.',
                        ];
                    }

                    $conflicts = Reservation::conflictsFor(
                        $lockedVenue->id,
                        $startDate,
                        $endDate,
                        $validated['startTime'],
                        $validated['endTime']
                    );

                    if ($conflicts->isNotEmpty()) {
                        return ['reservation' => null, 'conflicts' => $conflicts, 'error' => null];
                    }
                }

                $reservation = Reservation::create([
                    'user_id' => $user->id,
                    'department_id' => $user->department_id,
                    'mobile_number' => $user->mobile_number,
                    'purpose' => $validated['purpose'],
                    'venue_id' => $venue?->id,
                    'other_venue' => $venue ? null : ($validated['otherVenue'] ?? null),

                    // Keep the existing fields working with older pages.
                    'reserved_date' => $startDate,
                    'time' => $validated['startTime'].' - '.$validated['endTime'],

                    // New date-range and time-range fields.
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'start_time' => $validated['startTime'],
                    'end_time' => $validated['endTime'],

                    'other_requirements' => $validated['otherRequrements1'] ?? null,
                    'agreed' => true,
                    // The dean of the student's department approves first; no dean account = straight to CPDO.
                    'status' => Reservation::initialStatusFor($user->department_id, $user->role),
                ]);

                $reservation->equipment()->sync($this->equipmentRows($validated));

                if ($signaturePath) {
                    $reservation->signatures()->create([
                        'role' => SignatureRole::Applicant->value,
                        'path' => $signaturePath,
                    ]);
                }

                return ['reservation' => $reservation, 'conflicts' => collect(), 'error' => null];
            }, 3);
        } catch (\Throwable $exception) {
            $this->deleteApplicantSignature($signaturePath, $signatureDisk);

            throw $exception;
        }

        if ($submission['error'] !== null) {
            $this->deleteApplicantSignature($signaturePath, $signatureDisk);

            return back()->withInput()->withErrors(['venue_id' => $submission['error']]);
        }

        if ($submission['conflicts']->isNotEmpty()) {
            $this->deleteApplicantSignature($signaturePath, $signatureDisk);

            return back()->withInput()->with('conflicts', $this->conflictDetails($submission['conflicts'], $venue));
        }

        $reservation = $submission['reservation'];

        if ($reservation->isAwaitingDean()) {
            ReservationAlerts::deans($reservation, 'New request to review', ReservationAlerts::requestSummary($reservation));
            $success = 'Reservation submitted! It goes to your department dean first, then to CPDO once the dean approves.';
        } else {
            ReservationAlerts::cpdo('New reservation request', ReservationAlerts::requestSummary($reservation));
            $success = 'Reservation submitted successfully!';
        }

        // CPDO's rule is that a reservation is finalized two weeks before the event. A late request is still accepted, with a warning.
        if (Carbon::parse($startDate)->lt($this->earliestDate())) {
            $success .= ' Note: it was submitted less than two (2) weeks before the event, so there is a high risk that it will be declined.';
        }

        return redirect()
            ->route('reservations.index')
            ->with('success', $success);
    }

    private function timeRange(Reservation $reservation): string
    {
        if ($reservation->start_time && $reservation->end_time) {
            return Carbon::createFromFormat('H:i', substr((string) $reservation->start_time, 0, 5))->format('g:i A')
                .' - '.Carbon::createFromFormat('H:i', substr((string) $reservation->end_time, 0, 5))->format('g:i A');
        }

        return (string) $reservation->time;
    }

    /** @return array<int, array{id: int, venue: string, when: string, purpose: string}> */
    private function conflictDetails(Collection $conflicts, Venue $venue): array
    {
        return $conflicts->map(fn (Reservation $other) => [
            'id' => $other->id,
            'venue' => $venue->name,
            'when' => $other->dateText().', '.$this->timeRange($other),
            'purpose' => $other->purpose,
        ])->all();
    }

    private function deleteApplicantSignature(?string $signaturePath, string $signatureDisk): void
    {
        if (! $signaturePath) {
            return;
        }

        try {
            if (Storage::disk($signatureDisk)->exists($signaturePath)
                && ! Storage::disk($signatureDisk)->delete($signaturePath)) {
                report(new RuntimeException('An unused applicant signature could not be removed.'));
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The student said "yes" to talking with whoever already has the venue.
     * Only reservations that were just shown as conflicts can be asked about, and the other
     * student is told who asked (the form warns that contact details are shared in this case).
     */
    public function contact(Request $request)
    {
        $back = 'reservations.create';

        $data = $request->validate(['reservation_id' => 'required|integer']);

        $conflict = collect(session('conflicts', []))->firstWhere('id', (int) $data['reservation_id']);

        if (! $conflict) {
            return redirect()->route($back)
                ->with('error', 'That booking can no longer be contacted from here. Please submit your request again.');
        }

        $other = Reservation::with('user')->findOrFail($conflict['id']);
        $me = $request->user();

        $whoAmI = $me->name.' ('.$me->email.')';

        $other->notifyApplicant(
            'Someone would like to talk about '.$conflict['venue'],
            $whoAmI.' tried to reserve '.$conflict['venue'].' for the same date and time as your reservation #'
                .$other->id.' ("'.$other->purpose.'") and asked to talk with you about the booking.',
        );

        $info = session('contact_info', []);
        $info[$other->id] = [
            'name' => $other->applicantName(),
            'email' => $other->applicantEmail(),
            'local' => $other->mobile_number,
        ];

        // Keep the form answers and the conflict panel for the next page load.
        $request->session()->reflash();
        $request->session()->flash('contact_info', $info);

        return redirect()->route($back);
    }

    /** Student cancels their own reservation (CPDO rule: at least three days before the date). */
    public function cancel(Request $request, Reservation $reservation)
    {
        abort_unless($reservation->user_id === $request->user()->id, 403);

        if (! $reservation->canBeCancelledByOwner()) {
            $message = in_array($reservation->status, Reservation::OPEN_STATUSES, true)
                ? 'Cancellations must reach CPDO at least '.config('reservation.cancellation_notice_days')
                    .' days before the reserved date. Please contact the CPDO office directly.'
                : 'This reservation can no longer be cancelled.';

            return redirect()->route('reservations.index')->with('error', $message);
        }

        $wasAwaitingDean = $reservation->isAwaitingDean();

        $reservation->update([
            'status' => 'cancelled',
            'cancelled_by' => 'student',
            'cancellation_reason' => $request->input('reason'),
        ]);

        $cancelledText = $reservation->applicantName().' cancelled reservation #'.$reservation->id.' ('.$reservation->venueName().', '.$reservation->dateText().').';

        if ($wasAwaitingDean) {
            ReservationAlerts::deans($reservation, 'Reservation cancelled by the student', $cancelledText);
        } else {
            ReservationAlerts::cpdo('Reservation cancelled by the student', $cancelledText);
        }

        return redirect()->route('reservations.index')->with('success', 'Your reservation was cancelled.');
    }

    /** Equipment ticked or filled in on the form, as [equipment_id => pivot values]. */
    private function equipmentRows(array $validated): array
    {
        $ids = Equipment::pluck('id', 'slug');
        $rows = [];

        foreach (['sound-system' => 'soundSystem', 'microphone' => 'microphone', 'led-video-wall' => 'videoWall'] as $slug => $field) {
            if (filled($validated[$field] ?? null)) {
                $rows[$ids[$slug]] = ['details' => $validated[$field]];
            }
        }

        foreach (['flags' => 'flags', 'podium' => 'podium', 'platform' => 'platform', 'removal-of-rings' => 'removalOfRings'] as $slug => $field) {
            if (isset($validated[$field])) {
                $rows[$ids[$slug]] = [];
            }
        }

        foreach (['tables' => 'tables', 'chairs' => 'chairs'] as $slug => $field) {
            if ((int) ($validated[$field] ?? 0) > 0) {
                $rows[$ids[$slug]] = ['quantity' => (int) $validated[$field]];
            }
        }

        return $rows;
    }

    public function print(Reservation $reservation, ReservationFormPdf $formPdf)
    {
        $user = Auth::user();
        $isOwner = $user->id === $reservation->user_id;
        $isCpdo = $user->role === 'cpdo_admin';
        // A dean may view the form of any request from their own department.
        $isDeptDean = $user->role === 'dean'
            && $user->department_id !== null
            && $user->department_id === $reservation->department_id;

        if (! $isOwner && ! $isCpdo && ! $isDeptDean) {
            abort(403);
        }

        return response($formPdf->generate($reservation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="reservation-form-'.$reservation->id.'.pdf"',
        ]);
    }
}
