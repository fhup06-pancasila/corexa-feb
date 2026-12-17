<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Collection;

new #[Layout('layouts.app')] class extends Component
{
    public Collection $certificates;

    /**
     * Mount the component and fetch the student's certificates.
     */
    public function mount(): void
    {
        $user = Auth::user();

        // Ambil semua sertifikat milik pengguna yang sedang login.
        // Eager load relasi untuk menghindari N+1 query problem.
        $this->certificates = $user->certificates()
            ->with('examAttempt.exam')
            ->latest('issued_at')
            ->get();
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Sertifikat Saya
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8">
            <header class="mb-8">
                <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Galeri Sertifikat</h3>
                <p class="mt-2 text-lg text-gray-600 dark:text-gray-400">Semua pencapaian Anda tersimpan di sini. Unduh dan bagikan sertifikat Anda.</p>
            </header>

            <div class="mt-6">
                @if($certificates->isNotEmpty())
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                        @foreach ($certificates as $certificate)
                            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700 flex flex-col transition-all duration-300 hover:shadow-2xl hover:scale-[1.02]">
                                <div class="p-6 flex-grow">
                                    <div class="flex items-start justify-between">
                                        <div>
                                            <h4 class="text-xl font-bold text-gray-900 dark:text-gray-100">
                                                {{ $certificate->examAttempt->exam->title }}
                                            </h4>
                                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                                Diterbitkan: {{ $certificate->issued_at->format('d F Y') }}
                                            </p>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <span class="inline-flex items-center justify-center h-12 w-12 rounded-full bg-green-100 dark:bg-green-900/50">
                                                <svg class="h-6 w-6 text-green-600 dark:text-green-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="mt-4 border-t border-gray-200 dark:border-gray-700 pt-4">
                                        <p class="text-sm text-gray-500 dark:text-gray-400">Kode Sertifikat:</p>
                                        <p class="font-mono text-gray-800 dark:text-gray-200">{{ $certificate->certificate_code }}</p>
                                    </div>
                                </div>
                                <div class="bg-gray-50 dark:bg-gray-800/50 px-6 py-4">
                                    <a href="{{ route('certificates.download', $certificate) }}"
                                       target="_blank" rel="noopener noreferrer"
                                       class="w-full inline-flex items-center justify-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800">
                                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M10.75 2.75a.75.75 0 00-1.5 0v8.614L6.295 8.235a.75.75 0 10-1.09 1.03l4.25 4.5a.75.75 0 001.09 0l4.25-4.5a.75.75 0 00-1.09-1.03l-2.955 3.129V2.75z" />
                                            <path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" />
                                        </svg>
                                        Unduh Sertifikat (PDF)
                                    </a>
                                </div>

                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center bg-white dark:bg-gray-800 rounded-lg shadow-md p-12">
                        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.75 15.75l-2.489-2.489m0 0a3.375 3.375 0 10-4.773-4.773 3.375 3.375 0 004.774 4.774zM21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <h3 class="mt-2 text-lg font-medium text-gray-900 dark:text-gray-100">Belum Ada Sertifikat</h3>
                        <p class="mt-1 text-md text-gray-500 dark:text-gray-400">Anda akan melihat sertifikat di sini setelah berhasil menyelesaikan dan lulus ujian.</p>
                        <div class="mt-6">
                            <a href="{{ route('mahasiswa.exams.list') }}" wire:navigate class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                Lihat Ujian Tersedia
                            </a>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

