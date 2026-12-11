<?php

use App\Enums\Weekday;
use App\Mail\DailyClinicSummary;
use App\Models\Appointment;
use App\Models\ClinicOpeningHour;
use App\Models\ClinicSetting;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\User;
use App\Notifications\AppointmentCancelled;
use App\Notifications\AppointmentStartingSoon;
use App\Notifications\NewContactMessage;
use App\Notifications\NewOnlineBooking;
use App\Notifications\ScheduleConflict;
use App\Services\AppointmentService;
use App\Services\ClinicNotificationService;
use App\Services\DoctorService;
use App\Services\PublicBookingService;
use App\Support\NotificationPreferences;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function dashboardNotificationBookingSetup(): array
{
    $doctor = Doctor::factory()->create(['name' => 'Dr. Notification']);
    $doctor->schedules()->createMany([
        ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '12:00'],
        ['weekday' => 1, 'start_time' => '13:00', 'end_time' => '17:00'],
    ]);
    $service = Service::factory()->create(['name' => 'Consultation', 'duration_minutes' => 30]);
    $service->doctors()->attach($doctor);

    return [$doctor, $service];
}

function dashboardNotificationAppointment(
    Doctor $doctor,
    Service $service,
    string $startsAt = '2026-11-23 09:00:00',
    string $status = 'confirmed',
    string $source = 'phone',
): Appointment {
    $startsAt = Carbon::parse($startsAt, config('app.timezone'));

    return Appointment::query()->create([
        'patient_id' => Patient::factory()->create()->id,
        'doctor_id' => $doctor->id,
        'service_id' => $service->id,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addMinutes(30),
        'status' => $status,
        'source' => $source,
    ]);
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-23 08:00:00', 'Africa/Algiers'));
    Cache::flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('notifies admins and receptionists about online bookings but not doctors', function () {
    Notification::fake();
    Mail::fake();
    $admin = User::factory()->admin()->create();
    $receptionist = User::factory()->receptionist()->create();
    $doctorUser = User::factory()->doctor()->create();
    [$doctor, $service] = dashboardNotificationBookingSetup();

    $appointment = app(PublicBookingService::class)->book([
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '10:00',
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
        'email' => null,
        'note' => 'Do not include this medical note.',
    ]);

    foreach ([$admin, $receptionist] as $recipient) {
        Notification::assertSentTo($recipient, NewOnlineBooking::class, function ($notification, array $channels) use ($appointment, $recipient): bool {
            $data = $notification->toArray($recipient);

            return in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && $data['appointment_id'] === $appointment->id;
        });
    }

    Notification::assertNotSentTo($doctorUser, NewOnlineBooking::class);
    Notification::assertSentOnDemand(NewOnlineBooking::class);
    expect($appointment->status)->toBe('pending');
});

it('honors booking email preferences and avoids a duplicate clinic-address email', function () {
    Notification::fake();
    Mail::fake();
    $admin = User::factory()->admin()->create([
        'email' => 'contact@novadental.dz',
        'notification_preferences' => [NotificationPreferences::ONLINE_BOOKING => true],
    ]);
    $receptionist = User::factory()->receptionist()->create([
        'notification_preferences' => [NotificationPreferences::ONLINE_BOOKING => false],
    ]);
    ClinicSetting::query()->updateOrCreate(
        ['key' => 'email'],
        ['value' => $admin->email],
    );
    [$doctor, $service] = dashboardNotificationBookingSetup();

    $appointment = app(PublicBookingService::class)->book([
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '10:00',
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
        'email' => null,
        'note' => null,
    ]);

    Notification::assertSentTo($admin, NewOnlineBooking::class, fn ($notification, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertSentTo($receptionist, NewOnlineBooking::class, fn ($notification, array $channels): bool => $channels === ['database']);
    Notification::assertSentOnDemandTimes(NewOnlineBooking::class, 0);

    $channels = (new NewOnlineBooking($appointment))->via($admin);
    expect($channels)->toContain('database')
        ->and($channels)->not->toContain('mail');
});

it('persists a distinct database notification for each staff recipient', function () {
    Mail::fake();
    $admin = User::factory()->admin()->create();
    $receptionist = User::factory()->receptionist()->create();
    [$doctor, $service] = dashboardNotificationBookingSetup();

    app(PublicBookingService::class)->book([
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '10:00',
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
        'email' => null,
        'note' => null,
    ]);

    $adminNotification = $admin->notifications()->firstOrFail();
    $receptionistNotification = $receptionist->notifications()->firstOrFail();
    expect($admin->notifications()->count())->toBe(1)
        ->and($receptionist->notifications()->count())->toBe(1)
        ->and($adminNotification->id)->not->toBe($receptionistNotification->id);
});

it('keeps the unread count current and marks one or all notifications as read', function () {
    $user = User::factory()->admin()->create();
    $user->notify(new NewContactMessage('Amel', 'Bonjour'));

    Livewire::actingAs($user)->test('dashboard.top-bar')
        ->assertSet('unreadNotificationsCount', 1)
        ->call('visitNotification', $user->notifications()->first()->id)
        ->assertSet('unreadNotificationsCount', 0);

    $user->notify(new NewContactMessage('Samir', 'Question'));
    $user->notify(new NewContactMessage('Nadia', 'Demande'));

    Livewire::actingAs($user)->test('dashboard.top-bar')
        ->assertSet('unreadNotificationsCount', 2)
        ->call('markAllAsRead')
        ->assertSet('unreadNotificationsCount', 0);

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('sends an upcoming reminder once per appointment', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    [$doctor, $service] = dashboardNotificationBookingSetup();
    $appointment = dashboardNotificationAppointment(
        $doctor,
        $service,
        '2026-11-23 08:20:00',
        'confirmed',
    );

    Artisan::call('clinic:remind-upcoming');
    Artisan::call('clinic:remind-upcoming');

    Notification::assertSentToTimes($admin, AppointmentStartingSoon::class, 1);
    expect($appointment->fresh()->reminded_at)->not->toBeNull();
});

it('does not fail a committed booking when notification delivery throws', function () {
    Notification::fake();
    $notifications = Mockery::mock(ClinicNotificationService::class);
    $notifications->shouldReceive('notifyStaff')->once()->andThrow(new RuntimeException('notification failure'));
    $notifications->shouldReceive('staffEmailAddresses')->once()->andReturn([]);
    app()->instance(ClinicNotificationService::class, $notifications);
    [$doctor, $service] = dashboardNotificationBookingSetup();

    $appointment = app(PublicBookingService::class)->book([
        'doctor_id' => $doctor->id,
        'service_slug' => $service->slug,
        'appointment_date' => '2026-11-23',
        'appointment_time' => '10:00',
        'first_name' => 'Amel',
        'last_name' => 'Bensaid',
        'phone' => '0555123456',
        'email' => null,
        'note' => null,
    ]);

    expect($appointment->exists)->toBeTrue()
        ->and(Appointment::query()->whereKey($appointment->id)->exists())->toBeTrue();
});

it('notifies staff when an appointment becomes cancelled or no-show', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    [$doctor, $service] = dashboardNotificationBookingSetup();
    $appointment = dashboardNotificationAppointment($doctor, $service);

    app(AppointmentService::class)->changeStatus($appointment, 'cancelled', 'Patient requested.');

    Notification::assertSentTo($admin, AppointmentCancelled::class, function ($notification): bool {
        return $notification->appointment->status === 'cancelled';
    });
});

it('notifies staff about future appointments that conflict with changed doctor hours', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    [$doctor, $service] = dashboardNotificationBookingSetup();
    dashboardNotificationAppointment($doctor, $service, '2026-11-23 10:00:00');
    $doctorServiceData = [
        'name' => $doctor->name,
        'specialty' => $doctor->specialty,
        'email' => $doctor->email,
        'phone' => $doctor->phone,
        'years_of_experience' => $doctor->years_of_experience,
        'bio' => $doctor->bio,
        'languages' => $doctor->languages,
        'is_active' => $doctor->is_active,
        'schedules' => [],
    ];

    app(DoctorService::class)->update($doctor, $doctorServiceData);

    Notification::assertSentTo($admin, ScheduleConflict::class, function ($notification) use ($doctor, $admin): bool {
        $data = $notification->toArray($admin);

        return $data['doctor_id'] === $doctor->id
            && $data['conflict_count'] === 1
            && str_contains($data['url'], '/dashboard/appointments');
    });
});

it('only displays the authenticated user’s notifications', function () {
    $owner = User::factory()->admin()->create();
    $other = User::factory()->receptionist()->create();
    $owner->notify(new NewContactMessage('Owner', 'Private notification'));
    $other->notify(new NewContactMessage('Other', 'Other user private notification'));

    Livewire::actingAs($owner)->test('pages::dashboard.notifications')
        ->assertSee('Private notification')
        ->assertDontSee('Other user private notification');
});

it('opens an online booking notification with the appointment list filtered to that appointment', function () {
    [$doctor, $service] = dashboardNotificationBookingSetup();
    $target = dashboardNotificationAppointment($doctor, $service, '2026-11-23 09:00:00');
    $other = dashboardNotificationAppointment($doctor, $service, '2026-11-23 11:00:00');
    $targetPatientName = $target->patient()->first()->full_name;
    $otherPatientName = $other->patient()->first()->full_name;

    Livewire::withQueryParams(['appointment' => (string) $target->id])
        ->test('pages::dashboard.appointement')
        ->assertSee($targetPatientName)
        ->assertDontSee($otherPatientName)
        ->assertSee('Rendez-vous affiché');
});

it('uses the required mail defaults and honors per-user overrides', function () {
    $user = User::factory()->admin()->create();

    expect($user->wantsMail(NotificationPreferences::ONLINE_BOOKING))->toBeTrue()
        ->and($user->wantsMail(NotificationPreferences::SCHEDULE_CONFLICT))->toBeTrue()
        ->and($user->wantsMail(NotificationPreferences::APPOINTMENT_CANCELLED))->toBeFalse()
        ->and($user->wantsMail(NotificationPreferences::CONTACT_MESSAGE))->toBeFalse()
        ->and($user->wantsMail(NotificationPreferences::APPOINTMENT_STARTING_SOON))->toBeFalse()
        ->and($user->wantsMail(NotificationPreferences::DAILY_SUMMARY))->toBeFalse();

    $user->notification_preferences = [
        NotificationPreferences::ONLINE_BOOKING => false,
        NotificationPreferences::APPOINTMENT_CANCELLED => true,
        NotificationPreferences::CONTACT_MESSAGE => true,
    ];
    $user->save();
    Cache::flush();

    expect((new NewContactMessage('Amel', 'Bonjour'))->via($user))->toContain('database', 'mail')
        ->and((new AppointmentStartingSoon(
            dashboardNotificationAppointment(
                Doctor::factory()->create(),
                Service::factory()->create(),
            ),
        ))->via($user))->toBe(['database'])
        ->and($user->wantsMail(NotificationPreferences::APPOINTMENT_CANCELLED))->toBeTrue();
});

it('sends the daily email only when opted in and skips closed or empty days', function () {
    Mail::fake();
    $admin = User::factory()->admin()->create([
        'notification_preferences' => [NotificationPreferences::DAILY_SUMMARY => true],
    ]);
    $receptionist = User::factory()->receptionist()->create();

    Artisan::call('clinic:daily-summary');
    Mail::assertNothingSent();

    ClinicSetting::query()->updateOrCreate(
        ['key' => 'week_starts_on'],
        ['value' => Weekday::sunday->value],
    );
    ClinicOpeningHour::query()->create([
        'weekday' => Weekday::tuesday->value,
        'opens_at' => '09:00',
        'closes_at' => '17:00',
    ]);

    Artisan::call('clinic:daily-summary');
    Mail::assertNothingSent();

    ClinicOpeningHour::query()->delete();
    ClinicOpeningHour::query()->create([
        'weekday' => Weekday::monday->value,
        'opens_at' => '09:00',
        'closes_at' => '17:00',
    ]);

    [$doctor, $service] = dashboardNotificationBookingSetup();
    dashboardNotificationAppointment($doctor, $service, '2026-11-23 09:00:00');
    Cache::flush();
    Artisan::call('clinic:daily-summary');

    Mail::assertSent(DailyClinicSummary::class, fn (DailyClinicSummary $mail): bool => $mail->hasTo($admin->email));
    Mail::assertNotSent(DailyClinicSummary::class, fn (DailyClinicSummary $mail): bool => $mail->hasTo($receptionist->email));
});

it('saves notification email preferences from the existing profile settings', function () {
    $user = User::factory()->admin()->create();

    Livewire::actingAs($user)->test('pages::dashboard.profile')
        ->set('notificationPreferences.'.NotificationPreferences::ONLINE_BOOKING, false)
        ->set('notificationPreferences.'.NotificationPreferences::CONTACT_MESSAGE, true)
        ->set('notificationPreferences.'.NotificationPreferences::DAILY_SUMMARY, true)
        ->call('saveNotificationPreferences')
        ->assertHasNoErrors();

    expect($user->fresh()->wantsMail(NotificationPreferences::ONLINE_BOOKING))->toBeFalse()
        ->and($user->fresh()->wantsMail(NotificationPreferences::CONTACT_MESSAGE))->toBeTrue()
        ->and($user->fresh()->wantsMail(NotificationPreferences::DAILY_SUMMARY))->toBeTrue()
        ->and($user->fresh()->wantsMail(NotificationPreferences::APPOINTMENT_STARTING_SOON))->toBeFalse();
});
