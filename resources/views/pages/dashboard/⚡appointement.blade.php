<?php

use App\Enums\Weekday;
use App\Exceptions\SlotUnavailableException;
use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\CatalogService;
use App\Services\ClinicHours;
use App\Services\DoctorService;
use App\Services\PatientService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $doctorFilter = '';

    public string $sourceFilter = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public string $activeRange = '';

    #[Url(as: 'appointment', except: '')]
    public string $appointmentFilter = '';

    public ?int $editingId = null;

    #[Locked]
    public bool $formReady = false;

    public ?int $patientId = null;

    public string $patientSearch = '';

    public string $serviceId = '';

    public string $doctorId = '';

    public string $appointmentDate = '';

    public string $appointmentTime = '';

    public bool $editingOutsideSchedule = false;

    public string $source = 'phone';

    public string $notes = '';

    public string $cancellationReason = '';

    public string $notification = '';

    #[Computed]
    public function paginatedAppointments(): LengthAwarePaginator
    {
        return app(AppointmentService::class)->paginate([
            'search' => $this->search,
            'status' => $this->statusFilter,
<<<<<<< HEAD
            'doctor_id' => $this->doctorFilter,
            'source' => $this->sourceFilter,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
=======
            'this_week' => $this->thisWeek,
            'appointment_id' => $this->appointmentFilter,
>>>>>>> db
            'per_page' => 5,
        ]);
    }

    #[Computed]
    public function filterDateRange(): array
    {
        return app(AppointmentService::class)->normalizedDateRange($this->dateFrom, $this->dateTo);
    }

    #[Computed]
    public function clinicOpenDays(): array
    {
        return app(ClinicHours::class)->openDays();
    }

    #[Computed]
    public function closedWeekdaysInRange(): array
    {
        if ($this->dateFrom === '' && $this->dateTo === '') {
            return [];
        }

        $dateRange = $this->filterDateRange;
        if ($dateRange['from'] === null || $dateRange['to'] === null) {
            $weekdays = Weekday::cases();
        } else {
            $date = $dateRange['from']->copy()->startOfDay();
            $lastDate = $dateRange['to']->copy()->startOfDay();
            $weekdays = [];
            $seen = [];

            while ($date->lessThanOrEqualTo($lastDate) && count($seen) < count(Weekday::cases())) {
                $weekday = Weekday::from($date->dayOfWeek);
                $seen[$weekday->value] = $weekday;
                $date->addDay();
            }

            $weekdays = array_values($seen);
        }

        return array_values(array_map(
            static fn (Weekday $weekday): string => $weekday->shortLabel(),
            array_filter(
                $weekdays,
                fn (Weekday $weekday): bool => ! $this->clinicOpenDays[$weekday->value],
            ),
        ));
    }

    #[Computed]
    public function doctorFilterOptions()
    {
        return app(DoctorService::class)->optionsForSelect();
    }

    public function setRange(string $range): void
    {
        $today = Carbon::now(config('app.timezone'))->startOfDay();

        if ($range === 'today') {
            $from = $today;
            $to = $today->copy();
        } elseif ($range === 'tomorrow') {
            $from = $today->copy()->addDay();
            $to = $from->copy();
        } elseif ($range === 'week') {
            $from = $today->copy()->startOfWeek(app(ClinicHours::class)->weekStartsOn()->value);
            $to = $from->copy()->addDays(6);
        } else {
            throw new InvalidArgumentException('Unsupported appointment date range.');
        }

        $this->dateFrom = $from->toDateString();
        $this->dateTo = $to->toDateString();
        $this->activeRange = $range;
        $this->resetPage();
    }

<<<<<<< HEAD
    public function clearDateRange(): void
    {
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->activeRange = '';
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->normalizeDateInputs();
        $this->activeRange = '';
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->normalizeDateInputs();
        $this->activeRange = '';
        $this->resetPage();
    }

    private function normalizeDateInputs(): void
    {
        if ($this->dateFrom === '' || $this->dateTo === '') {
            return;
        }

        $dateRange = app(AppointmentService::class)->normalizedDateRange($this->dateFrom, $this->dateTo);
        $this->dateFrom = $dateRange['from']->toDateString();
        $this->dateTo = $dateRange['to']->toDateString();
    }

=======
    public function updatedAppointmentFilter(): void
    {
        $this->resetPage();
    }

