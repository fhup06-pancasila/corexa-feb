<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Rule;

new #[Layout('layouts.app')] class extends Component
{
    #[Rule('required|string|max:255')]
    public string $name = '';

    #[Rule('required|string')]
    public string $identifier = '';

    #[Rule('nullable|string|lowercase|email|max:255')]
    public string $email = '';

    #[Rule('required|string|current_password')]
    public string $current_password = '';

    #[Rule('required|string|min:8|confirmed')]
    public string $password = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->identifier = $user->identifier;
        $this->email = $user->email ?? '';
    }

    /**
     * Update the profile information.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'identifier' => ['required', 'string', 'max:255', 'unique:'.User::class.',identifier,'.$user->id],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class.',email,'.$user->id],
        ]);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
        $this->dispatch('saved', message: 'Profil berhasil diperbarui.');
    }

    /**
     * Update the password.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');
            throw $e;
        }

        Auth::user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('saved', message: 'Password berhasil diperbarui.');
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Profil Saya') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <!-- Notifikasi "Tersimpan" -->
            <div x-data="{ show: false, message: '' }"
                 x-on:saved.window="show = true; message = $event.detail.message; setTimeout(() => show = false, 3000)"
                 x-show="show"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 transform translate-y-2"
                 x-transition:enter-end="opacity-100 transform translate-y-0"
                 x-transition:leave="transition ease-in duration-300"
                 x-transition:leave-start="opacity-100 transform translate-y-0"
                 x-transition:leave-end="opacity-0 transform translate-y-2"
                 class="fixed top-24 right-10 bg-green-500 text-white py-2 px-4 rounded-lg shadow-lg z-50"
                 style="display: none;">
                <p x-text="message"></p>
            </div>

            <!-- Kontainer Tab dengan Alpine.js -->
            <div x-data="{ activeTab: 'profile' }" class="bg-white dark:bg-gray-800 shadow-lg sm:rounded-2xl">
                <!-- Navigasi Tab -->
                <div class="border-b border-gray-200 dark:border-gray-700">
                    <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                        <button @click="activeTab = 'profile'"
                                :class="{
                                    'border-indigo-500 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400': activeTab === 'profile',
                                    'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300 dark:hover:border-gray-600': activeTab !== 'profile'
                                }"
                                class="whitespace-nowrap py-4 px-6 border-b-2 font-medium text-sm transition-colors focus:outline-none">
                            Informasi Profil
                        </button>

                        <button @click="activeTab = 'password'"
                                :class="{
                                    'border-indigo-500 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400': activeTab === 'password',
                                    'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300 dark:hover:border-gray-600': activeTab !== 'password'
                                }"
                                class="whitespace-nowrap py-4 px-6 border-b-2 font-medium text-sm transition-colors focus:outline-none">
                            Perbarui Password
                        </button>
                    </nav>
                </div>

                <!-- Konten Tab -->
                <div class="p-4 sm:p-8">
                    <!-- Panel Informasi Profil -->
                    <div x-show="activeTab === 'profile'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                        <div class="max-w-xl">
                            <section>
                                <header>
                                    <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                        {{ __('Informasi Profil') }}
                                    </h2>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                        {{ __("Perbarui informasi profil dan alamat email akun Anda.") }}
                                    </p>
                                </header>

                                <form wire:submit="updateProfileInformation" class="mt-6 space-y-6">
                                    <div>
                                        <x-input-label for="name" :value="__('Nama Lengkap')" />
                                        <x-text-input wire:model="name" id="name" name="name" type="text" class="mt-1 block w-full" required autofocus autocomplete="name" />
                                        <x-input-error class="mt-2" :messages="$errors->get('name')" />
                                    </div>
                                    <div>
                                        <x-input-label for="identifier" :value="__('NPM / NIDN / Username')" />
                                        <x-text-input wire:model="identifier" id="identifier" name="identifier" type="text" class="mt-1 block w-full" required />
                                        <x-input-error class="mt-2" :messages="$errors->get('identifier')" />
                                    </div>
                                    <div>
                                        <x-input-label for="email" :value="__('Email')" />
                                        <x-text-input wire:model="email" id="email" name="email" type="email" class="mt-1 block w-full" autocomplete="username" />
                                        <x-input-error class="mt-2" :messages="$errors->get('email')" />
                                    </div>
                                    <div class="flex items-center gap-4">
                                        <x-primary-button>{{ __('Simpan') }}</x-primary-button>
                                    </div>
                                </form>
                            </section>
                        </div>
                    </div>

                    <!-- Panel Update Password -->
                    <div x-show="activeTab === 'password'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" style="display: none;">
                        <div class="max-w-xl">
                            <section>
                                <header>
                                    <h2 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                                        {{ __('Perbarui Password') }}
                                    </h2>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                                        {{ __('Pastikan akun Anda menggunakan password yang panjang dan acak agar tetap aman.') }}
                                    </p>
                                </header>

                                <form wire:submit="updatePassword" class="mt-6 space-y-6">
                                    <div>
                                        <x-input-label for="current_password" :value="__('Password Saat Ini')" />
                                        <x-text-input wire:model="current_password" id="current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                                        <x-input-error class="mt-2" :messages="$errors->get('current_password')" />
                                    </div>
                                    <div>
                                        <x-input-label for="password" :value="__('Password Baru')" />
                                        <x-text-input wire:model="password" id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                                        <x-input-error class="mt-2" :messages="$errors->get('password')" />
                                    </div>
                                    <div>
                                        <x-input-label for="password_confirmation" :value="__('Konfirmasi Password Baru')" />
                                        <x-text-input wire:model="password_confirmation" id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                                        <x-input-error class="mt-2" :messages="$errors->get('password_confirmation')" />
                                    </div>
                                    <div class="flex items-center gap-4">
                                        <x-primary-button>{{ __('Simpan') }}</x-primary-button>
                                    </div>
                                </form>
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

