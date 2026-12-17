<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;

new #[Layout('layouts.app')] class extends Component
{
    public ExamAttempt $attempt;

    /**
     * Mount the component.
     */
    public function mount(ExamAttempt $attempt): void
    {
        $user = auth()->user();
        // Otorisasi: Izinkan jika pengguna adalah pemilik attempt ATAU seorang Admin/Dosen.
        if ($attempt->user_id !== $user->id && !$user->hasAnyRole(['Admin', 'Dosen'])) {
            abort(403);
        }

        $this->attempt = $attempt->load(['exam.prodi', 'student', 'certificate']);
    }

    public function with(): array
    {
        $closure = $this->attempt->events()
            ->whereIn('event_type', [ExamAttemptEvent::SUBMITTED, ExamAttemptEvent::TIMEOUT, ExamAttemptEvent::VIOLATION])
            ->latest('id')
            ->first();

        return ['pendingCount' => (int) ($closure?->metadata['pending_count'] ?? 0)];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Hasil Ujian: {{ $attempt->exam->title }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-2xl sm:rounded-2xl">
                <div class="p-8 text-center">

                    <!-- Status Kelulusan -->
                    @if($attempt->status === 'passed')
                        <div class="mx-auto flex items-center justify-center h-24 w-24 rounded-full bg-green-100 dark:bg-green-900/50">
                            <svg class="h-16 w-16 text-green-600 dark:text-green-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h3 class="mt-5 text-4xl font-bold tracking-tight text-gray-900 dark:text-gray-100">SELAMAT, ANDA LULUS!</h3>
                    @else
                        <div class="mx-auto flex items-center justify-center h-24 w-24 rounded-full bg-red-100 dark:bg-red-900/50">
                            <svg class="h-16 w-16 text-red-600 dark:text-red-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h3 class="mt-5 text-4xl font-bold tracking-tight text-gray-900 dark:text-gray-100">ANDA BELUM LULUS</h3>
                        @if($attempt->closure_reason === \App\Models\ExamAttempt::REASON_VIOLATION)
                            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">Ujian diakhiri karena pelanggaran aturan ujian.</p>
                        @elseif($attempt->closure_reason === \App\Models\ExamAttempt::REASON_TIMEOUT)
                            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">Waktu ujian telah habis.</p>
                        @else
                            <p class="mt-2 text-base text-gray-500 dark:text-gray-400">Jangan menyerah, coba lagi di kesempatan berikutnya.</p>
                        @endif
                    @endif

                    @if($pendingCount > 0)
                        <p class="mt-4 mx-auto max-w-xl rounded-md bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" role="status">
                            {{ $pendingCount }} jawaban belum diterima server saat ujian ditutup, sehingga tidak ikut dinilai. Catatannya tersimpan; hubungi pengawas bila perlu ditinjau.
                        </p>
                    @endif

                    <!-- Detail Skor -->
                    <div class="mt-8 flex justify-center items-baseline gap-x-6">
                        <div>
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">SKOR ANDA</p>
                            <p class="text-6xl font-bold text-indigo-600 dark:text-indigo-400">{{ $attempt->score }}</p>
                        </div>
                        <div class="border-l border-gray-200 dark:border-gray-700 h-20"></div>
                        <div>
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">SKOR MINIMUM</p>
                            <p class="text-6xl font-bold text-gray-900 dark:text-gray-100">{{ $attempt->exam->passing_grade }}</p>
                        </div>
                    </div>
                </div>

                <!-- Rincian Ujian -->
                <div class="border-t border-gray-200 dark:border-gray-700">
                    <dl class="divide-y divide-gray-200 dark:divide-gray-700">
                        <div class="px-6 py-4 grid grid-cols-3 gap-4">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Nama Ujian</dt>
                            <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100 col-span-2 sm:mt-0">{{ $attempt->exam->title }}</dd>
                        </div>
                        <div class="px-6 py-4 grid grid-cols-3 gap-4">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Nama Mahasiswa</dt>
                            <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100 col-span-2 sm:mt-0">{{ $attempt->student->name }}</dd>
                        </div>
                        <div class="px-6 py-4 grid grid-cols-3 gap-4">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Program Studi</dt>
                            <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100 col-span-2 sm:mt-0">{{ $attempt->exam->prodi->name }}</dd>
                        </div>
                        <div class="px-6 py-4 grid grid-cols-3 gap-4">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Tanggal Selesai</dt>
                            <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100 col-span-2 sm:mt-0">{{ $attempt->submitted_at->format('d F Y, H:i') }} WIB</dd>
                        </div>
                        <div class="px-6 py-4 grid grid-cols-3 gap-4">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Alasan Selesai</dt>
                            <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100 col-span-2 sm:mt-0">{{ $attempt->closureReasonLabel() }}</dd>
                        </div>
                    </dl>
                </div>

                <!-- Tombol Aksi -->
                <div class="p-6 bg-gray-50 dark:bg-gray-800/50 flex flex-col sm:flex-row items-center justify-center gap-4">
                    @role('Mahasiswa')
                    <a href="{{ route('mahasiswa.exams.list') }}" wire:navigate class="w-full sm:w-auto inline-flex items-center justify-center px-6 py-3 border border-gray-300 dark:border-gray-600 text-base font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700">
                        Kembali ke Daftar Ujian
                    </a>
                    @else
                        <a href="{{ route('panel.reports.student-performance') }}?search={{ $attempt->student->name }}" wire:navigate class="w-full sm:w-auto inline-flex items-center justify-center px-6 py-3 border border-gray-300 dark:border-gray-600 text-base font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700">
                            Kembali ke Performa Mahasiswa
                        </a>
                        @endrole

                        @if($attempt->status === 'passed' && $attempt->certificate)
                            <a href="{{ route('certificates.download', $attempt->certificate) }}" target="_blank" class="w-full sm:w-auto inline-flex items-center justify-center px-6 py-3 border border-transparent text-base font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700">
                                <svg class="w-5 h-5 mr-3" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M10.75 2.75a.75.75 0 00-1.5 0v8.614L6.295 8.235a.75.75 0 10-1.09 1.03l4.25 4.5a.75.75 0 001.09 0l4.25-4.5a.75.75 0 00-1.09-1.03l-2.955 3.129V2.75z" />
                                    <path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z" />
                                </svg>
                                Unduh Sertifikat
                            </a>
                        @endif
                </div>
            </div>
        </div>
    </div>
</div>

