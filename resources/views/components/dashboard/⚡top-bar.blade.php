<?php

use App\Services\GlobalSearchService;
use Carbon\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    public int $unreadNotificationsCount = 0;

    #[Locked]
    public array $latestNotifications = [];

    public function mount(): void
    {
        $this->refreshUnreadCount();
        $this->refreshLatestNotifications();
    }

    #[Computed]
    public function searchResults(): array
    {
        return app(GlobalSearchService::class)->search($this->search);
    }

    public function refreshUnreadCount(): void
    {
        $this->unreadNotificationsCount = auth()->user()->unreadNotifications()->count();
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->refreshUnreadCount();
        $this->refreshLatestNotifications();
    }

    public function visitNotification(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $this->refreshUnreadCount();
        $this->refreshLatestNotifications();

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

    private function refreshLatestNotifications(): void
    {
        $this->latestNotifications = auth()->user()
            ->notifications()
            ->latest()
            ->limit(10)
            ->get()
            ->map(static fn ($notification): array => [
                'id' => $notification->id,
                'title' => $notification->data['title'] ?? __('Notification'),
                'body' => $notification->data['body'] ?? '',
                'icon' => $notification->data['icon'] ?? 'bell',
                'created_at' => Carbon::parse($notification->created_at)->toIso8601String(),
                'read' => $notification->read_at !== null,
            ])
            ->all();
    }
};
?>