>>>>>>> db
    #[Computed]
    public function serviceOptions(): array
    {
        return app(CatalogService::class)->optionsForSelect();
    }

    #[Computed]
    public function doctorOptions()
    {
        return app(DoctorService::class)->optionsForSelect($this->serviceId !== '' ? (int) $this->serviceId : null);
    }

    #[Computed]
    public function availableSlots(): array
    {
        
        if ($this->doctorId === '' || $this->serviceId === '' || $this->appointmentDate === '') {
            return [];
        }

        $doctor = Doctor::query()->active()->with('schedules')->find((int) $this->doctorId);
        $service = Service::query()->active()->find((int) $this->serviceId);

        if ($doctor === null || $service === null) {
            return [];
        }

        
        return app(AvailabilityService::class)->getAvailableSlots(
            $doctor,
            $service,
            Carbon::parse($this->appointmentDate, 'Africa/Algiers'),
            $this->editingId,
        );;
    }

    #[Computed]
    public function nextWorkingDay(): ?string
    {
        if ($this->doctorId === '' || $this->appointmentDate === '') {
            return null;
        }

        $doctor = Doctor::query()->active()->with('schedules')->find((int) $this->doctorId);
        if ($doctor === null || $doctor->schedules->isEmpty()) {
            return null;
        }

        $date = Carbon::parse($this->appointmentDate, 'Africa/Algiers')->startOfDay();
        for ($offset = 1; $offset <= 7; $offset++) {
            $nextDate = $date->copy()->addDays($offset);
            if ($doctor->schedules->contains(fn ($schedule): bool => $schedule->weekday->value === $nextDate->dayOfWeek)) {
                return $nextDate->format('l, M j');
            }
        }

        return null;
    }

    #[Computed]
    public function patientOptions()
    {
        $terms = preg_split('/\s+/', trim($this->patientSearch), -1, PREG_SPLIT_NO_EMPTY);

        if ($terms === false || $terms === []) {
            return app(PatientService::class)->searchForSelect('', 10);
        }

        $patients = app(PatientService::class)->searchForSelect($terms[0], 50)->keyBy('id');

        foreach (array_slice($terms, 1) as $term) {
            $patients = $patients->intersectByKeys(
                app(PatientService::class)->searchForSelect($term, 50)->keyBy('id'),
            );
        }

        return $patients->take(10)->values();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDoctorFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedServiceId(): void
    {
        $this->doctorId = '';
        $this->appointmentTime = '';
        $this->resetValidation(['doctor_id', 'appointment_time']);
    }

    public function updatedDoctorId(): void
    {
        $this->appointmentTime = '';
        $this->resetValidation('appointment_time');
    }

    public function updatedAppointmentDate(): void
    {
        $this->appointmentTime = '';
        $this->resetValidation(['appointment_date', 'appointment_time']);
    }

    public function updatedPatientSearch(): void
    {
        $this->patientId = null;
    }

    public function prepareCreate(): void
    {
        $this->resetForm();
        $this->appointmentDate = Carbon::now('Africa/Algiers')->toDateString();
        $this->formReady = true;
    }

    public function editAppointment(int $id, AppointmentService $appointments): void
    {
        $this->resetForm();
        $appointment = $appointments->find($id);
        $this->editingId = $appointment->id;
        $this->patientId = $appointment->patient_id;
        $this->patientSearch = $appointment->patient->full_name;
        $this->serviceId = (string) $appointment->service_id;
        $this->doctorId = (string) $appointment->doctor_id;
        $localStart = $appointment->starts_at->copy();
        $this->appointmentDate = $localStart->toDateString();
        $this->appointmentTime = $localStart->format('H:i');
        $this->editingOutsideSchedule = $appointment->doctor !== null
            && ! app(DoctorService::class)->isWithinSchedule(
                $appointment->doctor,
                $appointment->starts_at,
                $appointment->ends_at ?? $appointment->starts_at->copy()->addMinutes($appointment->service->duration_minutes),
            );
        $this->source = $appointment->source;
        $this->notes = $appointment->notes ?? '';
        $this->formReady = true;
    }

    public function selectPatient(int $id): void
    {
        $patient = $this->patientOptions->firstWhere('id', $id);

        if ($patient === null) {
            return;
        }

        $this->patientId = $patient->id;
        $this->patientSearch = $patient->full_name;
    }

    public function selectAppointmentTime(string $time): void
    {
        if (! in_array($time, $this->availableSlots, true)) {
            $this->addError('appointment_time', __('Please choose an available time.'));

            return;
        }

        $this->appointmentTime = $time;
        $this->resetValidation('appointment_time');
    }

    public function appointmentOutsideSchedule(Appointment $appointment): bool
    {
        if ($appointment->doctor === null || $appointment->service === null) {
            return false;
        }

        return ! app(DoctorService::class)->isWithinSchedule(
            $appointment->doctor,
            $appointment->starts_at,
            $appointment->ends_at ?? $appointment->starts_at->copy()->addMinutes($appointment->service->duration_minutes),
        );
    }

    public function saveAppointment(AppointmentService $appointments): void
    {
        if (! $this->formReady) {
            throw new LogicException('The appointment form is not ready.');
        }

        $data = [
            'patient_id' => $this->patientId,
            'service_id' => $this->serviceId,
            'doctor_id' => $this->doctorId,
            'appointment_date' => $this->appointmentDate,
            'appointment_time' => $this->appointmentTime,
            'source' => $this->source,
            'notes' => $this->notes !== '' ? $this->notes : null,
        ];
        $request = $this->editingId === null
            ? new StoreAppointmentRequest
            : new UpdateAppointmentRequest;
        $validated = Validator::make($data, $request->rules())->validate();

        try {
            if ($this->editingId === null) {
                $appointments->create($validated);
                $message = __('Rendez-vous créé avec succès.');
            } else {
                $appointments->update($appointments->find($this->editingId), $validated);
                $message = __('Rendez-vous modifié avec succès.');
            }
        } catch (SlotUnavailableException $exception) {
            $this->addError('appointment_time', $exception->getMessage());

            return;
        } catch (DomainException $exception) {
            $this->addError('appointment_time', $exception->getMessage());

            return;
        } catch (QueryException $exception) {
            report($exception);
            $this->notification = __('Impossible d’enregistrer le rendez-vous. Réessayez.');

            return;
        } catch (InvalidArgumentException $exception) {
            $this->addError('doctor_id', $exception->getMessage());

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'appointment-form');
        $this->resetPage();
        $this->notification = $message;
    }

    public function changeAppointmentStatus(int $id, string $status, AppointmentService $appointments): void
    {
        try {
            $appointments->changeStatus($appointments->find($id), $status);
            $this->notification = __('Statut du rendez-vous modifié.');
        } catch (InvalidArgumentException $exception) {
            $this->notification = $exception->getMessage();
        }
    }

    public function cancelAppointment(int $id, AppointmentService $appointments): void
    {
        $this->validate(['cancellationReason' => ['required', 'string', 'max:2000']]);

        $appointments->changeStatus(
            $appointments->find($id),
            'cancelled',
            $this->cancellationReason,
        );
        $this->cancellationReason = '';
        $this->resetValidation('cancellationReason');
        $this->dispatch('close-modal', name: 'appointment-cancel');
        $this->notification = __('Rendez-vous annulé.');
    }

    public function deleteAppointment(int $id, AppointmentService $appointments): void
    {
        $appointments->delete($appointments->find($id));
        $this->resetPage();
        $this->notification = __('Rendez-vous supprimé.');
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->patientId = null;
        $this->patientSearch = '';
        $this->serviceId = '';
        $this->doctorId = '';
        $this->appointmentDate = '';
        $this->appointmentTime = '';
        $this->editingOutsideSchedule = false;
        $this->source = 'phone';
        $this->notes = '';
        $this->cancellationReason = '';
        $this->formReady = false;
    }

    public function render()
    {
        return $this->view()->layout('layouts::dashboard');
    }
};
?>

