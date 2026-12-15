<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\WalkInDeskSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Concerns\PicksEventDates;
use Tests\TestCase;

class DeanApprovalTest extends TestCase
{
    use PicksEventDates;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['reservation.ub_email_domains' => ['ubaguio.edu']]);
    }

    private function dean(Department $department, ?string $email = null): User
    {
        $email ??= 'dean'.$department->id.'@e.ubaguio.edu';

        return User::factory()->create(['role' => 'dean', 'department_id' => $department->id, 'email' => $email, 'name' => 'Dean '.$department->id]);
    }

    private function student(Department $department): User
    {
        return User::factory()->create([
            'role' => 'student',
            'department_id' => $department->id,
            'mobile_number' => '09171234567',
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'cpdo_admin']);
    }

    private function submit(User $student, array $override = [])
    {
        Storage::fake('local');

        return $this->actingAs($student)->post(route('reservations.store'), array_merge([
            'purpose' => 'Org event',
            'venue_id' => Venue::factory()->create()->id,
            'reservationType' => 'single',
            'reservedDate' => $this->eventDate(),
            'startTime' => '09:00',
            'endTime' => '10:00',
            'agreed' => '1',
            'applicant_signature' => UploadedFile::fake()->image('sig.png'),
        ], $override));
    }

    private function awaiting(User $student, ?Venue $venue = null): Reservation
    {
        $date = $this->eventDate();

        return Reservation::create([
            'user_id' => $student->id, 'department_id' => $student->department_id, 'mobile_number' => '0917',
            'purpose' => 'Event', 'venue_id' => ($venue ?? Venue::factory()->create())->id,
            'reserved_date' => $date, 'time' => '09:00 - 11:00',
            'start_date' => $date, 'end_date' => $date, 'start_time' => '09:00', 'end_time' => '11:00',
            'agreed' => true, 'status' => 'awaiting_dean',
        ]);
    }

    public function test_request_waits_for_the_dean_of_the_students_department(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $cpdo = $this->admin();

        $this->submit($this->student($department))->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->assertSame('awaiting_dean', $reservation->status);
        $this->assertSame(1, $dean->notifications()->count());
        $this->assertSame(0, $cpdo->notifications()->count()); // CPDO is only told after the dean approves
    }

    public function test_a_department_without_a_dean_goes_straight_to_cpdo(): void
    {
        $cpdo = $this->admin();

        $this->submit($this->student(Department::factory()->create()));

        $this->assertSame('pending', Reservation::firstOrFail()->status);
        $this->assertSame(1, $cpdo->notifications()->count());
    }

    public function test_a_dean_of_another_department_does_not_get_the_request(): void
    {
        $other = $this->dean(Department::factory()->create(), 'other@e.ubaguio.edu');

        $this->submit($this->student(Department::factory()->create()));

        $this->assertSame('pending', Reservation::firstOrFail()->status);
        $this->assertSame(0, $other->notifications()->count());
    }

    public function test_dean_approval_sends_the_request_to_cpdo_and_tells_the_student(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $student = $this->student($department);
        $cpdo = $this->admin();
        $reservation = $this->awaiting($student);

        $this->actingAs($dean)->patch(route('dean.reservations.approve', $reservation))
            ->assertRedirect(route('dean.reservations.index'))->assertSessionHas('success');

        $reservation->refresh();
        $this->assertSame('pending', $reservation->status);
        $this->assertSame($dean->id, $reservation->dean_reviewed_by);
        $this->assertNotNull($reservation->dean_reviewed_at);
        $this->assertSame(1, $student->notifications()->count());
        $this->assertSame(1, $cpdo->notifications()->count());
    }

    public function test_dean_rejection_needs_a_reason_and_ends_the_request(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $student = $this->student($department);
        $cpdo = $this->admin();
        $reservation = $this->awaiting($student);

        $this->actingAs($dean)->patch(route('dean.reservations.reject', $reservation))
            ->assertSessionHasErrors('rejection_reason');
        $this->assertSame('awaiting_dean', $reservation->fresh()->status);

        $this->actingAs($dean)->patch(route('dean.reservations.reject', $reservation), ['rejection_reason' => 'Clashes with exams'])
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertSame('rejected', $reservation->status);
        $this->assertSame('Clashes with exams', $reservation->rejection_reason);
        $this->assertSame($dean->id, $reservation->dean_reviewed_by);
        $this->assertStringContainsString('Clashes with exams', $student->notifications()->first()->data['message']);
        $this->assertSame(0, $cpdo->notifications()->count());
    }

    public function test_only_the_students_own_dean_can_decide(): void
    {
        $department = Department::factory()->create();
        $reservation = $this->awaiting($this->student($department));
        $otherDean = $this->dean(Department::factory()->create(), 'other@e.ubaguio.edu');

        $this->actingAs($otherDean)->patch(route('dean.reservations.approve', $reservation))->assertForbidden();
        $this->actingAs($this->student($department))->patch(route('dean.reservations.approve', $reservation))->assertForbidden();
        $this->actingAs($this->admin())->patch(route('dean.reservations.approve', $reservation))->assertForbidden();

        $this->assertSame('awaiting_dean', $reservation->fresh()->status);
    }

    public function test_a_dean_cannot_decide_twice(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $reservation = $this->awaiting($this->student($department));

        $this->actingAs($dean)->patch(route('dean.reservations.approve', $reservation));
        $this->actingAs($dean)->patch(route('dean.reservations.reject', $reservation), ['rejection_reason' => 'Changed my mind'])
            ->assertStatus(409);

        $this->assertSame('pending', $reservation->fresh()->status);
    }

    public function test_dean_only_sees_their_own_departments_requests(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $mine = $this->awaiting($this->student($department));
        $this->awaiting($this->student(Department::factory()->create()));

        $page = $this->actingAs($dean)->get(route('dean.reservations.index'))->assertOk();

        $this->assertSame([$mine->id], $page->viewData('reservations')->pluck('id')->all());
    }

    public function test_cpdo_cannot_decide_before_the_dean(): void
    {
        $reservation = $this->awaiting($this->student(Department::factory()->create()));

        $this->actingAs($this->admin())->patch(route('admin.reservations.updateStatus', [$reservation, 'approved']))
            ->assertSessionHas('error');

        $this->assertSame('awaiting_dean', $reservation->fresh()->status);

        $this->actingAs($this->admin())->get(route('admin.reservations.index'))
            ->assertOk()->assertSee('Waiting for dean');
    }

    public function test_a_request_waiting_for_the_dean_still_holds_the_venue(): void
    {
        $department = Department::factory()->create();
        $venue = Venue::factory()->create();
        $existing = $this->awaiting($this->student($department), $venue);

        $conflicts = Reservation::conflictsFor($venue->id, $this->eventDate(), $this->eventDate(), '09:30', '10:30');

        $this->assertSame([$existing->id], $conflicts->pluck('id')->all());
    }

    public function test_student_can_cancel_while_waiting_and_the_dean_is_told(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $cpdo = $this->admin();
        $student = $this->student($department);
        $reservation = $this->awaiting($student);

        $this->actingAs($student)->patch(route('reservations.cancel', $reservation))->assertSessionHas('success');

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame(1, $dean->notifications()->count());
        $this->assertSame(0, $cpdo->notifications()->count());
    }

    public function test_deans_have_their_own_sign_in_page_and_dashboard(): void
    {
        $this->get('/')->assertOk()->assertSee('Dean sign in');
        $this->get(route('dean.login'))->assertOk()->assertSee('Sign in with your UB account');

        $dean = $this->dean(Department::factory()->create());
        $this->actingAs($dean)->get(route('dashboard'))->assertRedirect(route('dean.reservations.index'));
        $this->actingAs($dean)->get(route('reservations.index'))->assertOk(); // deans can also make reservations of their own
        $this->actingAs($dean)->get(route('admin.reservations.index'))->assertForbidden();
    }

    private function fakeGoogleUser(string $email): void
    {
        $googleUser = new SocialiteUser();
        $googleUser->map(['id' => '123', 'name' => 'Some Dean', 'email' => $email]);
        $googleUser->user = ['email_verified' => true];
        $googleUser->token = 'token';

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        Http::fake();
    }

    public function test_a_registered_dean_can_sign_in_with_google_from_the_dean_page(): void
    {
        $dean = $this->dean(Department::factory()->create(), 'dean@e.ubaguio.edu');
        $this->fakeGoogleUser('dean@e.ubaguio.edu');

        $this->withSession(['login_portal' => 'dean'])
            ->get(route('google.callback'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($dean);
    }

    public function test_an_unregistered_email_cannot_sign_in_as_dean(): void
    {
        $this->fakeGoogleUser('someone@e.ubaguio.edu');

        $this->withSession(['login_portal' => 'dean'])
            ->get(route('google.callback'))->assertRedirect(route('dean.login'))->assertSessionHas('login_error');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'someone@e.ubaguio.edu']);
    }

    public function test_a_student_cannot_become_a_dean_by_using_the_dean_page(): void
    {
        $student = $this->student(Department::factory()->create());
        $student->update(['email' => 'student@s.ubaguio.edu']);
        $this->fakeGoogleUser($student->email);

        $this->withSession(['login_portal' => 'dean'])
            ->get(route('google.callback'))->assertRedirect(route('dean.login'));

        $this->assertGuest();
    }

    public function test_a_dean_using_the_student_login_is_sent_to_the_dean_page(): void
    {
        $this->dean(Department::factory()->create(), 'dean@e.ubaguio.edu');
        $this->fakeGoogleUser('dean@e.ubaguio.edu');

        $this->get(route('google.callback'))->assertRedirect(route('dean.login'))->assertSessionHas('login_error');

        $this->assertGuest();
    }

    public function test_cpdo_can_add_a_dean_for_a_department(): void
    {
        $department = Department::factory()->create(['is_listed' => true]);

        $this->actingAs($this->admin())->post(route('admin.deans.store'), [
            'name' => 'Dr. Reyes', 'email' => 'Reyes@e.ubaguio.edu', 'department_id' => $department->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.deans.index'));

        $this->assertDatabaseHas('users', ['email' => 'reyes@e.ubaguio.edu', 'role' => 'dean', 'department_id' => $department->id]);

        $this->actingAs($this->admin())->get(route('admin.deans.index'))->assertOk()->assertSee('Dr. Reyes');
    }

    public function test_a_student_or_staff_email_cannot_be_turned_into_a_dean(): void
    {
        $department = Department::factory()->create(['is_listed' => true]);
        $student = $this->student($department);

        $this->actingAs($this->admin())->post(route('admin.deans.store'), [
            'name' => 'X', 'email' => $student->email, 'department_id' => $department->id,
        ])->assertSessionHasErrors('email');

        $this->assertSame('student', $student->fresh()->role);
    }

    public function test_only_cpdo_can_manage_deans(): void
    {
        $department = Department::factory()->create(['is_listed' => true]);

        $this->actingAs($this->student($department))->get(route('admin.deans.index'))->assertForbidden();
        $this->actingAs($this->dean($department))->post(route('admin.deans.store'), [
            'name' => 'X', 'email' => 'x@e.ubaguio.edu', 'department_id' => $department->id,
        ])->assertForbidden();
    }

    public function test_removing_the_last_dean_sends_waiting_requests_to_cpdo(): void
    {
        $department = Department::factory()->create(['is_listed' => true]);
        $dean = $this->dean($department);
        $cpdo = $this->admin();
        $reservation = $this->awaiting($this->student($department));

        $this->actingAs($cpdo)->delete(route('admin.deans.destroy', $dean))->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $dean->id]);
        $this->assertSame('pending', $reservation->fresh()->status);
        $this->assertSame(1, $cpdo->notifications()->count());
    }

    public function test_removing_one_of_two_deans_keeps_requests_with_the_dean(): void
    {
        $department = Department::factory()->create(['is_listed' => true]);
        $first = $this->dean($department, 'one@e.ubaguio.edu');
        $this->dean($department, 'two@e.ubaguio.edu');
        $reservation = $this->awaiting($this->student($department));

        $this->actingAs($this->admin())->delete(route('admin.deans.destroy', $first));

        $this->assertSame('awaiting_dean', $reservation->fresh()->status);
    }

    public function test_a_dean_can_reserve_and_it_goes_straight_to_cpdo(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);
        $dean->update(['mobile_number' => '09170000000']);
        $cpdo = $this->admin();

        $this->actingAs($dean)->get(route('reservations.create'))->assertOk();
        $this->submit($dean)->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->assertSame('pending', $reservation->status); // not awaiting_dean: nobody above the dean
        $this->assertSame($dean->id, $reservation->user_id);
        $this->assertSame(0, $dean->notifications()->count()); // the dean is not asked to approve their own request
        $this->assertSame(1, $cpdo->notifications()->count());
        $this->actingAs($dean)->get(route('reservations.index'))->assertOk();
    }

    public function test_a_dean_can_save_a_mobile_number_but_not_change_department(): void
    {
        $department = Department::factory()->create();
        $dean = $this->dean($department);

        $this->actingAs($dean)->patch(route('profile.update'), ['mobile_number' => '09171112222'])->assertSessionHasNoErrors();
        $this->assertSame('09171112222', $dean->fresh()->mobile_number);

        $this->actingAs($dean)->patch(route('profile.update'), ['department' => 'Others', 'department_other' => 'X'])->assertSessionHasErrors('department');
        $this->assertSame($department->id, $dean->fresh()->department_id);
    }

    public function test_a_dean_can_view_the_calendar_but_not_change_it(): void
    {
        $dean = $this->dean(Department::factory()->create());

        $this->actingAs($dean)->get(route('dean.calendar'))
            ->assertOk()
            ->assertDontSee('Add activity')
            ->assertDontSee('entryDialog');

        $this->actingAs($dean)->get(route('admin.calendar'))->assertForbidden();
        $this->actingAs($dean)->post(route('admin.calendar.entries.store'), ['activity' => 'x', 'start_date' => now()->toDateString()])->assertForbidden();
        $this->actingAs($this->student(Department::factory()->create()))->get(route('dean.calendar'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.calendar'))->assertOk()->assertSee('Add activity');
    }

    public function test_a_dean_can_open_the_pdf_form_of_their_own_department_only(): void
    {
        $mine = Department::factory()->create();
        $other = Department::factory()->create();
        $dean = $this->dean($mine);

        $this->submit($this->student($mine));
        $reservation = Reservation::firstOrFail();

        $this->actingAs($dean)->get(route('reservations.print', $reservation))->assertOk();
        $this->actingAs($this->dean($other))->get(route('reservations.print', $reservation))->assertForbidden();
    }

    public function test_walk_in_desk_account_reserves_for_a_walk_in_and_it_goes_straight_to_cpdo(): void
    {
        $desk = User::factory()->create(['role' => 'walk_in', 'department_id' => null, 'mobile_number' => null]);
        $cpdo = $this->admin();

        $this->actingAs($desk)->get(route('venues.index'))->assertOk();
        $this->actingAs($desk)->get(route('reservations.create'))->assertOk()->assertSee('Walk-in applicant');

        $this->submit($desk)->assertSessionHasErrors(['applicant_name', 'applicant_mobile', 'applicant_email', 'applicant_department']);
        $this->assertSame(0, Reservation::count());

        $this->submit($desk, ['applicant_name' => 'Juan Dela Cruz', 'applicant_mobile' => '09179998888', 'applicant_email' => 'juan@example.com', 'applicant_department' => 'Department of Health'])
            ->assertSessionHasNoErrors();

        $reservation = Reservation::firstOrFail();
        $this->assertSame('pending', $reservation->status);
        $this->assertSame('Juan Dela Cruz', $reservation->applicantName());
        $this->assertSame('juan@example.com', $reservation->applicantEmail());
        $this->assertSame('09179998888', $reservation->mobile_number);
        $this->assertNull($reservation->department_id);
        $this->assertSame('Department of Health', $reservation->departmentName());
        $this->assertSame(1, $cpdo->notifications()->count());

        $this->actingAs($cpdo)->get(route('admin.reservations.index'))->assertOk()->assertSee('Juan Dela Cruz');
        $this->actingAs($desk)->get(route('reservations.print', $reservation))->assertOk();
    }

    public function test_walk_in_desk_cannot_use_staff_or_dean_pages(): void
    {
        $desk = User::factory()->create(['role' => 'walk_in']);

        $this->actingAs($desk)->get(route('admin.reservations.index'))->assertForbidden();
        $this->actingAs($desk)->get(route('dean.reservations.index'))->assertForbidden();
        $this->actingAs($desk)->get(route('dashboard'))->assertRedirect(route('venues.index'));
    }

    public function test_walk_in_desk_account_signs_in_on_the_cpdo_page_with_its_password(): void
    {
        $this->assertSame('walk_in', User::where('email', 'reservations@e.ubaguio.edu')->value('role'));
        config(['services.walk_in_desk.password' => 'Configured-Walkin-Password-123']);
        app(WalkInDeskSeeder::class)->run();

        $this->post(route('login'), ['email' => 'reservations@e.ubaguio.edu', 'password' => 'Configured-Walkin-Password-123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $this->get(route('dashboard'))->assertRedirect(route('venues.index'));
    }

    public function test_cpdo_list_hides_reservation_ids_and_searches_by_name_department_and_reason(): void
    {
        $department = Department::factory()->create(['name' => 'College of Nursing']);
        $student = $this->student($department);
        $student->update(['name' => 'Maria Santos']);
        $this->submit($student, ['purpose' => 'Blood donation drive']);
        $reservation = Reservation::firstOrFail();
        $cpdo = $this->admin();

        $page = $this->actingAs($cpdo)->get(route('admin.reservations.index'));
        $page->assertOk()->assertDontSee('Reservation #'.$reservation->id);

        foreach (['Maria Santos', 'College of Nursing', 'Blood donation'] as $term) {
            $this->actingAs($cpdo)->get(route('admin.reservations.index', ['q' => $term]))->assertSee('Blood donation drive');
        }

        // The old "search by number" no longer matches anything.
        $this->actingAs($cpdo)->get(route('admin.reservations.index', ['q' => (string) $reservation->id]))->assertDontSee('Blood donation drive');
    }

    public function test_the_calendar_shows_the_department_a_walk_in_typed(): void
    {
        $desk = User::factory()->create(['role' => 'walk_in']);
        $this->submit($desk, ['applicant_name' => 'Ana Cruz', 'applicant_mobile' => '09170000001', 'applicant_email' => 'ana@example.com', 'applicant_department' => 'Department of Health']);
        $reservation = Reservation::firstOrFail();
        $reservation->update(['status' => 'approved']);

        $this->assertSame('Department of Health', $reservation->fresh()->departmentName());
        $this->actingAs($this->admin())->get(route('admin.calendar', ['month' => $reservation->start_date->format('Y-m')]))->assertOk()->assertSee('Department of Health');
    }
}
