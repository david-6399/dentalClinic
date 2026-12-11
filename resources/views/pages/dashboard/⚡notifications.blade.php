<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $filter = 'all';

    public function mount(): void
    {
        if (! in_array($this->filter, ['all', 'unread'], true)) {
            $this->filter = 'all';
        }
    }

    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        return auth()->user()
            ->notifications()
            ->when($this->filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate(15);
    }

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'unread'], true)) {
            abort(404);
        }

        $this->filter = $filter;
        $this->resetPage();
    }

    public function markAsRead(string $id): void
    {
        auth()->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function visitNotification(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? route('dashboard.notifications');
        $url = is_string($url) ? $url : route('dashboard.notifications');
        $path = parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($path)
            || ! str_starts_with($path, '/dashboard')
            || (is_string($host) && $host !== request()->getHost())) {
            $url = route('dashboard.notifications');
        } else {
            $query = parse_url($url, PHP_URL_QUERY);
            $url = $path.($query ? '?'.$query : '');
        }

        $this->redirect($url, navigate: true);
    }

    public function render()
    {
        return $this->view()->layout('layouts::dashboard');
    }
};
?>

<main class="min-w-0 flex-1 overflow-y-auto p-4 sm:p-6">
    <div class="mx-auto w-full max-w-5xl space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-primary-600 dark:text-primary-400">{{ __('Tableau de bord') }}</p>
                <h1 class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ __('Notifications') }}</h1>
            </div>
            <button type="button" wire:click="markAllAsRead"
                class="rounded-lg border border-accent-200 px-4 py-2 text-sm font-medium text-accent-700 hover:bg-accent-50 dark:border-accent-800 dark:text-accent-300 dark:hover:bg-accent-950/30">
                {{ __('Tout marquer comme lu') }}
            </button>
        </div>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
            <div class="flex gap-2 border-b border-gray-200 p-4 dark:border-gray-700">
                <button type="button" wire:click="setFilter('all')"
                    @class([
                        'rounded-lg px-3 py-2 text-sm font-medium',
                        'bg-primary-600 text-white' => $filter === 'all',
                        'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' => $filter !== 'all',
                    ])>{{ __('Toutes') }}</button>
                <button type="button" wire:click="setFilter('unread')"
                    @class([
                        'rounded-lg px-3 py-2 text-sm font-medium',
                        'bg-primary-600 text-white' => $filter === 'unread',
                        'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' => $filter !== 'unread',
                    ])>{{ __('Non lues') }}</button>
            </div>

            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($this->notifications as $notification)
                    <button type="button" wire:key="notification-{{ $notification->id }}"
                        wire:click="visitNotification('{{ $notification->id }}')"
                        @class([
                            'flex w-full items-start gap-4 px-4 py-4 text-left transition hover:bg-primary-50 dark:hover:bg-primary-950/20 sm:px-6',
                            'bg-accent-50/60 dark:bg-accent-950/20' => $notification->read_at === null,
                        ])>
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-900/50 dark:text-primary-300">
                            <i data-lucide="{{ $notification->data['icon'] ?? 'bell' }}" class="h-5 w-5"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">
                                {{ $notification->data['title'] ?? __('Notification') }}
                            </h2>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $notification->data['body'] ?? '' }}</p>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                {{ $notification->created_at->locale('fr')->diffForHumans() }}
                            </p>
                        </div>
                        @if ($notification->read_at === null)
                            <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-primary-600" aria-label="{{ __('Unread') }}"></span>
                        @endif
                    </button>
                @empty
                    <p class="px-4 py-14 text-center text-sm text-gray-500 dark:text-gray-400">
                        {{ __('Aucune notification') }}
                    </p>
                @endforelse
            </div>

            @if ($this->notifications->hasPages())
                <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-700">
                    {{ $this->notifications->links() }}
                </div>
            @endif
        </section>
    </div>
</main>