<div>
    <header class="border-b border-gray-200 bg-white px-6 py-3 dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center justify-between">
            <div class="flex items-center space-x-4">
                <button onclick="toggleSidebar()"
                    class="md:hidden p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800">
                    <i data-lucide="menu" class="w-5 h-5 text-gray-600 dark:text-gray-400"></i>
                </button>

                @if (auth()->check() && auth()->user()->hasAnyRole(['admin', 'receptionist', 'doctor']))
                    <div class="relative hidden sm:block" x-data="{ open: false, activeIndex: -1 }"
                        x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); $refs.search.focus(); open = true; }"
                        x-on:keydown.escape.window="open = false; activeIndex = -1"
                        x-on:keydown.arrow-down.prevent="const items = $refs.results?.querySelectorAll('[data-search-result]') ?? []; activeIndex = Math.min(activeIndex + 1, items.length - 1); items[activeIndex]?.focus()"
                        x-on:keydown.arrow-up.prevent="const items = $refs.results?.querySelectorAll('[data-search-result]') ?? []; activeIndex = activeIndex <= 0 ? items.length - 1 : activeIndex - 1; items[activeIndex]?.focus()"
                        x-on:keydown.enter.prevent="const items = $refs.results?.querySelectorAll('[data-search-result]') ?? []; const item = items[activeIndex] ?? items[0]; item?.click()"
                        x-on:click.outside="open = false; activeIndex = -1">
                        <label for="dashboard-global-search" class="sr-only">{{ __('Search patients, appointments, doctors, services') }}</label>
                        <i data-lucide="search"
                            class="absolute left-3 top-1/2 z-10 h-4 w-4 -translate-y-1/2 text-gray-400"></i>
                        <input id="dashboard-global-search" x-ref="search" type="search"
                            wire:model.live.debounce.300ms="search"
                            x-on:focus="open = true"
                            x-on:input="open = true; activeIndex = -1"
                            placeholder="{{ __('Search patients, appointments...') }}"
                            aria-label="{{ __('Search patients, appointments, doctors, services') }}"
                            aria-controls="dashboard-search-results" role="combobox" aria-autocomplete="list"
                            x-bind:aria-expanded="open"
                            class="w-80 rounded-lg border border-gray-200 bg-gray-50 py-2 pl-10 pr-4 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800" />

                        <div x-cloak x-show="open && $wire.search.trim().length >= 2"
                            class="absolute left-0 z-50 mt-2 w-[min(34rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-800"
                            wire:loading.attr="data-loading" wire:target="search">
                            <div wire:loading wire:target="search"
                                class="px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                {{ __('Searching...') }}
                            </div>
                            <div wire:loading.remove wire:target="search" id="dashboard-search-results" x-ref="results"
                                role="listbox">
                                @php($searchResults = $this->searchResults)
                                @php($searchResultIndex = 0)
                                @php($searchHeadings = [
                                    'patients' => __('Patients'),
                                    'appointments' => __('Appointments'),
                                    'doctors' => __('Doctors'),
                                    'services' => __('Services'),
                                ])
                                @foreach ($searchHeadings as $group => $heading)
                                    @if (count($searchResults[$group] ?? []) > 0)
                                        <section aria-label="{{ $heading }}">
                                            <h2 class="border-b border-gray-100 px-4 py-2 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                                {{ $heading }}
                                            </h2>
                                            @foreach ($searchResults[$group] as $result)
                                                <a href="{{ $result['url'] }}" wire:navigate
                                                    x-on:click="open = false"
                                                    data-search-result="{{ $searchResultIndex }}"
                                                    x-bind:class="{ 'bg-primary-50 dark:bg-primary-900/30': activeIndex === {{ $searchResultIndex }} }"
                                                    role="option" tabindex="-1"
                                                    class="flex items-start gap-3 px-4 py-3 text-left transition hover:bg-primary-50 dark:hover:bg-primary-900/30">
                                                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-900/50 dark:text-primary-300">
                                                        <i data-lucide="{{ $result['icon'] }}" class="h-4 w-4"></i>
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-white">{{ $result['title'] }}</span>
                                                        @if ($result['subtitle'] !== '')
                                                            <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">{{ $result['subtitle'] }}</span>
                                                        @endif
                                                    </span>
                                                </a>
                                                @php($searchResultIndex++)
                                            @endforeach
                                        </section>
                                    @endif
                                @endforeach

                                @if (collect($searchResults)->flatten(1)->isEmpty())
                                    <p class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                        {{ __('No result for :term', ['term' => $search]) }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <div class="flex items-center space-x-4">
                <button onclick="toggleTheme()"
                    class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 transition-colors">
                    <i data-lucide="sun" class="w-5 h-5 text-gray-600 dark:text-gray-400 dark:hidden"></i>
                    <i data-lucide="moon" class="w-5 h-5 text-gray-600 dark:text-gray-400 hidden dark:block"></i>
                </button>

                <div x-data="{ open: false }" class="relative">
                    <button type="button" x-on:click="open = !open" x-on:keydown.escape.window="open = false"
                        aria-label="{{ __('Notifications') }}" aria-haspopup="true" x-bind:aria-expanded="open"
                        class="relative rounded-lg p-2 transition-colors hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 dark:hover:bg-gray-800">
                        <i data-lucide="bell" class="h-5 w-5 text-gray-600 dark:text-gray-400"></i>
                        @if ($unreadNotificationsCount > 0)
                            <span wire:poll.30s.visible="refreshUnreadCount"
                                class="absolute -right-2 -top-1 min-w-5 rounded-full bg-accent-600 px-1 text-center text-[10px] font-bold leading-5 text-white">
                                {{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}
                            </span>
                        @else
                            <span wire:poll.30s.visible="refreshUnreadCount" class="sr-only"></span>
                        @endif
                    </button>

                    <div x-cloak x-show="open" x-on:click.outside="open = false"
                        x-transition.origin.top.right
                        class="absolute right-0 z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-800">
                        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                            <h2 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Notifications') }}</h2>
                            <button type="button" wire:click="markAllAsRead"
                                class="text-xs font-medium text-primary-700 hover:text-primary-900 dark:text-primary-300 dark:hover:text-primary-200">
                                {{ __('Tout marquer comme lu') }}
                            </button>
                        </div>
                        <div class="max-h-[min(24rem,60vh)] overflow-y-auto">
                            @forelse ($latestNotifications as $notification)
                                <button type="button" wire:key="top-notification-{{ $notification['id'] }}"
                                    wire:click="visitNotification('{{ $notification['id'] }}')"
                                    @class([
                                        'flex w-full items-start gap-3 border-b border-gray-100 px-4 py-3 text-left transition hover:bg-primary-50 dark:border-gray-700 dark:hover:bg-primary-950/30',
                                        'bg-accent-50/70 dark:bg-accent-950/20' => ! $notification['read'],
                                    ])>
                                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-900/50 dark:text-primary-300">
                                        <i data-lucide="{{ $notification['icon'] }}" class="h-4 w-4"></i>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-gray-900 dark:text-white">{{ $notification['title'] }}</span>
                                        <span class="mt-0.5 block text-xs text-gray-600 dark:text-gray-300">{{ $notification['body'] }}</span>
                                        <span class="mt-1 block text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ \Carbon\Carbon::parse($notification['created_at'])->locale('fr')->diffForHumans() }}
                                        </span>
                                    </span>
                                    @if (! $notification['read'])
                                        <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-primary-600" aria-label="{{ __('Unread') }}"></span>
                                    @endif
                                </button>
                            @empty
                                <p class="px-4 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Aucune notification') }}
                                </p>
                            @endforelse
                        </div>
                        <a href="{{ route('dashboard.notifications') }}" wire:navigate x-on:click="open = false"
                            class="block border-t border-gray-200 px-4 py-3 text-center text-sm font-semibold text-primary-700 hover:bg-primary-50 dark:border-gray-700 dark:text-primary-300 dark:hover:bg-primary-950/30">
                            {{ __('Tout afficher') }}
                        </a>
                    </div>
                </div>

                <a href="{{ route('dashboard.profile') }}"
                    aria-label="View profile for {{ auth()->user()->name }}"
                    class="flex items-center space-x-3 rounded-lg p-1 transition-colors hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 dark:hover:bg-gray-800 px-4 py-2">
                    <div class="w-8 h-8 bg-primary-500 rounded-full flex items-center justify-center">
                        <span class="text-white text-sm font-medium">{{ collect(explode(' ', auth()->user()->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}</span>
                    </div>
                    <div class="hidden sm:block">
                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Practice administrator</p>
                    </div>
                </a>
            </div>
        </div>
    </header>
</div>