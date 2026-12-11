<?php

use App\Support\NotificationPreferences;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $currentPassword = '';

    public string $password = '';

    public string $password_confirmation = '';

    public array $notificationPreferences = [];

    public function mount(): void
    {
        $user = auth()->user();
        $this->name = $user->name;
        $this->email = $user->email;
        foreach (NotificationPreferences::defaults() as $type => $default) {
            $this->notificationPreferences[$type] = $user->wantsMail($type);
        }
    }

    public function saveProfile(): void
    {
        $user = auth()->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->fill($validated);
        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        session()->flash('profile-saved', 'Profile details saved.');
    }

    public function sendVerificationEmail(): void
    {
        $user = auth()->user();

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
            session()->flash('verification-sent', 'A confirmation link has been sent to your email address.');
        }
    }

    public function updatePassword(): void
    {
        $validated = $this->validate([
            'currentPassword' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [], [
            'currentPassword' => 'current password',
        ]);

        $user = auth()->user();
        $user->password = $validated['password'];
        $user->save();

        $this->reset('currentPassword', 'password', 'password_confirmation');
        session()->flash('password-saved', 'Password updated successfully.');
    }

    public function saveNotificationPreferences(): void
    {
        $rules = [];
        foreach (NotificationPreferences::defaults() as $type => $default) {
            $rules["notificationPreferences.{$type}"] = ['required', 'boolean'];
        }

        $validated = $this->validate($rules);
        $preferences = $validated['notificationPreferences'];
        $preferences[NotificationPreferences::APPOINTMENT_STARTING_SOON] = false;

        $user = auth()->user();
        $user->notification_preferences = $preferences;
        $user->save();

        session()->flash('notification-preferences-saved', __('Préférences de notification enregistrées.'));
    }

    public function render()
    {
        return $this->view()->layout('layouts::dashboard');
    }
};
?>