<div class="flex h-full min-h-0 min-w-0 flex-col">
    {{-- <header
        class="flex items-center justify-between border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center gap-4">
            <button onclick="toggleSidebar()" class="rounded-lg p-2 hover:bg-gray-100 dark:hover:bg-gray-800 md:hidden"
                aria-label="Open navigation">
                <i data-lucide="menu" class="h-5 w-5 text-gray-600 dark:text-gray-400"></i>
            </button>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Dental Clinic / Schedule</p>
                <h1 class="text-lg font-semibold text-gray-900 dark:text-white">Appointments</h1>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <button onclick="toggleTheme()" class="rounded-lg p-2 hover:bg-gray-100 dark:hover:bg-gray-800"
                aria-label="Toggle theme">
                <i data-lucide="sun" class="h-5 w-5 text-gray-600 dark:hidden"></i>
                <i data-lucide="moon" class="hidden h-5 w-5 text-gray-400 dark:block"></i>
            </button>
            <div class="hidden items-center gap-3 sm:flex">
                <div
                    class="flex h-8 w-8 items-center justify-center rounded-full bg-primary-500 text-sm font-medium text-white">
                    CM</div>
                <div>
                    <p class="text-sm font-medium text-gray-900 dark:text-white">Clinic Manager</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Practice administrator</p>
                </div>
            </div>
        </div>
    </header> --}}

    <main class="min-w-0 flex-1 overflow-y-auto p-4 sm:p-6">
        <div class="mx-auto w-full max-w-7xl space-y-6">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Appointment schedule</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Review and manage upcoming patient visits.
                    </p>
                </div>
                <button x-on:click="$dispatch('open-modal', 'appointment-form'); $wire.prepareCreate()"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    New appointment
                </button>
            </div>

            @if ($notification !== '')
                <div role="status"
                    class="rounded-xl border border-primary-200 bg-primary-50 px-4 py-3 text-sm text-primary-800 dark:border-primary-800 dark:bg-primary-950/40 dark:text-primary-200">
                    {{ $notification }}
                </div>
            @endif

            <section
                class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                aria-label="Appointments list">
