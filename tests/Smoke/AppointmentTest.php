<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentCallback;
use Workdo\Appointment\Models\Question;
use Workdo\Appointment\Models\Schedule;

/** Appointment 5.2: public pages show no secrets, and one company cannot touch another company's bookings. */
class AppointmentTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    private User $company;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(self::COMPANY);
        $this->other = User::findOrFail(self::OTHER_COMPANY);
        foreach (['Appointment Booked', 'Appointment Callback', 'Appointment Status Update', 'Appointment Callback Status Update'] as $mail) {
            setSetting($mail, 'off', self::COMPANY);
            setSetting($mail, 'off', self::OTHER_COMPANY);
        }
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function form(int $companyId = self::COMPANY, array $extra = []): Appointment
    {
        return Appointment::create($extra + ['appointment_name' => 'Smoke form', 'appointment_type' => '0', 'week_day' => ['monday'], 'duration' => 60,
            'phone_enabled' => 0, 'question_ids' => [], 'enabled' => 1, 'creator_id' => $companyId, 'created_by' => $companyId]);
    }

    private function booking(Appointment $form, string $status = 'pending'): Schedule
    {
        return Schedule::create(['unique_id' => 'SCH-' . strtoupper(uniqid()), 'name' => 'Visitor', 'email' => 'visitor@example.test',
            'date' => now()->addDays(3)->toDateString(), 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'appointment_id' => $form->id,
            'questions' => '{}', 'status' => $status, 'creator_id' => $form->created_by, 'created_by' => $form->created_by]);
    }

    private function makeCallback(Schedule $booking): AppointmentCallback
    {
        return AppointmentCallback::create(['schedule_id' => $booking->id, 'unique_code' => $booking->unique_id, 'appointment_id' => $booking->appointment_id,
            'reason' => 'x', 'date' => now()->addDays(4)->toDateString(), 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'status' => 'pending',
            'creator_id' => $booking->created_by, 'created_by' => $booking->created_by]);
    }

    public function test_public_pages_open_and_show_no_secrets(): void
    {
        foreach (['ai_api_key', 'ai_agent_api_key', 'email_password', 'stripe_secret'] as $key) {
            setSetting($key, 'TOP-SECRET-VALUE', self::COMPANY);
        }
        $form = $this->form();
        $booking = $this->booking($form);
        $slug = $this->company->slug;

        foreach ([
            route('appointment.public.search', $slug),
            route('appointment.public.book', [$slug, $form->getEncryptedId()]),
            route('appointment.public.success', [$slug, $booking->unique_id]),
            route('appointment.public.details', [$slug, $booking->unique_id]),
            route('appointment.public.faq', $slug),
            route('appointment.public.privacy-policy', $slug),
            route('appointment.public.terms-conditions', $slug),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee('TOP-SECRET-VALUE')->assertDontSee('api_key');
        }

        $this->withHeader('X-Inertia', 'true')->withHeader('X-Frontend-Language', '../../etc')->get(route('appointment.public.faq', $slug));
        $this->assertSame('en', app()->getLocale());
        $this->flushHeaders()->getJson(route('appointment.public.booked-slots', [$slug, $form->getEncryptedId(), 'bad']))->assertOk();
    }

    public function test_a_form_of_another_company_cannot_be_booked_under_this_companys_link(): void
    {
        $form = $this->form(self::OTHER_COMPANY);
        $this->post(route('appointment.public.store', [$this->company->slug, $form->getEncryptedId()]), ['name' => 'x', 'email' => 'x@example.test',
            'date' => now()->addDay()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00'])->assertNotFound();

        $closed = $this->form(self::COMPANY, ['enabled' => 0]);
        $this->post(route('appointment.public.store', [$this->company->slug, $closed->getEncryptedId()]), ['name' => 'x', 'email' => 'x@example.test',
            'date' => now()->addDay()->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00'])->assertSessionHasErrors('start_time');
        $this->assertSame(0, Schedule::whereIn('appointment_id', [$form->id, $closed->id])->count());
    }

    public function test_callback_rules_and_cancel_needs_the_booking_number(): void
    {
        $form = $this->form();
        $booking = $this->booking($form);
        $slug = $this->company->slug;
        $ask = fn (string $start, string $end) => $this->post(route('appointment.public.callback', [$slug, $booking->unique_id]), [
            'date' => now()->addDays(4)->toDateString(), 'start_time' => $start, 'end_time' => $end, 'reason' => 'call me']);

        $ask('10:00', '11:00')->assertSessionHas('error');
        $booking->update(['status' => 'complete']);
        $taken = $this->booking($form);
        $taken->update(['date' => now()->addDays(4)->toDateString()]);
        $ask('10:30', '11:30')->assertSessionHasErrors('start_time');
        $ask('12:00', '13:00')->assertSessionHas('success');
        $ask('14:00', '15:00')->assertSessionHas('error');
        $callback = AppointmentCallback::where('schedule_id', $booking->id)->sole();

        $this->post(route('appointment.public.cancel-callback', [$slug, 'SCH-WRONG', $callback->id]), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertSame('pending', $callback->fresh()->status);
        $this->post(route('appointment.public.cancel-callback', [$slug, $booking->unique_id, $callback->id]), ['reason' => 'x'])->assertSessionHas('success');
        $this->assertSame('cancel', $callback->fresh()->status);
        $this->assertSame('x', $callback->fresh()->cancel_description);
    }

    public function test_company_screens_open_and_bad_sorting_does_not_crash(): void
    {
        $this->signIn($this->company);
        $form = $this->form();
        $this->makeCallback($this->booking($form));

        foreach (['appointment.index', 'appointment.calendar.index', 'appointment.appointments.active-forms', 'appointment.appointments.index',
            'appointment.appointments.create', 'appointment.questions.index', 'appointment.schedules.index', 'appointment.callbacks.index',
            'appointment.settings.hours', 'appointment.settings.index', 'appointment.settings.faq', 'appointment.settings.privacy', 'appointment.settings.terms'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('appointment.appointments.edit', $form->id))->assertOk();
        foreach (['questions', 'schedules', 'callbacks', 'appointments'] as $list) {
            $this->get(route("appointment.{$list}.index", ['sort' => 'schedule.name', 'direction' => 'sideways']))->assertOk();
            $this->get(route("appointment.{$list}.index", ['sort' => 'created_at', 'direction' => 'desc']))->assertOk();
        }
    }

    public function test_approve_accepts_only_staff_of_this_company(): void
    {
        $this->signIn($this->company);
        $booking = $this->booking($this->form());
        $foreign = User::where('created_by', self::OTHER_COMPANY)->value('id') ?? self::OTHER_COMPANY;

        $this->post(route('appointment.schedules.approve', $booking->id), ['user_id' => $foreign])->assertSessionHasErrors('user_id');
        $this->assertSame('pending', $booking->fresh()->status);

        $this->post(route('appointment.schedules.approve', $booking->id), [])->assertSessionHas('success');
        $this->assertSame('approved', $booking->fresh()->status);
        $this->post(route('appointment.schedules.complete', $booking->id))->assertSessionHas('success');
        $this->assertSame('complete', $booking->fresh()->status);
    }

    public function test_another_companys_records_are_out_of_reach(): void
    {
        $form = $this->form(self::OTHER_COMPANY);
        $booking = $this->booking($form);
        $callback = $this->makeCallback($booking);
        $question = Question::create(['question_name' => 'FOREIGN-QUESTION', 'question_type' => '2', 'available_answers' => '[]', 'required_answer' => 0,
            'enabled' => 1, 'creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY]);
        $this->signIn($this->company);

        $this->put(route('appointment.appointments.update', $form->id), ['appointment_name' => 'hacked', 'appointment_type' => '0', 'week_day' => ['monday'], 'duration' => 30])->assertNotFound();
        $this->delete(route('appointment.appointments.destroy', $form->id))->assertNotFound();
        $this->delete(route('appointment.schedules.destroy', $booking->id))->assertNotFound();
        $this->post(route('appointment.schedules.approve', $booking->id))->assertNotFound();
        $this->post(route('appointment.callbacks.reject', $callback->id))->assertNotFound();
        $this->patch(route('appointment.questions.toggle', $question->id))->assertNotFound();
        $this->post(route('appointment.appointments.store'), ['appointment_name' => 'x', 'appointment_type' => '0', 'week_day' => ['monday'], 'duration' => 30,
            'question_ids' => [$question->id]])->assertSessionHasErrors('question_ids.0');

        $mine = $this->form(self::COMPANY, ['question_ids' => [$question->id]]);
        Auth::logout();
        $this->get(route('appointment.public.book', [$this->company->slug, $mine->getEncryptedId()]))->assertOk()->assertDontSee('FOREIGN-QUESTION');
        $this->assertSame('pending', $booking->fresh()->status);
    }
}
