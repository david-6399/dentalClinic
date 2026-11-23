<?php

use Livewire\Component;
use App\Livewire\Forms\PatientForm;
use App\Services\PatientService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Locked]
    public ?string $editingPhone = null;

    #[Locked]
    public bool $formReady = false;

    public PatientForm $form;

    #[Computed]
    public function paginatedPatients(): LengthAwarePaginator
    {
        return app(PatientService::class)->paginate([
            'search' => $this->search,
            'per_page' => 6,
        ]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function prepareCreate(): void
    {
        $this->resetForm();
        $this->formReady = true;
    }

    public function editPatient(string $phone, PatientService $patientService): void
    {
        $this->resetForm();
        $patient = $patientService->findByPhone($phone);

        abort_if($patient === null, 404);

        $this->editingPhone = $patient->phone;
        $this->form->setPatient($patient);
        $this->formReady = true;
    }

    public function savePatient(PatientService $patientService): void
    {
        if (! $this->formReady) {
            throw new \LogicException('The patient form is not ready.');
        }

        $this->form->normalizePhone();
        $data = $this->form->validate();

        foreach (['email', 'birth_date', 'gender', 'address', 'notes'] as $field) {
            if (($data[$field] ?? null) === '') {
                $data[$field] = null;
            }
        }

        if ($this->editingPhone === null) {
            $patientService->create($data);
            $message = __('Patient créé avec succès.');
        } else {
            $patient = $patientService->findByPhone($this->editingPhone);

            abort_if($patient === null, 404);

            $patientService->update($patient, $data);
            $message = __('Patient modifié avec succès.');
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'patient-form');
        $this->resetPage();
        $this->dispatch('patient-notification', message: $message);
    }

    public function deletePatient(string $phone, PatientService $patientService): void
    {
        $patient = $patientService->findByPhone($phone);

        abort_if($patient === null, 404);

        $patientService->delete($patient);
        $this->dispatch('close-modal', name: 'patient-delete');
        $this->resetPage();
        $this->dispatch('patient-notification', message: __('Patient supprimé avec succès.'));
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->form->reset();
        $this->editingPhone = null;
        $this->formReady = false;
    }

    public function render()
    {
        return $this->view()->layout('layouts::dashboard');
    }
};
?>

    <div class="flex h-full min-h-0 min-w-0 flex-col">
        <div x-data="{ visible: false, message: '', timeout: null }"
            x-on:patient-notification.window="message = $event.detail.message; visible = true; clearTimeout(timeout); timeout = setTimeout(() => visible = false, 3000)"
            x-show="visible" x-transition x-cloak role="status"
            class="fixed right-4 top-4 z-[60] rounded-lg bg-primary-700 px-4 py-3 text-sm font-medium text-white shadow-lg">
            <span x-text="message"></span>
        </div>

        <main class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
            <div class="mx-auto w-full max-w-7xl space-y-6">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('Répertoire des patients') }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            {{ __('Consultez et gérez les dossiers des patients de la clinique.') }}
                        </p>
                    </div>
                    <button type="button" x-on:click="$dispatch('open-modal', 'patient-form'); $wire.prepareCreate()"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                        <span aria-hidden="true">+</span>
                        {{ __('Ajouter un patient') }}
                    </button>
                </div>

                <section aria-label="{{ __('Patients enregistrés') }}"
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($this->paginatedPatients->getCollection()->take(4) as $featuredPatient)
                        <article wire:key="featured-patient-{{ $featuredPatient->id }}"
                            class="flex min-w-0 items-center gap-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                            <div
                                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-primary-100 text-sm font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                                {{ collect(explode(' ', $featuredPatient->full_name))->map(fn($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                            </div>
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                    {{ $featuredPatient->full_name }}</h3>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('Patient enregistré') }}
                                </p>
                            </div>
                        </article>
                    @endforeach
                </section>

                <section
                    class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                    aria-label="{{ __('Tous les patients') }}">
                    <div
                        class="flex flex-col gap-3 border-b border-gray-200 p-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                                {{ __('Tous les patients') }}</h3>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                {{ __(':count dossiers patient', ['count' => $this->paginatedPatients->total()]) }}
                            </p>
                        </div>
                        <label class="relative block w-full sm:w-72">
                            <span class="sr-only">{{ __('Rechercher des patients') }}</span>
                            <i data-lucide="search"
                                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"></i>
                            <input wire:model.live.debounce.300ms="search" type="search"
                                placeholder="{{ __('Rechercher par nom ou téléphone') }}"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        </label>
                    </div>

                    <div class="space-y-3 p-4 md:hidden" wire:loading.class="opacity-60"
                        wire:target="search,previousPage,nextPage">
                        @forelse ($this->paginatedPatients as $patient)
                            <article wire:key="patient-mobile-{{ $patient->id }}"
                                class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                <div class="flex items-start gap-3">
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                                        {{ collect(explode(' ', $patient->full_name))->map(fn($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <h4 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                            {{ $patient->full_name }}</h4>
                                        <p class="truncate text-sm text-gray-500 dark:text-gray-400">
                                            {{ $patient->phone }}</p>
                                    </div>
                                    <span
                                        class="shrink-0 rounded-full bg-primary-50 px-2 py-1 text-xs font-medium text-primary-700 dark:bg-primary-900/40 dark:text-primary-200">
                                        {{ $patient->age === null ? __('Âge inconnu') : __(':age ans', ['age' => $patient->age]) }}
                                    </span>
                                </div>
                                <dl
                                    class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 border-t border-gray-100 pt-3 text-sm dark:border-gray-700">
                                    <div class="col-span-2 min-w-0">
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('E-mail') }}</dt>
                                        <dd class="truncate text-gray-800 dark:text-gray-200">
                                            {{ $patient->email ?: __('Non renseigné') }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ __('Date de naissance') }}</dt>
                                        <dd class="text-gray-800 dark:text-gray-200">
                                            {{ $patient->birth_date?->format('d/m/Y') ?? '—' }}</dd>
                                    </div>
                                    <div class="min-w-0">
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('Genre') }}</dt>
                                        <dd class="truncate text-gray-800 dark:text-gray-200">
                                            {{ $patient->gender?->label() ?? '—' }}</dd>
                                    </div>
                                </dl>
                                <div
                                    class="mt-3 flex justify-end gap-1 border-t border-gray-100 pt-3 dark:border-gray-700">
                                    <button type="button" x-on:click="$dispatch('open-modal', 'patient-form'); $wire.editPatient(@js($patient->phone))"
                                        aria-label="{{ __('Modifier :name', ['name' => $patient->full_name]) }}"
                                        class="rounded-md p-2 text-gray-500 transition hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300 data-loading:animate-pulse">
                                        <i data-lucide="pencil" class="h-5 w-5" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" x-on:click="$dispatch('open-modal', { name: 'patient-delete', id: @js($patient->phone), label: @js($patient->full_name) })"
                                        aria-label="{{ __('Supprimer :name', ['name' => $patient->full_name]) }}"
                                        class="rounded-md p-2 text-gray-500 transition hover:bg-accent-50 hover:text-accent-700 dark:text-gray-400 dark:hover:bg-accent-900/30 dark:hover:text-accent-300">
                                        <i data-lucide="trash-2" class="h-5 w-5" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </article>
                        @empty
                            <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('Aucun patient ne correspond à votre recherche.') }}
                            </p>
                        @endforelse
                    </div>

                    <div class="hidden overflow-x-auto md:block" wire:loading.class="opacity-60"
                        wire:target="search,previousPage,nextPage">
                        <table class="w-full min-w-[850px] text-left">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Patient') }}</th>
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Coordonnées') }}</th>
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Date de naissance') }}</th>
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Âge') }}</th>
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Genre') }}</th>
                                    <th
                                        class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($this->paginatedPatients as $patient)
                                    <tr wire:key="patient-{{ $patient->id }}"
                                        class="transition hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <div
                                                    class="flex h-9 w-9 items-center justify-center rounded-full bg-primary-100 text-xs font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                                                    {{ collect(explode(' ', $patient->full_name))->map(fn($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                                                </div>
                                                <span class="text-sm font-medium text-gray-900 dark:text-white">
                                                    {{ $patient->full_name }}</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <p class="text-sm text-gray-800 dark:text-gray-200">{{ $patient->phone }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                {{ $patient->email ?: __('Non renseigné') }}</p>
                                        </td>
                                        <td
                                            class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                            {{ $patient->birth_date?->format('d/m/Y') ?? '—' }}</td>
                                        <td
                                            class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                                            {{ $patient->age === null ? '—' : __(':age ans', ['age' => $patient->age]) }}
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                            {{ $patient->gender?->label() ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <div class="flex justify-end gap-1">
                                                <button type="button"
                                                    x-on:click="$dispatch('open-modal', 'patient-form'); $wire.editPatient(@js($patient->phone))"
                                                    title="{{ __('Modifier le patient') }}"
                                                    aria-label="{{ __('Modifier :name', ['name' => $patient->full_name]) }}"
                                                    class="rounded-md p-2 text-gray-500 transition hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300 data-loading:animate-pulse">
                                                    <i data-lucide="pencil" class="h-5 w-5" aria-hidden="true"></i>
                                                </button>
                                                <button type="button"
                                                    x-on:click="$dispatch('open-modal', { name: 'patient-delete', id: @js($patient->phone), label: @js($patient->full_name) })"
                                                    title="{{ __('Supprimer le patient') }}"
                                                    aria-label="{{ __('Supprimer :name', ['name' => $patient->full_name]) }}"
                                                    class="rounded-md p-2 text-gray-500 transition hover:bg-accent-50 hover:text-accent-700 dark:text-gray-400 dark:hover:bg-accent-900/30 dark:hover:text-accent-300">
                                                    <i data-lucide="trash-2" class="h-5 w-5" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6"
                                            class="px-6 py-12 text-center text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('Aucun patient ne correspond à votre recherche.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div
                        class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            @if ($this->paginatedPatients->total() > 0)
                                {{ __('Affichage de :first à :last sur :total patients', [
                                    'first' => $this->paginatedPatients->firstItem(),
                                    'last' => $this->paginatedPatients->lastItem(),
                                    'total' => $this->paginatedPatients->total(),
                                ]) }}
                            @else
                                {{ __('Aucun patient affiché') }}
                            @endif
                        </p>
                        <div class="flex items-center gap-2">
                            <button wire:click="previousPage" @disabled($this->paginatedPatients->onFirstPage())
                                wire:loading.attr="disabled" wire:target="previousPage,nextPage"
                                class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                <span class="inline-flex items-center gap-1"><i data-lucide="chevron-left"
                                        class="h-4 w-4"></i><span
                                        class="hidden sm:inline">{{ __('Précédent') }}</span></span>
                            </button>
                            <span class="px-2 text-sm text-gray-600 dark:text-gray-300">
                                {{ $this->paginatedPatients->currentPage() }}
                                / {{ max(1, $this->paginatedPatients->lastPage()) }}</span>
                            <button wire:click="nextPage" @disabled(!$this->paginatedPatients->hasMorePages()) wire:loading.attr="disabled"
                                wire:target="previousPage,nextPage"
                                class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                <span class="inline-flex items-center gap-1"><span
                                        class="hidden sm:inline">{{ __('Suivant') }}</span><i
                                        data-lucide="chevron-right" class="h-4 w-4"></i></span>
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </main>

        <x-modal name="patient-form" max-width="2xl" :reset-on-close="true" :centered="true" wire:key="patient-form-modal">
            <div wire:loading.flex wire:target="prepareCreate,editPatient" class="w-full p-6"
                role="status" aria-label="{{ __('Loading patient form') }}">
                <div class="animate-pulse space-y-4" aria-hidden="true">
                    <div class="h-6 w-1/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                    <div class="h-4 w-2/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                    <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                    <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                    <div class="h-24 rounded bg-gray-200 dark:bg-gray-700"></div>
                </div>
            </div>
            <div wire:loading.remove wire:target="prepareCreate,editPatient" class="w-full"
                role="dialog" aria-modal="true" aria-labelledby="patient-form-title">
                    <form wire:submit="savePatient">
                        <div
                            class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                            <h2 id="patient-form-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                                {{ $editingPhone === null ? __('Ajouter un patient') : __('Modifier le patient') }}
                            </h2>
                            <button type="button" x-on:click="$dispatch('close')" aria-label="{{ __('Fermer') }}"
                                class="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700">
                                <i data-lucide="x" class="h-5 w-5" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="grid gap-4 p-6 sm:grid-cols-2">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('Prénom') }}
                                <input wire:model="form.first_name" type="text" autocomplete="given-name"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.first_name')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('Nom') }}
                                <input wire:model="form.last_name" type="text" autocomplete="family-name"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.last_name')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('Téléphone') }}
                                <input wire:model="form.phone" type="tel" autocomplete="tel"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.phone')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('E-mail (facultatif)') }}
                                <input wire:model="form.email" type="email" autocomplete="email"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.email')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('Date de naissance') }}
                                <input wire:model="form.birth_date" type="date" max="{{ now()->toDateString() }}"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.birth_date')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ __('Genre') }}
                                <select wire:model="form.gender"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                    <option value="">{{ __('Non renseigné') }}</option>
                                    <option value="female">{{ __('Femme') }}</option>
                                    <option value="male">{{ __('Homme') }}</option>
                                </select>
                                @error('form.gender')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 sm:col-span-2">
                                {{ __('Adresse') }}
                                <input wire:model="form.address" type="text" autocomplete="street-address"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                                @error('form.address')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 sm:col-span-2">
                                {{ __('Notes') }}
                                <textarea wire:model="form.notes" rows="3"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white"></textarea>
                                @error('form.notes')
                                    <span class="mt-1 block text-xs text-accent-700">{{ $message }}</span>
                                @enderror
                            </label>
                        </div>
                        <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                            <button type="button" x-on:click="$dispatch('close')"
                                class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                {{ __('Annuler') }}
                            </button>
                            <button type="submit" @disabled(!$formReady) wire:loading.attr="disabled"
                                wire:target="prepareCreate,editPatient,savePatient"
                                class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60 data-loading:opacity-60">
                                <span wire:loading.remove wire:target="savePatient">{{ __('Enregistrer') }}</span>
                                <span wire:loading wire:target="savePatient">{{ __('Enregistrement…') }}</span>
                            </button>
                        </div>
                    </form>
            </div>
        </x-modal>

        <x-modal name="patient-delete" max-width="md" :reset-on-close="true" :centered="true" wire:key="patient-delete-modal">
            <section role="dialog" aria-modal="true" aria-labelledby="delete-patient-title" class="w-full p-6">
                    <h2 id="delete-patient-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                        {{ __('Supprimer ce patient ?') }}
                    </h2>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        {{ __('Le dossier de') }} <span x-text="payload.label"></span> {{ __('sera supprimé.') }}
                    </p>
                    <div class="mt-6 flex justify-end gap-3">
                        <button type="button" x-on:click="$dispatch('close')"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            {{ __('Annuler') }}
                        </button>
                        <button type="button" x-on:click="$wire.deletePatient(payload.id)" wire:loading.attr="disabled"
                            wire:target="deletePatient"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
                            <span wire:loading.remove wire:target="deletePatient">{{ __('Supprimer') }}</span>
                            <span wire:loading wire:target="deletePatient">{{ __('Suppression…') }}</span>
                        </button>
                    </div>
            </section>
        </x-modal>
    </div>
