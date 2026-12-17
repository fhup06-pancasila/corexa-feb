<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<nav x-data="{ open: false }" class="bg-white dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700 shadow-sm">
    <!-- Primary Navigation Menu -->
    <div class="max-w-12xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" wire:navigate>
                        <span class="text-xl font-bold text-gray-800 dark:text-gray-200">CorExa</span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </x-nav-link>

                    <!-- Menu Mahasiswa -->
                    @role('Mahasiswa')
                    <x-nav-link :href="route('mahasiswa.exams.list')" :active="request()->routeIs('mahasiswa.exams.list')" wire:navigate>
                        {{ __('Ujian Saya') }}
                    </x-nav-link>
                    <x-nav-link :href="route('mahasiswa.certificates.list')" :active="request()->routeIs('mahasiswa.certificates.list')" wire:navigate>
                        {{ __('Sertifikat Saya') }}
                    </x-nav-link>
                    @endrole

                    <!-- Menu Dosen & Admin -->
                    @role('Dosen|Admin')
                    <x-nav-link :href="route('panel.questions.index')" :active="request()->routeIs('panel.questions.index')" wire:navigate>
                        {{ __('Bank Soal') }}
                    </x-nav-link>
                    <x-nav-link :href="route('panel.exams.index')" :active="request()->routeIs('panel.exams.index')" wire:navigate>
                        {{ __('Manajemen Ujian') }}
                    </x-nav-link>

                    <!-- Dropdown Laporan -->
                    <div class="hidden sm:flex sm:items-center sm:ms-6">
                        <x-dropdown align="left" width="48">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('panel.reports.*') ? 'border-indigo-400 dark:border-indigo-600 text-gray-900 dark:text-gray-100 focus:border-indigo-700' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:border-gray-300 dark:hover:border-gray-700' }} text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out">
                                    <div>Laporan</div>
                                    <div class="ms-1">
                                        <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                    </div>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <x-dropdown-link :href="route('panel.reports.dashboard')" wire:navigate>{{ __('Dashboard Laporan') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('panel.reports.exam-analysis')" wire:navigate>{{ __('Analisis Ujian') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('panel.reports.student-performance')" wire:navigate>{{ __('Performa Mahasiswa') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('panel.reports.question-stats')" wire:navigate>{{ __('Statistik Bank Soal') }}</x-dropdown-link>
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @endrole

                    <!-- Menu Manajemen Master -->
                    @role('Admin')
                    <div class="hidden sm:flex sm:items-center sm:ms-6">
                        <x-dropdown align="left" width="48">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('admin.*') ? 'border-indigo-400 dark:border-indigo-600 text-gray-900 dark:text-gray-100 focus:border-indigo-700' : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:border-gray-300 dark:hover:border-gray-700' }} text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out">
                                    <div>Manajemen Master</div>
                                    <div class="ms-1">
                                        <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                    </div>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <x-dropdown-link :href="route('admin.users.index')" wire:navigate>{{ __('Manajemen Pengguna') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('admin.prodis.index')" wire:navigate>{{ __('Manajemen Prodi') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('admin.subjects.index')" wire:navigate>{{ __('Manajemen Matkul') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('admin.exam-results.index')" wire:navigate>{{ __('Hasil Ujian Mahasiswa') }}</x-dropdown-link>
                                <x-dropdown-link :href="route('admin.database-backup.index')" wire:navigate>{{ __('Backup Database') }}</x-dropdown-link>
{{--                                <x-dropdown-link :href="route('admin.templates.index')" wire:navigate>{{ __('Manajemen Template') }}</x-dropdown-link>--}}
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @endrole
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 dark:text-gray-400 bg-white dark:bg-gray-800 hover:text-gray-700 dark:hover:text-gray-300 focus:outline-none transition ease-in-out duration-150">
                            <div x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile')" wire:navigate>
                            {{ __('Profil Saya') }}
                        </x-dropdown-link>
                        @role('Dosen|Admin')
                        <x-dropdown-link :href="route('panel.guide')" wire:navigate>
                            {{ __('Panduan') }}
                        </x-dropdown-link>
                        @endrole

                        <!-- Authentication -->
                        <button wire:click="logout" class="w-full text-start">
                            <x-dropdown-link>
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </button>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 dark:text-gray-300 hover:text-gray-500 dark:hover:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-900 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-900 focus:text-gray-500 dark:focus:text-gray-400 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" wire:navigate>
                {{ __('Dashboard') }}
            </x-responsive-nav-link>

            <!-- Responsive Menu Mahasiswa -->
            @role('Mahasiswa')
            <x-responsive-nav-link :href="route('mahasiswa.exams.list')" :active="request()->routeIs('mahasiswa.exams.list')" wire:navigate>
                {{ __('Ujian Saya') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('mahasiswa.certificates.list')" :active="request()->routeIs('mahasiswa.certificates.list')" wire:navigate>
                {{ __('Sertifikat Saya') }}
            </x-responsive-nav-link>
            @endrole

            <!-- Responsive Menu Dosen & Admin -->
            @role('Dosen|Admin')
            <x-responsive-nav-link :href="route('panel.questions.index')" :active="request()->routeIs('panel.questions.index')" wire:navigate>
                {{ __('Bank Soal') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('panel.exams.index')" :active="request()->routeIs('panel.exams.index')" wire:navigate>
                {{ __('Manajemen Ujian') }}
            </x-responsive-nav-link>

            <!-- Responsive Menu Laporan -->
            <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
                <div class="px-4">
                    <div class="font-medium text-base text-gray-800 dark:text-gray-200">Laporan</div>
                </div>
                <div class="mt-3 space-y-1">
                    <x-responsive-nav-link :href="route('panel.reports.dashboard')" wire:navigate>{{ __('Dashboard Laporan') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('panel.reports.exam-analysis')" wire:navigate>{{ __('Analisis Ujian') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('panel.reports.student-performance')" wire:navigate>{{ __('Performa Mahasiswa') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('panel.reports.question-stats')" wire:navigate>{{ __('Statistik Bank Soal') }}</x-responsive-nav-link>
                </div>
            </div>
            @endrole

            <!-- Responsive Menu Manajemen Master -->
            @role('Admin')
            <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
                <div class="px-4">
                    <div class="font-medium text-base text-gray-800 dark:text-gray-200">Manajemen Master</div>
                </div>
                <div class="mt-3 space-y-1">
                    <x-responsive-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.index')" wire:navigate>{{ __('Manajemen Pengguna') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('admin.prodis.index')" wire:navigate>{{ __('Manajemen Prodi') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('admin.subjects.index')" wire:navigate>{{ __('Manajemen Matkul') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('admin.exam-results.index')" wire:navigate>{{ __('Hasil Ujian Mahasiswa') }}</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('admin.database-backup.index')" :active="request()->routeIs('admin.database-backup.*')" wire:navigate>{{ __('Backup Database') }}</x-responsive-nav-link>
{{--                    <x-responsive-nav-link :href="route('admin.templates.index')" wire:navigate>{{ __('Manajemen Template') }}</x-responsive-nav-link>--}}
                </div>
            </div>
            @endrole
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200 dark:border-gray-600">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800 dark:text-gray-200" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                <div class="font-medium text-sm text-gray-500">{{ auth()->user()->email ?? auth()->user()->identifier }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile')" wire:navigate>
                    {{ __('Profil Saya') }}
                </x-responsive-nav-link>
                @role('Dosen|Admin')
                <x-responsive-nav-link :href="route('panel.guide')" wire:navigate>
                    {{ __('Panduan') }}
                </x-responsive-nav-link>
                @endrole

                <!-- Authentication -->
                <button wire:click="logout" class="w-full text-start">
                    <x-responsive-nav-link>
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </button>
            </div>
        </div>
    </div>
</nav>