<<<<<<< HEAD
                @php
                    $appointmentCount = $this->paginatedAppointments->total();
                    $dateRange = $this->filterDateRange;
                    $closedWeekdays = $this->closedWeekdaysInRange;
                @endphp
=======
                @if ($appointmentFilter !== '')
                    <div class="flex items-center justify-between border-b border-primary-200 bg-primary-50 px-4 py-2 text-sm text-primary-800 dark:border-primary-800 dark:bg-primary-950/30 dark:text-primary-200">
                        <span>{{ __('Rendez-vous affiché : #:id', ['id' => $appointmentFilter]) }}</span>
                        <button type="button" wire:click="$set('appointmentFilter', '')" class="font-medium underline">
                            {{ __('Effacer le filtre') }}
                        </button>
                    </div>
                @endif
>>>>>>> db
                <div
                    class="flex flex-col gap-3 border-b border-gray-200 p-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">All appointments</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ $appointmentCount }} {{ $appointmentCount === 1 ? 'appointment' : 'appointments' }}
                            @if ($dateRange['from'] !== null && $dateRange['to'] !== null)
                                , from {{ $dateRange['from']->format('D j M') }} to {{ $dateRange['to']->format('D j M') }}
                            @elseif ($dateRange['from'] !== null)
                                , from {{ $dateRange['from']->format('D j M') }} onward
                            @elseif ($dateRange['to'] !== null)
                                , through {{ $dateRange['to']->format('D j M') }}
                            @endif
                        </p>
                        @if ($closedWeekdays !== [])
                            <p class="mt-1 inline-flex rounded-md border border-accent-200 bg-accent-50 px-2 py-0.5 text-xs font-medium text-accent-700 dark:border-accent-800 dark:bg-accent-950/40 dark:text-accent-300">
                                Closed: {{ implode(', ', $closedWeekdays) }}
                            </p>
                        @endif
                    </div>
                    <div class="flex flex-col gap-3 sm:flex-1">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <label class="relative">
                                <span class="sr-only">Search appointments</span>
                                <i data-lucide="search"
                                    class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"></i>
                                <input wire:model.live.debounce.300ms="search" type="search"
                                    placeholder="Search patient or treatment"
                                    class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            </label>
                            <label>
                                <span class="sr-only">Filter by doctor</span>
                                <select wire:model.live="doctorFilter"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
                                    <option value="">All doctors</option>
                                    @foreach ($this->doctorFilterOptions as $doctor)
                                        <option value="{{ $doctor->id }}">{{ $doctor->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                <span class="sr-only">Filter by status</span>
                                <select wire:model.live="statusFilter"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
                                    <option value="">All statuses</option>
                                    <option value="pending">Pending</option>
                                    <option value="confirmed">Confirmed</option>
                                    <option value="completed">Completed</option>
                                    <option value="cancelled">Cancelled</option>
                                    <option value="no_show">No-show</option>
                                </select>
                            </label>
                            <label>
                                <span class="sr-only">Filter by source</span>
                                <select wire:model.live="sourceFilter"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
                                    <option value="">All sources</option>
                                    <option value="online">Online</option>
                                    <option value="phone">Phone</option>
                                    <option value="walk_in">Walk-in</option>
                                    <option value="other">Other</option>
                                </select>
                            </label>
                        </div>
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                    <span class="mb-1 block">Start date</span>
                                    <input type="date" wire:model.live="dateFrom"
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                </label>
                                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                    <span class="mb-1 block">End date</span>
                                    <input type="date" wire:model.live="dateTo"
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                </label>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['today' => 'Today', 'tomorrow' => 'Tomorrow', 'week' => 'This week'] as $range => $label)
                                    <button type="button" wire:click="setRange('{{ $range }}')"
                                        @class([
                                            'rounded-lg border px-3 py-2 text-sm font-medium transition focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2',
                                            'border-primary-600 bg-primary-600 text-white hover:bg-primary-700' => $activeRange === $range,
                                            'border-gray-300 bg-white text-gray-700 hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-primary-950/40 dark:hover:text-primary-300' => $activeRange !== $range,
                                        ])>{{ $label }}</button>
                                @endforeach
                                <button type="button" wire:click="clearDateRange"
                                    class="rounded-lg border border-accent-200 px-3 py-2 text-sm font-medium text-accent-700 transition hover:bg-accent-50 focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-accent-800 dark:text-accent-300 dark:hover:bg-accent-950/40">
                                    Clear
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="space-y-3 p-4 md:hidden">
                    @forelse ($this->paginatedAppointments as $appointment)
                        @php
                            $mobileStatusClasses = match ($appointment->status) {
                                'confirmed' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300',
                                'completed' => 'bg-accent-100 text-accent-700 dark:bg-accent-900/30 dark:text-accent-300',
                                'cancelled' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                'no_show' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                default => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                            };
                        @endphp
                        <article wire:key="appointment-mobile-{{ $appointment->id }}"
                            class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h4 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                        {{ $appointment->patient->full_name }} </h4>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $appointment->service->name }}</p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full px-2.5 py-1 text-xs font-medium {{ $mobileStatusClasses }}">{{ str($appointment->status)->replace('_', ' ')->title() }}</span>
                                @if ($appointment->source === 'online')
                                    <span class="shrink-0 rounded-full bg-accent-100 px-2.5 py-1 text-xs font-medium text-accent-700 dark:bg-accent-900/30 dark:text-accent-300">{{ __('Online') }}</span>
                                @endif
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">Date &amp; time</dt>
                                    <dd class="mt-0.5 text-gray-800 dark:text-gray-200">
                                        {{ $appointment->starts_at->format('M j') }} ·
                                        {{ $appointment->starts_at->format('g:i A') }}
                                        @if (! $this->clinicOpenDays[$appointment->starts_at->dayOfWeek])
                                            <span class="mt-1 inline-flex rounded-md border border-accent-200 bg-accent-50 px-2 py-0.5 text-xs font-medium text-accent-700 dark:border-accent-800 dark:bg-accent-950/40 dark:text-accent-300">
                                                Closed
                                            </span>
                                        @endif
                                        @if ($this->appointmentOutsideSchedule($appointment))
                                            <span class="mt-1 inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                                {{ __('Outside working hours') }}
                                            </span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">Provider </dt>
                                    <dd class="mt-0.5 text-gray-800 dark:text-gray-200">{{ $appointment->doctor->name }}
                                    </dd>
                                </div>
                            </dl>
                            <div class="mt-3 flex justify-end gap-2 border-t border-gray-100 pt-2 dark:border-gray-700">
                                <button x-on:click="$dispatch('open-modal', 'appointment-form'); $wire.editAppointment({{ $appointment->id }})"
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/50 data-loading:animate-pulse">
                                    <i data-lucide="pencil" class="h-4 w-4"></i> Edit
                                </button>
                                <select aria-label="Change appointment status"
                                    x-on:change="$event.target.value === 'cancelled' ? $dispatch('open-modal', { name: 'appointment-cancel', id: {{ $appointment->id }}, label: @js($appointment->patient->full_name) }) : ($event.target.value !== '' && $wire.changeAppointmentStatus({{ $appointment->id }}, $event.target.value)); $event.target.value = ''"
                                    class="rounded-md border border-gray-300 bg-white px-2 py-1.5 text-sm text-gray-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
                                    <option value="">Change status</option>
                                    <option value="confirmed">Confirm</option>
                                    <option value="completed">Complete</option>
                                    <option value="no_show">No-show</option>
                                    <option value="cancelled">Cancel</option>
                                </select>
                                <button wire:click="deleteAppointment({{ $appointment->id }})"
                                    wire:confirm="Delete this appointment?"
                                    class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/50">
                                    <i data-lucide="trash-2" class="h-4 w-4"></i> Delete
                                </button>
                            </div>
                        </article>
                    @empty
                        <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                            {{ $dateFrom !== '' || $dateTo !== '' ? 'No appointment in this period' : 'No appointments found.' }}
                        </p>
                    @endforelse
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[850px] text-left">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Date &amp; time</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Patient</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Treatment</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Provider</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Status</th>
                                <th
                                    class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($this->paginatedAppointments as $appointment)
                                @php
                                    $statusClasses = match ($appointment->status) {
                                        'confirmed' => 'bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300',
                                        'completed' => 'bg-accent-100 text-accent-700 dark:bg-accent-900/30 dark:text-accent-300',
                                        'cancelled', 'no_show' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                        default => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                    };
                                @endphp
                                <tr wire:key="appointment-{{ $appointment->id }}"
                                    class="transition hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <p class="text-sm font-medium text-gray-900 dark:text-white">
                                            {{ $appointment->starts_at->format('M j, Y') }}</p>
                                        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                            {{ $appointment->starts_at->format('g:i A') }}
                                        </p>
                                        @if (! $this->clinicOpenDays[$appointment->starts_at->dayOfWeek])
                                            <span class="mt-1 inline-flex rounded-md border border-accent-200 bg-accent-50 px-2 py-0.5 text-xs font-medium text-accent-700 dark:border-accent-800 dark:bg-accent-950/40 dark:text-accent-300">
                                                Closed
                                            </span>
                                        @endif
                                        @if ($this->appointmentOutsideSchedule($appointment))
                                            <span class="mt-1 inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                                {{ __('Outside working hours') }}
                                            </span>
                                        @endif
                                    </td>
                                    <td
                                        class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $appointment->patient->full_name }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $appointment->service->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $appointment->doctor->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4"><span
                                            class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusClasses }}">{{ str($appointment->status)->replace('_', ' ')->title() }}</span>
                                    @if ($appointment->source === 'online')
                                        <span class="ml-1 rounded-full bg-accent-100 px-2.5 py-1 text-xs font-medium text-accent-700 dark:bg-accent-900/30 dark:text-accent-300">{{ __('Online') }}</span>
                                    @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <div class="flex justify-end gap-1">
                                            <button x-on:click="$dispatch('open-modal', 'appointment-form'); $wire.editAppointment({{ $appointment->id }})"
                                                title="Edit appointment"
                                                aria-label="Edit appointment for {{ $appointment->patient->full_name }}"
                                                class="rounded-md p-2 text-gray-500 transition hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300 data-loading:animate-pulse">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                    viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                                                    class="size-5">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                </svg>

                                            </button>
                                            <select aria-label="Change appointment status"
                                                x-on:change="$event.target.value === 'cancelled' ? $dispatch('open-modal', { name: 'appointment-cancel', id: {{ $appointment->id }}, label: @js($appointment->patient->full_name) }) : ($event.target.value !== '' && $wire.changeAppointmentStatus({{ $appointment->id }}, $event.target.value)); $event.target.value = ''"
                                                class="max-w-32 rounded-md border border-gray-300 bg-white px-2 py-1 text-xs text-gray-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200">
                                                <option value="">Status</option>
                                                <option value="confirmed">Confirm</option>
                                                <option value="completed">Complete</option>
                                                <option value="no_show">No-show</option>
                                                <option value="cancelled">Cancel</option>
                                            </select>
                                            <button wire:click="deleteAppointment({{ $appointment->id }})"
                                                wire:confirm="Delete this appointment?" title="Delete appointment"
                                                aria-label="Delete appointment for {{ $appointment->patient->full_name }}"
                                                class="rounded-md p-2 text-gray-500 transition hover:bg-red-50 hover:text-red-700 dark:text-gray-400 dark:hover:bg-red-950/50 dark:hover:text-red-300">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                                    viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                                                    class="size-5">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                </svg>


                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <i data-lucide="calendar-x" class="mx-auto h-8 w-8 text-gray-400"></i>
                                        <p class="mt-2 text-sm font-medium text-gray-900 dark:text-white">
                                            {{ $dateFrom !== '' || $dateTo !== '' ? 'No appointment in this period' : 'No appointments found' }}
                                        </p>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            {{ $dateFrom !== '' || $dateTo !== '' ? 'Try another date range or create a new appointment.' : 'Try another search or create a new appointment.' }}
                                        </p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div
                    class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        @if ($this->paginatedAppointments->total() > 0)
                            Showing
                            {{ $this->paginatedAppointments->firstItem() }}–{{ $this->paginatedAppointments->lastItem() }}
                            of {{ $this->paginatedAppointments->total() }} appointments
                        @else
                            Showing 0 appointments
                        @endif
                    </p>
                    <div class="flex items-center gap-2">
                        <button wire:click="previousPage" @disabled($this->paginatedAppointments->onFirstPage())
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="inline-flex items-center gap-1"><i data-lucide="chevron-left"
                                    class="h-4 w-4"></i> Previous</span>
                        </button>
                        <span class="px-2 text-sm text-gray-600 dark:text-gray-300">Page
                            {{ $this->paginatedAppointments->currentPage() }} of
                            {{ max(1, $this->paginatedAppointments->lastPage()) }}</span>
                        <button wire:click="nextPage" @disabled(!$this->paginatedAppointments->hasMorePages())
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="inline-flex items-center gap-1">Next <i data-lucide="chevron-right"
                                    class="h-4 w-4"></i></span>
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <x-modal name="appointment-form" max-width="xl" :reset-on-close="true" :centered="true" wire:key="appointment-form-modal">
        <div wire:loading.flex wire:target="prepareCreate,editAppointment" class="w-full p-6"
            role="status" aria-label="Loading appointment form">
            <div class="animate-pulse w-full space-y-4" aria-hidden="true">
                <div class="h-6 w-1/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-4 w-2/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-24 rounded bg-gray-200 dark:bg-gray-700"></div>
            </div>
        </div>

        <section wire:loading.remove wire:target="prepareCreate,editAppointment"
            class="w-full p-6" role="dialog" aria-modal="true" aria-labelledby="appointment-form-title">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="appointment-form-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                            {{ $editingId ? 'Edit appointment' : 'New appointment' }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Enter the patient visit details.</p>
                    </div>
                    <button type="button" x-on:click="$dispatch('close')"
                        class="rounded-md p-1 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700"
                        aria-label="Close form"><i data-lucide="x" class="h-5 w-5"></i></button>
                </div>

                <form wire:submit="saveAppointment" class="space-y-4">
                    <div class="relative">
                        <label for="patientSearch"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Patient</label>
                        <input id="patientSearch" wire:model.live.debounce.300ms="patientSearch" type="search"
                            autocomplete="off" placeholder="Search by name or phone"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        @error('patient_id')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @if ($patientId === null && trim($patientSearch) !== '')
                            <ul
                                class="absolute z-10 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-800">
                                @forelse ($this->patientOptions as $patientOption)
                                    <li wire:key="patient-option-{{ $patientOption->id }}">
                                        <button type="button" wire:click="selectPatient({{ $patientOption->id }})"
                                            class="w-full px-3 py-2 text-left text-sm hover:bg-primary-50 dark:hover:bg-primary-950/40">
                                            <span class="font-medium text-gray-900 dark:text-white">{{ $patientOption->full_name }}</span>
                                            <span class="ml-2 text-gray-500 dark:text-gray-400">{{ $patientOption->phone }}</span>
                                        </button>
                                    </li>
                                @empty
                                    <li class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">No patients found.</li>
                                @endforelse
                            </ul>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="serviceId"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Service</label>
                            <select id="serviceId" wire:model.live="serviceId"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                <option value="">Choose a service</option>
                                @foreach ($this->serviceOptions as $serviceOption)
                                    <option value="{{ $serviceOption['id'] }}">{{ $serviceOption['name'] }}</option>
                                @endforeach
                            </select>
                            @error('service_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="doctorId"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Doctor</label>
                            <select id="doctorId" wire:model.live="doctorId" @disabled($serviceId === '')
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                <option value="">Choose a doctor</option>
                                @foreach ($this->doctorOptions as $doctorOption)
                                    <option value="{{ $doctorOption->id }}">{{ $doctorOption->name }} — {{ $doctorOption->specialty }}</option>
                                @endforeach
                            </select>
                            @error('doctor_id')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="appointmentDate"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Date</label>
                            <input id="appointmentDate" wire:model.live="appointmentDate" type="date"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            @error('appointment_date')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <p class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ __('Available times') }}
                            </p>
                            @if ($editingOutsideSchedule)
                                <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                    {{ __('Outside working hours') }}
                                </span>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('Current appointment time: :time', ['time' => $appointmentTime]) }}
                                </p>
                            @endif
                            @if ($this->availableSlots !== [])                        
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($this->availableSlots as $slot)
                                        <button type="button" wire:click="selectAppointmentTime('{{ $slot }}')"
                                            @class([
                                                'rounded-lg border px-3 py-2 text-sm font-medium transition',
                                                'border-primary-600 bg-primary-600 text-white' => $appointmentTime === $slot,
                                                'border-gray-300 bg-white text-gray-700 hover:border-primary-500 hover:text-primary-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200' => $appointmentTime !== $slot,
                                            ])>
                                            {{ $slot }}
                                        </button>
                                    @endforeach
                                </div>
                            @elseif ($serviceId !== '' && $doctorId !== '' && $appointmentDate !== '')
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('No availability on this day') }}
                                    @if ($this->nextWorkingDay !== null)
                                        <span class="block text-xs">
                                            {{ __('Next working day: :date', ['date' => $this->nextWorkingDay]) }}
                                        </span>
                                    @endif
                                </p>
                            @else
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Choose a service, doctor and date to see available times.') }}
                                </p>
                            @endif
                            @error('appointment_time')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="source"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Source</label>
                            <select id="source" wire:model="source"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                <option value="phone">Phone</option>
                                <option value="walk_in">Walk-in</option>
                                <option value="online">Online</option>
                                <option value="other">Other</option>
                            </select>
                            @error('source')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="notes"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Notes</label>
                            <textarea id="notes" wire:model="notes" rows="2"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white"></textarea>
                            @error('notes')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                        <button type="button" x-on:click="$dispatch('close')"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">Cancel</button>
                        <button type="submit" @disabled(!$formReady)
                            wire:loading.attr="disabled" wire:target="prepareCreate,editAppointment,saveAppointment"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60 data-loading:opacity-60">
                            <i data-lucide="check" class="h-4 w-4"></i>
                            <span wire:loading.remove wire:target="saveAppointment">{{ $editingId ? 'Save changes' : 'Create appointment' }}</span>
                            <span wire:loading wire:target="saveAppointment">Saving…</span>
                        </button>
                    </div>
                </form>
            </section>
    </x-modal>

    <x-modal name="appointment-cancel" max-width="md" :reset-on-close="true" :centered="true" wire:key="appointment-cancel-modal">
            <section role="dialog" aria-modal="true" aria-labelledby="cancel-appointment-title" class="w-full p-6">
                <h2 id="cancel-appointment-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                    Cancel appointment <span x-text="payload.label"></span>
                </h2>
                <form x-on:submit.prevent="$wire.cancelAppointment(payload.id)" class="mt-4 space-y-4">
                    <div>
                        <label for="cancellationReason"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Cancellation reason</label>
                        <textarea id="cancellationReason" wire:model="cancellationReason" rows="3"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white"></textarea>
                        @error('cancellationReason')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex justify-end gap-3">
                        <button type="button" x-on:click="$dispatch('close')"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-600 dark:text-gray-200">Keep appointment</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="cancelAppointment"
                            class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60 data-loading:opacity-60">
                            <span wire:loading.remove wire:target="cancelAppointment">Confirm cancellation</span>
                            <span wire:loading wire:target="cancelAppointment">Saving…</span>
                        </button>
                    </div>
                </form>
            </section>
    </x-modal>
</div>