<main class="min-w-0 flex-1 overflow-y-auto p-4 sm:p-6 ">
    <div class="mx-auto w-full max-w-5xl space-y-6 ">
        <div>
            <p class="text-sm font-medium text-primary-600 dark:text-primary-400">Account settings</p>
            <h1 class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">Your profile</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Manage your account details and sign-in security.</p>
        </div>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
            <div class="border-b border-gray-200 px-5 py-5 dark:border-gray-700 sm:px-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-lg font-semibold text-primary-700 dark:bg-primary-900/50 dark:text-primary-200">
                            {{ collect(explode(' ', auth()->user()->name))->filter()->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('') }}
                        </div>
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ auth()->user()->name }}</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Practice administrator</p>
                        </div>
                    </div>
                    @if (auth()->user()->hasVerifiedEmail())
                        <span class="inline-flex items-center gap-2 rounded-full bg-green-50 px-3 py-1 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-300">
                            <span class="h-2 w-2 rounded-full bg-green-500"></span>
                            Email confirmed
                        </span>
                    @else
                        <span class="inline-flex items-center gap-2 rounded-full bg-amber-50 px-3 py-1 text-sm font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            Email not confirmed
                        </span>
                    @endif
                </div>
            </div>

            <form wire:submit="saveProfile" class="space-y-5 p-5 sm:p-6">
                <div>
                    <label for="profile-name" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Name</label>
                    <input id="profile-name" type="text" wire:model="name" autocomplete="name"
                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    @error('name') <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="profile-email" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Email address</label>
                    <input id="profile-email" type="email" wire:model="email" autocomplete="email"
                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    @error('email') <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    @if (! auth()->user()->hasVerifiedEmail())
                        <div class="mt-3">
                            <button type="button" wire:click="sendVerificationEmail"
                                class="text-sm font-medium text-primary-500 underline hover:text-primary-800 dark:text-primary-300 dark:hover:text-primary-200 cursor-pointer">
                                Resend confirmation email
                            </button>
                            @if (session('verification-sent'))
                                <p class="mt-2 text-sm text-green-700 dark:text-green-400">{{ session('verification-sent') }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-4 pt-1">
                    <button type="submit"
                        class="rounded-lg bg-primary-600 px-5 py-3 text-sm font-medium text-white transition-colors hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        Save profile
                    </button>
                    @if (session('profile-saved'))
                        <p role="status" class="text-sm text-green-700 dark:text-green-400">{{ session('profile-saved') }}</p>
                    @endif
                </div>
            </form>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800 sm:p-6">
            <div class="mb-5">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('Notifications') }}</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {{ __('Choisissez les notifications à recevoir par courriel.') }}
                </p>
            </div>
            <form wire:submit="saveNotificationPreferences" class="space-y-3">
                @php
                    $emailTypes = [
                        NotificationPreferences::ONLINE_BOOKING => __('Nouvelles réservations en ligne'),
                        NotificationPreferences::SCHEDULE_CONFLICT => __('Conflits d’horaires'),
                        NotificationPreferences::APPOINTMENT_CANCELLED => __('Rendez-vous annulés ou manqués'),
                        NotificationPreferences::CONTACT_MESSAGE => __('Messages du formulaire de contact'),
                    ];
                @endphp
                @foreach ($emailTypes as $type => $label)
                    <label class="flex items-center justify-between gap-4 rounded-lg border border-gray-100 px-4 py-3 dark:border-gray-700">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                        <input type="checkbox" role="switch" wire:model="notificationPreferences.{{ $type }}"
                            class="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700">
                    </label>
                @endforeach
                <label class="flex items-center justify-between gap-4 rounded-lg border border-gray-100 px-4 py-3 dark:border-gray-700">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('Résumé quotidien par courriel') }}</span>
                    <input type="checkbox" role="switch" wire:model="notificationPreferences.{{ NotificationPreferences::DAILY_SUMMARY }}"
                        class="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700">
                </label>
                <div class="flex items-center justify-between gap-4 rounded-lg border border-gray-100 px-4 py-3 dark:border-gray-700">
                    <span class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('Rappels de rendez-vous imminents') }}</span>
                    <input type="checkbox" role="switch" disabled
                        aria-label="{{ __('Les rappels imminents sont uniquement disponibles dans le tableau de bord') }}"
                        class="h-4 w-4 rounded border-gray-300 text-gray-400 dark:border-gray-600 dark:bg-gray-700">
                </div>
                <div class="flex flex-wrap items-center gap-4 pt-2">
                    <button type="submit"
                        class="rounded-lg bg-primary-600 px-5 py-3 text-sm font-medium text-white transition-colors hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        {{ __('Enregistrer les préférences') }}
                    </button>
                    @if (session('notification-preferences-saved'))
                        <p role="status" class="text-sm text-green-700 dark:text-green-400">{{ session('notification-preferences-saved') }}</p>
                    @endif
                </div>
            </form>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800 sm:p-6 mb-32 ">
            <div class="mb-5">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Change password</h2>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Use your current password to set a new one.</p>
            </div>

            <form wire:submit="updatePassword" class="space-y-5">
                <div>
                    <label for="current-password" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Current password</label>
                    <input id="current-password" type="password" wire:model="currentPassword" autocomplete="current-password"
                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    @error('currentPassword') <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="new-password" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">New password</label>
                        <input id="new-password" type="password" wire:model="password" autocomplete="new-password"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        @error('password') <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="password-confirmation" class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm new password</label>
                        <input id="password-confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-gray-900 focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 pt-1">
                    <button type="submit"
                        class="rounded-lg bg-primary-600 px-5 py-3 text-sm font-medium text-white transition-colors hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        Update password
                    </button>
                    @if (session('password-saved'))
                        <p role="status" class="text-sm text-green-700 dark:text-green-400">{{ session('password-saved') }}</p>
                    @endif
                </div>
            </form>
        </section>
        
    </div>
</main>
