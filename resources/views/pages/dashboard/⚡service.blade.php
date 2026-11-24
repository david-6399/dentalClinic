<?php

use App\Livewire\Forms\CatalogServiceForm;
use App\Models\Service as CatalogServiceModel;
use App\Services\CatalogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public string $activeFilter = '';

    #[Locked]
    public bool $formReady = false;

    public CatalogServiceForm $form;

    #[Computed]
    public function paginatedServices(): LengthAwarePaginator
    {
        return app(CatalogService::class)->paginate([
            'search' => $this->search,
            'active' => match ($this->activeFilter) {
                'active' => true,
                'inactive' => false,
                default => null,
            },
            'per_page' => 8,
        ]);
    }

    #[Computed]
    public function formDoctors(): Collection
    {
        return app(CatalogService::class)->doctorsForForm($this->form->serviceId);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActiveFilter(): void
    {
        $this->resetPage();
    }

    public function prepareCreate(): void
    {
        $this->resetForm();
        $this->formReady = true;
    }

    public function editService(int $id, CatalogService $catalog): void
    {
        $this->resetForm();
        $this->form->setService($catalog->find($id));
        $this->formReady = true;
    }

    public function saveService(CatalogService $catalog): void
    {
        if (! $this->formReady) {
            throw new \LogicException('The service form is not ready.');
        }

        $data = $this->form->validate();

        if (($data['description'] ?? null) === '') {
            $data['description'] = null;
        }

        if (($data['price'] ?? null) === '') {
            $data['price'] = null;
        }

        try {
            if ($this->form->serviceId === null) {
                $catalog->create($data);
                $message = __('Service créé avec succès.');
            } else {
                $catalog->update($catalog->find($this->form->serviceId), $data);
                $message = __('Service modifié avec succès.');
            }
        } catch (QueryException $exception) {
            report($exception);
            $this->dispatch('service-notification', message: __('Impossible d’enregistrer le service. Vérifiez les informations puis réessayez.'));

            return;
        }

        $this->resetForm();
        $this->dispatch('close-modal', name: 'service-form');
        $this->resetPage();
        $this->dispatch('service-notification', message: $message);
    }

    public function toggleService(int $id, CatalogService $catalog): void
    {
        try {
            $service = $catalog->toggleActive($catalog->find($id));
        } catch (QueryException $exception) {
            report($exception);
            $this->dispatch('service-notification', message: __('Impossible de modifier le statut du service.'));

            return;
        }

        $this->dispatch('service-notification', message: $service->is_active
            ? __('Service activé.')
            : __('Service désactivé.'));
    }

    public function deleteService(int $id, CatalogService $catalog): void
    {
        try {
            $catalog->delete($catalog->find($id));
        } catch (QueryException $exception) {
            report($exception);
            $this->dispatch('service-notification', message: __('Impossible de supprimer le service.'));

            return;
        }

        $this->dispatch('close-modal', name: 'service-delete');
        $this->resetPage();
        $this->dispatch('service-notification', message: __('Service supprimé avec succès.'));
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->form->reset();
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
        x-on:service-notification.window="message = $event.detail.message; visible = true; clearTimeout(timeout); timeout = setTimeout(() => visible = false, 3500)"
        x-show="visible" x-transition x-cloak role="status"
        class="fixed right-4 top-4 z-[60] rounded-lg bg-primary-700 px-4 py-3 text-sm font-medium text-white shadow-lg">
        <span x-text="message"></span>
    </div>

    <main class="min-w-0 flex-1 overflow-y-auto p-4 sm:p-6">
        <div class="mx-auto w-full max-w-7xl space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('Catalogue des soins') }}</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        {{ __('Gérez les soins, les tarifs et les praticiens associés.') }}
                    </p>
                </div>
                <button type="button" x-on:click="$dispatch('open-modal', 'service-form'); $wire.prepareCreate()"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 sm:w-auto">
                    <i data-lucide="plus" class="h-4 w-4" aria-hidden="true"></i>
                    {{ __('Ajouter un soin') }}
                </button>
            </div>

            <section
                class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800"
                aria-label="{{ __('Liste des soins') }}">
                <div
                    class="flex flex-col gap-4 border-b border-gray-200 p-4 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Tous les soins') }}</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __(':count soins', ['count' => $this->paginatedServices->total()]) }}
                        </p>
                    </div>
                    <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:items-center">
                        <label class="relative block w-full sm:w-64">
                            <span class="sr-only">{{ __('Rechercher des soins') }}</span>
                            <i data-lucide="search"
                                class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"></i>
                            <input wire:model.live.debounce.300ms="search" type="search"
                                placeholder="{{ __('Rechercher un soin') }}"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm text-gray-900 placeholder:text-gray-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        </label>
                        <select wire:model.live="activeFilter" aria-label="{{ __('Filtrer par statut') }}"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white sm:w-auto">
                            <option value="">{{ __('Tous les statuts') }}</option>
                            <option value="active">{{ __('Actifs') }}</option>
                            <option value="inactive">{{ __('Inactifs') }}</option>
                        </select>
                    </div>
                </div>

                <div wire:loading.class="opacity-60" wire:target="search,activeFilter,previousPage,nextPage">
                    <div class="space-y-3 p-4 md:hidden">
                        @forelse ($this->paginatedServices as $service)
                            <article wire:key="service-mobile-{{ $service->id }}"
                                class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h4 class="truncate text-sm font-semibold text-gray-900 dark:text-white">
                                            {{ $service->name }}</h4>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            {{ __(':duration min', ['duration' => $service->duration_minutes]) }}
                                        </p>
                                    </div>
                                    <button type="button" wire:click="toggleService({{ $service->id }})"
                                        aria-pressed="{{ $service->is_active ? 'true' : 'false' }}"
                                        class="shrink-0 rounded-full px-2 py-1 text-xs font-medium {{ $service->is_active ? 'bg-primary-50 text-primary-700 dark:bg-primary-900/40 dark:text-primary-200' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300' }}">
                                        {{ $service->is_active ? __('Actif') : __('Inactif') }}
                                    </button>
                                </div>
                                @if ($service->description)
                                    <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $service->description }}</p>
                                @endif
                                <div class="mt-3 flex flex-wrap gap-1">
                                    @foreach ($service->doctors as $doctor)
                                        <span wire:key="service-{{ $service->id }}-doctor-{{ $doctor->id }}"
                                            class="rounded-full px-2 py-1 text-xs font-medium {{ $doctor->trashed() || ! $doctor->is_active ? 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' : 'bg-accent-50 text-accent-700 dark:bg-accent-900/30 dark:text-accent-200' }}">
                                            {{ $doctor->name }}
                                            @if ($doctor->trashed())
                                                <span>{{ __('Archived') }}</span>
                                            @elseif (! $doctor->is_active)
                                                <span>{{ __('Inactive') }}</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                                <div class="mt-4 flex items-end justify-between gap-3 border-t border-gray-100 pt-3 dark:border-gray-700">
                                    <div>
                                        <p class="text-base font-semibold text-gray-900 dark:text-white">
                                            {{ $service->price === null ? __('Sur devis') : number_format($service->price, 0, ',', ' ').' DA' }}
                                        </p>
                                    </div>
                                    <div class="flex gap-1">
                                        <button type="button" x-on:click="$dispatch('open-modal', 'service-form'); $wire.editService({{ $service->id }})"
                                            aria-label="{{ __('Modifier :name', ['name' => $service->name]) }}"
                                            class="rounded-md p-2 text-gray-500 hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300 data-loading:animate-pulse">
                                            <i data-lucide="pencil" class="h-5 w-5" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" x-on:click="$dispatch('open-modal', { name: 'service-delete', id: {{ $service->id }}, label: @js($service->name) })"
                                            aria-label="{{ __('Supprimer :name', ['name' => $service->name]) }}"
                                            class="rounded-md p-2 text-gray-500 hover:bg-accent-50 hover:text-accent-700 dark:text-gray-400 dark:hover:bg-accent-900/30 dark:hover:text-accent-300">
                                            <i data-lucide="trash-2" class="h-5 w-5" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('Aucun soin ne correspond à votre recherche.') }}
                            </p>
                        @endforelse
                    </div>

                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full min-w-[900px] text-left">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Soin') }}</th>
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Durée') }}</th>
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Tarif') }}</th>
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Praticiens') }}</th>
                                    <th class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Statut') }}</th>
                                    <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                        {{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($this->paginatedServices as $service)
                                    <tr wire:key="service-{{ $service->id }}"
                                        class="transition hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                        <td class="px-6 py-4">
                                            <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $service->name }}</p>
                                            @if ($service->description)
                                                <p class="mt-1 max-w-md truncate text-xs text-gray-500 dark:text-gray-400">
                                                    {{ $service->description }}</p>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                                            {{ __(':duration min', ['duration' => $service->duration_minutes]) }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900 dark:text-white">
                                            {{ $service->price === null ? __('Sur devis') : number_format($service->price, 0, ',', ' ').' DA' }}</td>
                                        <td class="px-6 py-4">
                                            <div class="flex max-w-sm flex-wrap gap-1">
                                                @foreach ($service->doctors as $doctor)
                                                    <span wire:key="service-{{ $service->id }}-doctor-{{ $doctor->id }}"
                                                        class="rounded-full px-2 py-1 text-xs font-medium {{ $doctor->trashed() || ! $doctor->is_active ? 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' : 'bg-accent-50 text-accent-700 dark:bg-accent-900/30 dark:text-accent-200' }}">
                                                        {{ $doctor->name }}
                                                        @if ($doctor->trashed())
                                                            <span>{{ __('Archived') }}</span>
                                                        @elseif (! $doctor->is_active)
                                                            <span>{{ __('Inactive') }}</span>
                                                        @endif
                                                    </span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <button type="button" wire:click="toggleService({{ $service->id }})"
                                                wire:loading.attr="disabled" wire:target="toggleService({{ $service->id }})"
                                                aria-pressed="{{ $service->is_active ? 'true' : 'false' }}"
                                                class="rounded-full px-2.5 py-1 text-xs font-medium transition {{ $service->is_active ? 'bg-primary-50 text-primary-700 hover:bg-primary-100 dark:bg-primary-900/40 dark:text-primary-200 dark:hover:bg-primary-900/60' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600' }}">
                                                {{ $service->is_active ? __('Actif') : __('Inactif') }}
                                            </button>
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4">
                                            <div class="flex justify-end gap-1">
                                                <button type="button" x-on:click="$dispatch('open-modal', 'service-form'); $wire.editService({{ $service->id }})"
                                                    aria-label="{{ __('Modifier :name', ['name' => $service->name]) }}"
                                                    class="rounded-md p-2 text-gray-500 hover:bg-primary-50 hover:text-primary-700 dark:text-gray-400 dark:hover:bg-primary-950/50 dark:hover:text-primary-300 data-loading:animate-pulse">
                                                    <i data-lucide="pencil" class="h-5 w-5" aria-hidden="true"></i>
                                                </button>
                                                <button type="button" x-on:click="$dispatch('open-modal', { name: 'service-delete', id: {{ $service->id }}, label: @js($service->name) })"
                                                    aria-label="{{ __('Supprimer :name', ['name' => $service->name]) }}"
                                                    class="rounded-md p-2 text-gray-500 hover:bg-accent-50 hover:text-accent-700 dark:text-gray-400 dark:hover:bg-accent-900/30 dark:hover:text-accent-300">
                                                    <i data-lucide="trash-2" class="h-5 w-5" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-12 text-center text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('Aucun soin ne correspond à votre recherche.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        @if ($this->paginatedServices->total() > 0)
                            {{ __('Affichage de :first à :last sur :total soins', [
                                'first' => $this->paginatedServices->firstItem(),
                                'last' => $this->paginatedServices->lastItem(),
                                'total' => $this->paginatedServices->total(),
                            ]) }}
                        @else
                            {{ __('Aucun soin affiché') }}
                        @endif
                    </p>
                    <div class="flex items-center gap-2">
                        <button wire:click="previousPage" @disabled($this->paginatedServices->onFirstPage())
                            wire:loading.attr="disabled" wire:target="previousPage,nextPage"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="inline-flex items-center gap-1"><i data-lucide="chevron-left" class="h-4 w-4"></i>
                                <span class="hidden sm:inline">{{ __('Précédent') }}</span></span>
                        </button>
                        <span class="px-2 text-sm text-gray-600 dark:text-gray-300">
                            {{ $this->paginatedServices->currentPage() }} / {{ max(1, $this->paginatedServices->lastPage()) }}
                        </span>
                        <button wire:click="nextPage" @disabled(!$this->paginatedServices->hasMorePages())
                            wire:loading.attr="disabled" wire:target="previousPage,nextPage"
                            class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            <span class="inline-flex items-center gap-1"><span class="hidden sm:inline">{{ __('Suivant') }}</span>
                                <i data-lucide="chevron-right" class="h-4 w-4"></i></span>
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <x-modal name="service-form" max-width="xl" :reset-on-close="true" :centered="true" wire:key="service-form-modal">
        <div wire:loading.flex wire:target="prepareCreate,editService" class="w-full p-6"
            role="status" aria-label="{{ __('Loading service form') }}">
            <div class="animate-pulse w-full space-y-4" aria-hidden="true">
                <div class="h-6 w-1/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-4 w-2/3 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-10 rounded bg-gray-200 dark:bg-gray-700"></div>
                <div class="h-24 rounded bg-gray-200 dark:bg-gray-700"></div>
            </div>
        </div>

        <section wire:loading.remove wire:target="prepareCreate,editService"
            class="max-h-[90vh] w-full overflow-y-auto p-5 sm:p-6"
            role="dialog" aria-modal="true" aria-labelledby="service-form-title">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="service-form-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                            {{ $form->serviceId === null ? __('Ajouter un soin') : __('Modifier le soin') }}
                        </h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('Renseignez le soin et les praticiens concernés.') }}
                        </p>
                    </div>
                    <button type="button" x-on:click="$dispatch('close')" aria-label="{{ __('Fermer') }}"
                        class="rounded-md p-1 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700">
                        <i data-lucide="x" class="h-5 w-5" aria-hidden="true"></i>
                    </button>
                </div>

                <form wire:submit="saveService" class="space-y-4">
                    <div>
                        <label for="service-name" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('Nom du soin') }}
                        </label>
                        <input id="service-name" wire:model="form.name" type="text"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white">
                        @error('form.name') <p class="mt-1 text-sm text-accent-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="service-description" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('Description') }}
                        </label>
                        <textarea id="service-description" wire:model="form.description" rows="3"
                            class="w-full resize-y rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/20 dark:border-gray-600 dark:bg-gray-900 dark:text-white"></textarea>
                        @error('form.description') <p class="mt-1 text-sm text-accent-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="service-duration" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ __('Durée (minutes)') }}
                            </label>
                            <input id="service-duration" wire:model="form.duration_minutes" type="number" min="5" max="480">
                            @error('form.duration_minutes') <p class="mt-1 text-sm text-accent-700">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="service-price" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ __('Tarif (DA, facultatif)') }}
                            </label>
                            <input id="service-price" wire:model="form.price" type="number" min="0" step="1">
                            @error('form.price') <p class="mt-1 text-sm text-accent-700">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <fieldset>
                        <legend class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ __('Praticiens actifs et liens existants') }}
                        </legend>
                        <div class="max-h-48 space-y-2 overflow-y-auto rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            @forelse ($this->formDoctors as $doctor)
                                <label wire:key="form-doctor-{{ $doctor->id }}"
                                    class="flex items-center gap-2 text-sm {{ $doctor->is_active && ! $doctor->trashed() ? 'text-gray-700 dark:text-gray-200' : 'text-gray-400 dark:text-gray-500' }}">
                                    <input wire:model="form.doctor_ids" type="checkbox" value="{{ $doctor->id }}"
                                        @disabled(! $doctor->is_active || $doctor->trashed())
                                        class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 disabled:opacity-50">
                                    <span>{{ $doctor->name }}</span>
                                    @if ($doctor->trashed())
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500 dark:bg-gray-700 dark:text-gray-400">{{ __('Archived') }}</span>
                                    @elseif (! $doctor->is_active)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500 dark:bg-gray-700 dark:text-gray-400">{{ __('Inactive') }}</span>
                                    @endif
                                </label>
                            @empty
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Aucun praticien actif disponible.') }}
                                </p>
                            @endforelse
                        </div>
                        @error('form.doctor_ids')
                            <p class="mt-1 text-sm font-medium text-accent-700" role="alert">{{ $message }}</p>
                        @enderror
                        @error('form.doctor_ids.*')
                            <p class="mt-1 text-sm font-medium text-accent-700" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>
                    <div class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700">
                        <button type="button" x-on:click="$dispatch('close')"
                            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                            {{ __('Annuler') }}
                        </button>
                        <button type="submit" @disabled(!$formReady) wire:loading.attr="disabled"
                            wire:target="prepareCreate,editService,saveService"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60 data-loading:opacity-60">
                            <span wire:loading.remove wire:target="saveService">{{ __('Enregistrer') }}</span>
                            <span wire:loading wire:target="saveService">{{ __('Enregistrement…') }}</span>
                        </button>
                    </div>
                </form>
        </section>
    </x-modal>

    <x-modal name="service-delete" max-width="md" :reset-on-close="true" :centered="true" wire:key="service-delete-modal">
        <section role="dialog" aria-modal="true" aria-labelledby="service-delete-title" class="w-full p-6">
                <h2 id="service-delete-title" class="text-lg font-semibold text-gray-900 dark:text-white">
                    {{ __('Supprimer ce soin ?') }}
                </h2>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                    {{ __('Le soin «') }} <span x-text="payload.label"></span> {{ __('» sera supprimé.') }}
                </p>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" x-on:click="$dispatch('close')"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                        {{ __('Annuler') }}
                    </button>
                    <button type="button" x-on:click="$wire.deleteService(payload.id)" wire:loading.attr="disabled"
                        wire:target="deleteService"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
                        <span wire:loading.remove wire:target="deleteService">{{ __('Supprimer') }}</span>
                        <span wire:loading wire:target="deleteService">{{ __('Suppression…') }}</span>
                    </button>
                </div>
        </section>
    </x-modal>
</div>
