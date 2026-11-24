@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl',
    'resetOnClose' => false,
    'centered' => false,
])

@php
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
][$maxWidth];
@endphp

<div
    x-data="{
        show: @js($show),
        payload: {},
        resetOnClose: @js((bool) $resetOnClose),
        open(detail) {
            const request = typeof detail === 'string' ? { name: detail } : detail;
            if (! request || request.name !== '{{ $name }}') return;
            this.payload = request;
            this.show = true;
        },
        close(detail, reset = false) {
            if (detail && (detail.name ?? detail) !== '{{ $name }}') return;
            if (! this.show) return;
            this.show = false;
            this.payload = {};
            if (reset && this.resetOnClose) $wire.resetForm();
        },
        focusables() {
            // All focusable element types...
            let selector = 'a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])'
            return [...$el.querySelectorAll(selector)]
                // All non-disabled elements...
                .filter(el => ! el.hasAttribute('disabled'))
        },
        firstFocusable() { return this.focusables()[0] },
        lastFocusable() { return this.focusables().slice(-1)[0] },
        nextFocusable() { return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable() },
        prevFocusable() { return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable() },
        nextFocusableIndex() { return (this.focusables().indexOf(document.activeElement) + 1) % (this.focusables().length + 1) },
        prevFocusableIndex() { return Math.max(0, this.focusables().indexOf(document.activeElement)) -1 },
    }"
    x-init="$watch('show', value => {
        if (value) {
            document.body.classList.add('overflow-y-hidden');
            {{ $attributes->has('focusable') ? 'setTimeout(() => firstFocusable().focus(), 100)' : '' }}
        } else {
            document.body.classList.remove('overflow-y-hidden');
        }
    })"
    x-on:open-modal.window="open($event.detail)"
    x-on:close-modal.window="close($event.detail)"
    x-on:close.stop="close(null, true)"
    x-on:keydown.escape.window="close(null, true)"
    x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable().focus()"
    x-on:keydown.shift.tab.prevent="prevFocusable().focus()"
    x-show="show"
    wire:ignore.self
    style="display: {{ $show ? 'block' : 'none' }};"
    {{ $attributes->except('focusable')->class([
        'fixed inset-0 overflow-y-auto px-4 py-6 sm:px-0 z-50',
        'flex items-center justify-center' => $centered,
    ]) }}
>
    <div
        x-show="show"
        class="fixed inset-0 transform transition-all"
        x-on:click="close(null, true)"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-gray-500 dark:bg-gray-900 opacity-75"></div>
    </div>

    <div
        x-show="show"
        @class([
            'relative z-10 bg-white dark:bg-gray-800 rounded-lg overflow-hidden shadow-xl transform transition-all sm:w-full '.$maxWidth.' sm:mx-auto',
            'mb-6' => ! $centered,
        ])
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    >
        {{ $slot }}
    </div>
</div>
