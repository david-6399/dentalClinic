<?php

use App\Enums\DoctorStatus;
use App\Enums\Weekday;
use App\Livewire\Forms\DoctorForm;
use App\Models\Doctor;
use App\Services\DoctorService;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new class extends Component
{
    use WithFileUploads, WithPagination;

    #[Url]
    public string $search = '';

    public string $statusFilter = DoctorStatus::active->value;

    public bool $showForm = false;

    public bool $showDeleteConfirmation = false;

    #[Locked]
    public ?int $pendingDeleteId = null;

    public string $pendingDeleteName = '';

    public string $forceDeleteError = '';

    public ?int $editingId = null;

    public DoctorForm $form;

    #[Computed]
    public function paginatedDoctors(): LengthAwarePaginator
    {
        return app(DoctorService::class)->paginate([
            'search' => $this->search,
            'status' => DoctorStatus::tryFrom($this->statusFilter) ?? DoctorStatus::active,
        ]);
    }

    #[Computed]
    public function totalDoctors(): int
    {
        return Doctor::query()->count();
    }

    #[Computed]
    public function activeDoctors(): int
    {
        return Doctor::query()->where('is_active', true)->count();
    }

    #[Computed]
    public function specialtyCount(): int
    {
        return Doctor::query()->distinct()->count('specialty');
    }

    #[Computed]
    public function patientCount(): int
    {
        // TODO: Calculate this once appointments are available.
        return 0;
    }

    #[Computed]
    public function editingDoctor(): ?Doctor
    {
        return $this->editingId === null ? null : Doctor::query()->with('media')->find($this->editingId);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        $this->resetForm();
        $this->form->setDefaultSchedules();
        $this->showForm = true;
    }

    public function toggleScheduleDay(int $weekday): void
    {
        $this->form->toggleScheduleDay($weekday);
    }

    public function addScheduleBlock(int $weekday): void
    {
        $this->form->addScheduleBlock($weekday);
    }

    public function removeScheduleBlock(int $index): void
    {
        $this->form->removeScheduleBlock($index);
    }

    public function copyFirstWorkingDaySchedule(): void
    {
        $this->form->copyFirstWorkingDaySchedule();
    }

    public function editDoctor(int $id): void
    {
        $doctor = Doctor::query()->with('schedules')->findOrFail($id);
        $this->resetForm();
        $this->editingId = $doctor->id;
        $this->form->setDoctor($doctor);

        $this->showForm = true;
    }

    public function saveDoctor(DoctorService $doctorService): void
    {
        $data = $this->form->validate();

        foreach (['email', 'phone', 'bio'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        if (($data['years_of_experience'] ?? null) === '') {
            $data['years_of_experience'] = null;
        }

        if ($this->editingId === null) {
            $doctorService->create($data);
            $message = __('Doctor created successfully.');
        } else {
            $doctorService->update(Doctor::query()->findOrFail($this->editingId), $data);
            $message = __('Doctor updated successfully.');
        }

        $this->closeForm();
        $this->resetPage();
        $this->dispatch('doctor-notification', message: $message);
    }

    public function askToDelete(int $id): void
    {
        $doctor = Doctor::query()->findOrFail($id);
        $this->pendingDeleteId = $doctor->id;
        $this->pendingDeleteName = $doctor->name;
        $this->forceDeleteError = '';
        $this->showDeleteConfirmation = true;
    }

    public function deleteDoctor(DoctorService $doctorService): void
    {
        if (! $this->showDeleteConfirmation || $this->pendingDeleteId === null) {
            return;
        }

        $doctorService->delete(Doctor::query()->findOrFail($this->pendingDeleteId));
        $this->closeDeleteConfirmation();
        $this->resetPage();
        $this->dispatch('doctor-notification', message: __('Doctor archived'));
    }

    public function restoreDoctor(int $id, DoctorService $doctorService): void
    {
        $doctorService->restore($id);
        $this->dispatch('doctor-notification', message: __('Doctor restored and set to active'));
    }

    public function forceDeleteDoctor(DoctorService $doctorService): void
    {
        if (! $this->showDeleteConfirmation || $this->pendingDeleteId === null) {
            return;
        }

        try {
            $doctorService->forceDelete($this->pendingDeleteId);
        } catch (DomainException $exception) {
            $this->forceDeleteError = $exception->getMessage();

            return;
        }

        $this->closeDeleteConfirmation();
        $this->resetPage();
        $this->dispatch('doctor-notification', message: __('Doctor permanently deleted'));
    }

    public function closeDeleteConfirmation(): void
    {
        $this->showDeleteConfirmation = false;
        $this->pendingDeleteId = null;
        $this->pendingDeleteName = '';
        $this->forceDeleteError = '';
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->form->reset();
        $this->editingId = null;
    }

    public function render()
    {
        return $this->view()->layout('layouts::dashboard');
    }
};
?>

<div class="flex h-full min-h-0 min-w-0 flex-col">
    <div x-data="{ visible: false, message: '', timeout: null }"
        x-on:doctor-notification.window="message = $event.detail.message; visible = true; clearTimeout(timeout); timeout = setTimeout(() => visible = false, 3000)"
        x-show="visible" x-transition x-cloak role="status"
        class="fixed right-4 top-4 z-[60] rounded-lg bg-gray-900 px-4 py-3 text-sm font-medium text-white shadow-lg">
        <span x-text="message"></span>
    </div>
    {{-- <header
        class="flex items-center justify-between border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900 sm:px-6">
        <div class="flex min-w-0 items-center gap-3 sm:gap-4">
            <button onclick="toggleSidebar()" class="rounded-lg p-2 hover:bg-gray-100 dark:hover:bg-gray-800 md:hidden"
                aria-label="Open navigation">
                <i data-lucide="menu" class="h-5 w-5 text-gray-600 dark:text-gray-400"></i>
            </button>
            <div class="min-w-0">
                <p class="truncate text-xs text-gray-500 dark:text-gray-400 sm:text-sm">Dental Clinic / Directory</p>
                <h1 class="text-lg font-semibold text-gray-900 dark:text-white">Doctors</h1>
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

    <main class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
        <div class="mx-auto w-full max-w-7xl space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Medical team </h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Manage your clinic’s doctors and
                        specialties.</p>
                </div>
                <button wire:click="openCreateForm"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 sm:w-auto">
                    <i data-lucide="plus" class="h-4 w-4"></i> Add doctor
                </button>
            </div>

            <section aria-label="Doctor statistics" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article
                    class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <span
                        class="flex h-11 w-11 items-center justify-center rounded-lg bg-primary-50 text-primary-700 dark:bg-primary-950/50 dark:text-primary-300"><i
                            data-lucide="users" class="h-5 w-5"></i></span>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Total doctors</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">{{ $this->totalDoctors }}
                        </p>
                    </div>
                </article>
                <article
                    class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <span
                        class="flex h-11 w-11 items-center justify-center rounded-lg bg-green-50 text-green-700 dark:bg-green-950/50 dark:text-green-300"><i
                            data-lucide="user-check" class="h-5 w-5"></i></span>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Available</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">{{ $this->activeDoctors }}
                        </p>
                    </div>
                </article>
                <article
                    class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <span
                        class="flex h-11 w-11 items-center justify-center rounded-lg bg-accent-50 text-accent-700 dark:bg-accent-950/50 dark:text-accent-300"><i
                            data-lucide="stethoscope" class="h-5 w-5"></i></span>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Specialties</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">
                            {{ $this->specialtyCount }}</p>
                    </div>
                </article>
                <article
                    class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <span
                        class="flex h-11 w-11 items-center justify-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300"><i
                            data-lucide="briefcase-medical" class="h-5 w-5"></i></span>
                    <div>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Patient panel</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">
                            {{ number_format($this->patientCount) }}</p>
                    </div>
                </article>
            </section>

            <section
                class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                aria-label="Doctors list">
                <div
                    class="flex flex-col gap-3 border-b border-gray-200 p-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">All doctors</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $this->paginatedDoctors->total() }}
                            team members</p>
                    </div>
                    <label class="relative block w-full sm:w-72">
                        <span class="sr-only">Search doctors</span>
                        <i data-lucide="search"
                            class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"></i>
                        <input wire:model.live.debounce.300ms="search" type="search"
                            placeholder="Search name or specialty"
                            class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                    </label>
                    <label class="block w-full sm:w-44">
                        <span class="sr-only">Filter by status</span>
                        <select wire:model.live="statusFilter"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            @foreach (DoctorStatus::cases() as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="space-y-3 p-4 md:hidden">
                    @forelse ($this->paginatedDoctors as $doctor)
                        <article wire:key="doctor-mobile-{{ $doctor->id }}"
                            class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                            <div class="flex items-start gap-3">
                                @if ($doctor->getFirstMedia('photo'))
                                    <img src="{{ $doctor->photo_thumb_url }}" alt="{{ $doctor->name }}"
                                        class="h-10 w-10 shrink-0 rounded-full object-cover">
                                @else
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                                        {{ collect(explode(' ', str_replace('Dr. ', '', $doctor->name)))->map(fn($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                                    </div>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <h4 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                        {{ $doctor->name }}</h4>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $doctor->specialty }}
                                    </p>
                                </div>
                                <span class="shrink-0 rounded-full px-2 py-1 text-xs font-medium {{ $doctor->is_active ? 'bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' }}">
                                    {{ ($doctor->trashed() ? DoctorStatus::archived : ($doctor->is_active ? DoctorStatus::active : DoctorStatus::inactive))->label() }}
                                </span>
                            </div>
                            <dl
                                class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-gray-100 pt-3 text-sm dark:border-gray-700">
                                <div class="col-span-2 min-w-0">
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">Email</dt>
                                    <dd class="truncate text-gray-800 dark:text-gray-200">{{ $doctor->email }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">Experience</dt>
                                    <dd class="text-gray-800 dark:text-gray-200">{{ $doctor->years_of_experience }}
                                        years</dd>
                                </div>
                                <div class="col-span-2">
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('Working hours') }}</dt>
                                    <dd class="text-gray-800 dark:text-gray-200">{{ $doctor->scheduleSummary() }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">Patients</dt>
                                    <dd class="text-gray-800 dark:text-gray-200">
                                        {{ number_format($this->patientCount) }}</dd>
                                </div>
                            </dl>
                            @if ($statusFilter === DoctorStatus::archived->value)
                                <div class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-700">
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('Deleted on') }}: {{ $doctor->deleted_at->timezone('Africa/Algiers')->format('d/m/Y H:i') }}
                                    </p>
                                    <div class="mt-2 flex flex-wrap gap-1">
                                        @foreach ($doctor->services as $service)
                                            <span class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ $service->name }}</span>
                                        @endforeach
                                    </div>
                                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                        {{ __('Appointments') }}: {{ $doctor->appointments_count }}
                                    </p>
                                </div>
                                <div class="mt-3 flex justify-end border-t border-gray-100 pt-2 dark:border-gray-700">
                                    <button wire:click="restoreDoctor({{ $doctor->id }})"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/50">
                                        <i data-lucide="undo-2" class="h-4 w-4"></i> {{ __('Restore') }}
                                    </button>
                                </div>
                            @else
                                <div class="mt-3 flex justify-end gap-2 border-t border-gray-100 pt-2 dark:border-gray-700">
                                    <button wire:click="editDoctor({{ $doctor->id }})"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/50"><i
                                            data-lucide="pencil" class="h-4 w-4"></i> Edit</button>
                                    <button wire:click="askToDelete({{ $doctor->id }})"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"><i
                                            data-lucide="archive" class="h-4 w-4"></i> {{ __('Archive') }}</button>
                                </div>
                            @endif
                        </article>
                    @empty
                        <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">No doctors match your
                            search.</p>
                    @endforelse
                    
                </div>

                <div class="hidden overflow-x-auto md:block" wire:loading.class="opacity-50"
                    wire:target="search,statusFilter">
                    <table class="w-full min-w-[850px] text-left">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Doctor</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Specialty</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Contact</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Experience</th>
                                <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    {{ __('Working hours') }}</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Patients</th>
                                <th
                                    class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Status</th>
                                @if ($statusFilter === DoctorStatus::archived->value)
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Deleted on') }}</th>
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Services / appointments') }}</th>
                                @endif
                                <th
                                    class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($this->paginatedDoctors as $doctor)
                                <tr wire:key="doctor-{{ $doctor->id }}"
                                    class="transition hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            @if ($doctor->getFirstMedia('photo'))
                                                <img src="{{ $doctor->photo_thumb_url }}" alt="{{ $doctor->name }}"
                                                    class="h-9 w-9 rounded-full object-cover">
                                            @else
                                                <div
                                                    class="flex h-9 w-9 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                                                    {{ collect(explode(' ', str_replace('Dr. ', '', $doctor->name)))->map(fn($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                                                </div>
                                            @endif
                                            <span
                                                class="text-sm font-medium text-gray-900 dark:text-white">{{ $doctor->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $doctor->specialty }}</td>
                                    <td class="px-6 py-4">
                                        <p class="text-sm text-gray-800 dark:text-gray-200">{{ $doctor->phone }}</p>
                                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                            {{ $doctor->email }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $doctor->years_of_experience }} years</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                        {{ $doctor->scheduleSummary() }}</td>
                                    <td
                                        class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                                        {{ number_format($statusFilter === DoctorStatus::archived->value ? $doctor->appointments_count : $this->patientCount) }}</td>
                                    <td class="whitespace-nowrap px-6 py-4"><span
                                            class="rounded-full px-2.5 py-1 text-xs font-medium {{ $doctor->trashed() ? 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' : ($doctor->is_active ? 'bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300') }}">{{ ($doctor->trashed() ? DoctorStatus::archived : ($doctor->is_active ? DoctorStatus::active : DoctorStatus::inactive))->label() }}</span>
                                    </td>
                                    @if ($statusFilter === DoctorStatus::archived->value)
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                            {{ $doctor->deleted_at->timezone('Africa/Algiers')->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex max-w-sm flex-wrap gap-1">
                                                @foreach ($doctor->services as $service)
                                                    <span class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ $service->name }}</span>
                                                @endforeach
                                            </div>
                                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                                {{ __('Appointments') }}: {{ $doctor->appointments_count }}
                                            </p>
                                        </td>
                                    @endif
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <div class="flex justify-end gap-1">
                                            @if ($statusFilter === DoctorStatus::archived->value)
                                                <button wire:click="restoreDoctor({{ $doctor->id }})"
                                                    title="{{ __('Restore') }}"
                                                    aria-label="{{ __('Restore :name', ['name' => $doctor->name]) }}"
                                                    class="rounded-md p-2 text-primary-700 transition hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/50">
                                                    <i data-lucide="undo-2" class="h-5 w-5"></i>
                                                </button>
                                            @else
                                                <button wire:click="editDoctor({{ $doctor->id }})" title="Edit doctor"
                                                    aria-label="Edit {{ $doctor->name }}"
                                                    class="rounded-md p-2 text-gray-500 transition hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300"><i
                                                        data-lucide="pencil" class="h-5 w-5"></i></button>
                                                <button wire:click="askToDelete({{ $doctor->id }})"
                                                    title="{{ __('Archive doctor') }}"
                                                    aria-label="{{ __('Archive :name', ['name' => $doctor->name]) }}"
                                                    class="rounded-md p-2 text-gray-500 transition hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700"><i
                                                        data-lucide="archive" class="h-5 w-5"></i></button>
                                            @endif

                                            @if ($showDeleteConfirmation)
                                                <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-950/50 p-4"
                                                    wire:click.self="closeDeleteConfirmation" role="dialog" aria-modal="true" aria-labelledby="doctor-delete-title">
                                                    <section class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-gray-800">
                                                        <h2 id="doctor-delete-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                                                            {{ __('Manage doctor :name', ['name' => $pendingDeleteName]) }}
                                                        </h2>
                                                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                                                            {{ __('Archiving deactivates the doctor and can be reversed later.') }}
                                                        </p>
                                                        <div class="mt-4 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                                            <h3 class="font-medium text-gray-900 dark:text-white">{{ __('Archive') }}</h3>
                                                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                                                                {{ __('The doctor’s service links and appointment history will be preserved.') }}
                                                            </p>
                                                            <button wire:click="deleteDoctor" wire:loading.attr="disabled"
                                                                class="mt-3 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
                                                                {{ __('Archive doctor') }}
                                                            </button>
                                                        </div>
                                                        <div class="mt-4 rounded-lg border border-accent-200 p-4 dark:border-accent-800">
                                                            <h3 class="font-medium text-gray-900 dark:text-white">{{ __('Delete permanently') }}</h3>
                                                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                                                                {{ __('This cannot be undone. Doctors with appointment history cannot be permanently deleted.') }}
                                                            </p>
                                                            @if ($forceDeleteError !== '')
                                                                <p role="alert" class="mt-2 text-sm font-medium text-accent-700 dark:text-accent-300">
                                                                    {{ $forceDeleteError }}
                                                                </p>
                                                            @endif
                                                            <button wire:click="forceDeleteDoctor" wire:loading.attr="disabled"
                                                                class="mt-3 rounded-lg border border-accent-300 px-4 py-2 text-sm font-semibold text-accent-800 hover:bg-accent-50 dark:border-accent-700 dark:text-accent-200 dark:hover:bg-accent-900/30">
                                                                {{ __('Delete permanently') }}
                                                            </button>
                                                        </div>
                                                        <div class="mt-5 flex justify-end">
                                                            <button wire:click="closeDeleteConfirmation"
                                                                class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                                                {{ __('Cancel') }}
                                                            </button>
                                                        </div>
                                                    </section>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                           
                            @empty
                                <tr>
                                    <td colspan="{{ $statusFilter === DoctorStatus::archived->value ? 10 : 8 }}" class="px-6 py-12 text-center">
                                        <i data-lucide="user-round-plus" class="mx-auto h-8 w-8 text-gray-400"></i>
                                        <p class="mt-2 text-sm font-medium text-gray-900 dark:text-white">No doctors match your search.</p>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Try another search or create a new Doctor.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div
                    class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        @if ($this->paginatedDoctors->total() > 0)
                            Showing
                            {{ $this->paginatedDoctors->firstItem() }}–{{ $this->paginatedDoctors->lastItem() }} of
                            {{ $this->paginatedDoctors->total() }} doctors
                        @else
                            Showing 0 doctors
                        @endif
                    </p>
                    <div class="flex items-center gap-2">
                        <button wire:click="previousPage" aria-label="Previous page" @disabled($this->paginatedDoctors->onFirstPage())
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"><span
                                class="inline-flex items-center gap-1"><i data-lucide="chevron-left"
                                    class="h-4 w-4"></i><span class="hidden sm:inline">Previous</span></span></button>
                        <span
                            class="px-2 text-sm text-gray-600 dark:text-gray-300">{{ $this->paginatedDoctors->currentPage() }}
                            / {{ max(1, $this->paginatedDoctors->lastPage()) }}</span>
                        <button wire:click="nextPage" aria-label="Next page" @disabled(!$this->paginatedDoctors->hasMorePages())
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"><span
                                class="inline-flex items-center gap-1"><span class="hidden sm:inline">Next</span><i
                                    data-lucide="chevron-right" class="h-4 w-4"></i></span></button>
                    </div>
                </div>
            </section>
        </div>
    </main>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-gray-950/50 p-4"
            wire:click.self="closeForm" role="dialog" aria-modal="true" aria-labelledby="doctor-form-title">
            <section
                class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-5 shadow-xl dark:bg-gray-800 sm:p-6">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="doctor-form-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                            {{ $editingId ? 'Edit doctor' : 'Add doctor' }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Enter the doctor’s professional
                            details.</p>
                    </div>
                    <button wire:click="closeForm"
                        class="rounded-md p-1 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700"
                        aria-label="Close form"><i data-lucide="x" class="h-5 w-5"></i></button>
                </div>
                <form wire:submit="saveDoctor" class="space-y-4">
                    <div>
                        <label for="doctor-name"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Full name</label>
                        <input id="doctor-name" wire:model="form.name" type="text"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        @error('form.name')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="doctor-specialty"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Specialty</label>
                        <input id="doctor-specialty" wire:model="form.specialty" type="text"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        @error('form.specialty')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div><label for="doctor-email"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Email</label><input
                                id="doctor-email" wire:model="form.email" type="email"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            @error('form.email')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div><label for="doctor-phone"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Phone</label><input
                                id="doctor-phone" wire:model="form.phone" type="tel"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            @error('form.phone')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div><label for="doctor-experience"
                                class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Years of
                                experience</label><input id="doctor-experience" wire:model="form.years_of_experience"
                                type="number" min="0" max="70"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                            @error('form.years_of_experience')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="doctor-status" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                            <select
                                id="doctor-status" wire:model="form.is_active"
                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white" placeholder="{{ $form->is_active }}">
                                @if($form->is_active == 1)
                                    <option value="1">{{ DoctorStatus::active->label() }}</option>
                                    <option value="0">{{ DoctorStatus::inactive->label() }}</option>
                                @elseif($form->is_active == 0)
                                    <option value="0">{{ DoctorStatus::inactive->label() }}</option>
                                    <option value="1">{{ DoctorStatus::active->label() }}</option>
                                @endif
                            </select>
                        </div>
                    </div>
                    <fieldset class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <legend class="text-sm font-semibold text-gray-900 dark:text-white">
                            {{ __('Working hours') }}
                        </legend>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <button type="button" wire:click="copyFirstWorkingDaySchedule"
                                class="rounded-md px-2 py-1 text-xs font-medium text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/40">
                                {{ __('Copy to all working days') }}
                            </button>
                        </div>
                        <div class="space-y-4">
                            @foreach (Weekday::cases() as $weekday)
                                @php
                                    $dayBlocks = collect($form->schedules)
                                        ->filter(fn (array $schedule): bool => (int) $schedule['weekday'] === $weekday->value);
                                @endphp
                                <div wire:key="schedule-day-{{ $weekday->value }}"
                                    class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900/40">
                                    <label class="flex items-center gap-2 text-sm font-medium text-gray-800 dark:text-gray-200">
                                        <input type="checkbox" wire:click="toggleScheduleDay({{ $weekday->value }})"
                                            @checked($dayBlocks->isNotEmpty())
                                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                        {{ $weekday->label() }}
                                    </label>
                                    @if ($dayBlocks->isNotEmpty())
                                        <div class="mt-3 space-y-3 pl-6">
                                            @foreach ($form->schedules as $index => $block)
                                                @if ((int) $block['weekday'] === $weekday->value)
                                                    <div wire:key="schedule-block-{{ $index }}"
                                                        class="grid grid-cols-1 items-start gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                                        <div>
                                                            <label for="schedule-start-{{ $index }}"
                                                                class="mb-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('Start') }}</label>
                                                            <input id="schedule-start-{{ $index }}"
                                                                wire:model="form.schedules.{{ $index }}.start_time"
                                                                type="time"
                                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                                            @error("form.schedules.$index.start_time")
                                                                <p role="alert" class="mt-1 text-xs text-accent-700">{{ $message }}</p>
                                                            @enderror
                                                        </div>
                                                        <div>
                                                            <label for="schedule-end-{{ $index }}"
                                                                class="mb-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('End') }}</label>
                                                            <input id="schedule-end-{{ $index }}"
                                                                wire:model="form.schedules.{{ $index }}.end_time"
                                                                type="time"
                                                                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                                            @error("form.schedules.$index.end_time")
                                                                <p role="alert" class="mt-1 text-xs text-accent-700">{{ $message }}</p>
                                                            @enderror
                                                        </div>
                                                        <button type="button" wire:click="removeScheduleBlock({{ $index }})"
                                                            aria-label="{{ __('Remove time block') }}"
                                                            class="mt-5 rounded-md px-2 py-2 text-sm text-gray-500 hover:bg-gray-200 dark:text-gray-400 dark:hover:bg-gray-700">
                                                            <i data-lucide="x" class="h-4 w-4"></i>
                                                        </button>
                                                    </div>
                                                @endif
                                            @endforeach
                                            <button type="button" wire:click="addScheduleBlock({{ $weekday->value }})"
                                                class="rounded-md px-2 py-1 text-xs font-medium text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-primary-950/40">
                                                {{ __('Add a block') }}
                                            </button>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('Languages') }}</legend>
                        <div class="flex flex-wrap gap-4">
                            @foreach (\App\Enums\Language::cases() as $language)
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                    <input type="checkbox" wire:model="form.languages"
                                        value="{{ $language->value }}"
                                        class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                    {{ $language->label() }}
                                </label>
                            @endforeach
                        </div>
                        @error('form.languages')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @error('form.languages.*')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </fieldset>
                    <div>
                        <label for="doctor-bio"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Biography') }}</label>
                        <textarea id="doctor-bio" wire:model="form.bio" rows="3" maxlength="1000"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white"></textarea>
                        @error('form.bio')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="doctor-photo"
                            class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Photo</label>
                        <input id="doctor-photo" wire:model="form.photo" type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:font-medium file:text-primary-700 dark:text-gray-300">
                        @error('form.photo')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <div wire:loading wire:target="form.photo" class="mt-2 text-sm text-gray-500">Uploading photo…
                        </div>
                        @if ($form->photo)
                            <img src="{{ $form->photo->temporaryUrl() }}" alt="Photo preview"
                                class="mt-3 h-16 w-16 rounded-full object-cover">
                        @elseif ($this->editingDoctor?->getFirstMedia('photo'))
                            <img src="{{ $this->editingDoctor->photo_thumb_url }}"
                                alt="{{ $this->editingDoctor->name }}"
                                class="mt-3 h-16 w-16 rounded-full object-cover">
                        @endif
                        @if ($this->editingDoctor?->getFirstMedia('photo'))
                            <label class="mt-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input type="checkbox" wire:model="form.remove_photo"
                                    class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                Remove current photo
                            </label>
                        @endif
                    </div>
                    <div
                        class="flex flex-col-reverse gap-2 border-t border-gray-200 pt-4 dark:border-gray-700 sm:flex-row sm:justify-end">
                        <button type="button" wire:click="closeForm"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">Cancel</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveDoctor,form.photo"
                            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"><i
                                data-lucide="check" class="h-4 w-4"></i> Save doctor</button>
                    </div>
                </form>
            </section>
        </div>
    @endif
</div>
