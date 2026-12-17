<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\Prodi;
use App\Models\Exam;
use App\Models\Question;
use App\Models\ExamAttempt;

new #[Layout('layouts.app')] class extends Component
{
    public User $user;
    public array $stats = [];

    /**
     * Mount the component and fetch data based on user role.
     */
    public function mount(): void
    {
        $this->user = Auth::user();

        if ($this->user->hasRole('Admin')) {
            $this->stats = [
                'totalUsers' => User::count(),
                'totalDosen' => User::role('Dosen')->count(),
                'totalMahasiswa' => User::role('Mahasiswa')->count(),
                'totalProdi' => Prodi::count(),
                'totalExams' => Exam::count(),
                'activeAttempts' => ExamAttempt::where('status', 'in_progress')->count(),
                'finishedAttempts' => ExamAttempt::where('status', '!=', 'in_progress')->count(),
            ];
        } elseif ($this->user->hasRole('Dosen')) {
            $this->stats = [
                'totalQuestions' => Question::where('user_id', $this->user->id)->count(),
                'totalExams' => Exam::where('user_id', $this->user->id)->count(),
            ];
        } else { // Mahasiswa
            $this->stats = [
                'completedExams' => ExamAttempt::where('user_id', $this->user->id)->where('status', '!=', 'in_progress')->count(),
                'totalCertificates' => $this->user->certificates()->count(),
            ];
        }
    }
}; ?>

<div>
    <x-slot name="header">
        @if($user->hasRole('Admin'))
            <div>
                <h2 class="text-xl font-semibold leading-tight text-slate-900 dark:text-white">Dashboard Admin</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ringkasan aktivitas dan akses pengelolaan CorExa</p>
            </div>
        @else
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Dashboard') }}
            </h2>
        @endif
    </x-slot>

    <div class="{{ $user->hasRole('Admin') ? 'py-8 sm:py-10' : 'py-12' }}">
        <div class="{{ $user->hasRole('Admin') ? 'max-w-7xl' : 'max-w-12xl' }} mx-auto sm:px-6 lg:px-8">
            <!-- Welcome Banner -->
            @unless($user->hasRole('Admin'))
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <h3 class="text-2xl font-bold">Selamat Datang, {{ $user->name }}!</h3>
                    <p class="mt-2 text-gray-600 dark:text-gray-400">
                        @if($user->hasRole('Dosen'))
                            Anda login sebagai Dosen. Anda dapat mengelola bank soal dan paket ujian di sini.
                        @else
                            Selamat datang di Sistem Ujian Online. Semoga berhasil dalam ujian Anda!
                        @endif
                    </p>
                </div>
            </div>
            @endunless

            <!-- Role-Specific Content -->
            <div>
                <!-- ADMIN VIEW -->
                @if($user->hasRole('Admin'))
                <div class="space-y-8 px-4 sm:px-0">
                    <section aria-labelledby="admin-welcome" class="relative isolate overflow-hidden rounded-3xl bg-slate-950 px-6 py-8 text-white shadow-xl shadow-slate-900/10 sm:px-9 sm:py-10 lg:px-12">
                        <div aria-hidden="true" class="pointer-events-none absolute -right-20 -top-32 h-80 w-80 rounded-full bg-indigo-500/25 blur-3xl"></div>
                        <div aria-hidden="true" class="pointer-events-none absolute bottom-0 right-1/3 h-40 w-40 rounded-full bg-cyan-400/10 blur-3xl"></div>
                        <div class="relative grid gap-9 lg:grid-cols-[minmax(0,1fr)_310px] lg:items-end">
                            <div>
                                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-cyan-100">
                                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-300"></span> Ruang kerja administrator
                                </span>
                                <h3 id="admin-welcome" class="mt-6 max-w-2xl text-3xl font-bold tracking-tight sm:text-4xl">Selamat datang, {{ $user->name }}.</h3>
                                <p class="mt-3 max-w-xl text-sm leading-7 text-slate-300 sm:text-base">Kelola pengguna dan data akademik, lalu pantau pelaksanaan serta hasil ujian dari satu tempat.</p>
                                <div class="mt-7 flex flex-wrap gap-3">
                                    <a href="{{ route('admin.exam-results.index') }}" wire:navigate class="inline-flex min-h-11 items-center justify-center rounded-xl border border-white/25 px-5 py-3 text-sm font-semibold text-white transition hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300 focus:ring-offset-2 focus:ring-offset-slate-950">Lihat hasil ujian</a>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                                <div class="rounded-xl bg-white/10 p-4">
                                    <p class="text-xs font-medium text-slate-300">Paket ujian</p>
                                    <p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($stats['totalExams'], 0, ',', '.') }}</p>
                                </div>
                                <div class="rounded-xl bg-white/10 p-4">
                                    <p class="text-xs font-medium text-slate-300">Sedang dikerjakan</p>
                                    <p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($stats['activeAttempts'], 0, ',', '.') }}</p>
                                </div>
                                <div class="col-span-2 flex items-center justify-between border-t border-white/15 px-1 pt-3 text-sm">
                                    <span class="text-slate-300">Pengerjaan selesai</span>
                                    <span class="font-semibold tabular-nums">{{ number_format($stats['finishedAttempts'], 0, ',', '.') }}</span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section aria-labelledby="admin-overview">
                        <div class="mb-4 flex items-end justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Sekilas data</p>
                                <h3 id="admin-overview" class="mt-1 text-xl font-bold tracking-tight text-slate-900 dark:text-white">Ringkasan pengguna &amp; akademik</h3>
                            </div>
                            <span class="hidden text-sm text-slate-500 dark:text-slate-400 sm:block">Data saat halaman dibuka</span>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <a href="{{ route('admin.users.index') }}" wire:navigate class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-indigo-500">
                                <div class="flex items-start justify-between gap-3"><span class="rounded-xl bg-indigo-50 p-3 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m14-14a4 4 0 0 1 0 8m6 6v-2a4 4 0 0 0-3-3.87M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/></svg></span><span class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-indigo-600" aria-hidden="true">&rarr;</span></div>
                                <p class="mt-5 text-sm font-medium text-slate-500 dark:text-slate-400">Total pengguna</p><p class="mt-1 text-3xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['totalUsers'], 0, ',', '.') }}</p>
                            </a>
                            <a href="{{ route('admin.users.index', ['roleFilter' => 'Mahasiswa']) }}" wire:navigate class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-cyan-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-cyan-500 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-cyan-500">
                                <div class="flex items-start justify-between gap-3"><span class="rounded-xl bg-cyan-50 p-3 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5Zm0 0v7m-7-9v5c4.5 3.5 9.5 3.5 14 0v-5"/></svg></span><span class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-cyan-700" aria-hidden="true">&rarr;</span></div>
                                <p class="mt-5 text-sm font-medium text-slate-500 dark:text-slate-400">Mahasiswa</p><p class="mt-1 text-3xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['totalMahasiswa'], 0, ',', '.') }}</p>
                            </a>
                            <a href="{{ route('admin.users.index', ['roleFilter' => 'Dosen']) }}" wire:navigate class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-violet-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-violet-500 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-violet-500">
                                <div class="flex items-start justify-between gap-3"><span class="rounded-xl bg-violet-50 p-3 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/></svg></span><span class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-violet-700" aria-hidden="true">&rarr;</span></div>
                                <p class="mt-5 text-sm font-medium text-slate-500 dark:text-slate-400">Dosen</p><p class="mt-1 text-3xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['totalDosen'], 0, ',', '.') }}</p>
                            </a>
                            <a href="{{ route('admin.prodis.index') }}" wire:navigate class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-amber-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-amber-500 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-amber-500">
                                <div class="flex items-start justify-between gap-3"><span class="rounded-xl bg-amber-50 p-3 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-4h4v4"/></svg></span><span class="text-slate-400 transition group-hover:translate-x-1 group-hover:text-amber-700" aria-hidden="true">&rarr;</span></div>
                                <p class="mt-5 text-sm font-medium text-slate-500 dark:text-slate-400">Program studi</p><p class="mt-1 text-3xl font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['totalProdi'], 0, ',', '.') }}</p>
                            </a>
                        </div>
                    </section>

                    @role('Admin')
                    <section aria-labelledby="admin-shortcuts" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800 sm:p-7">
                        <div class="mb-5"><p class="text-xs font-semibold uppercase tracking-widest text-indigo-600 dark:text-indigo-400">Akses cepat</p><h3 id="admin-shortcuts" class="mt-1 text-xl font-bold text-slate-900 dark:text-white">Pilih yang ingin Anda kelola</h3></div>
                        <div class="grid gap-3 md:grid-cols-2">
                            <a href="{{ route('admin.users.index') }}" wire:navigate class="group flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:hover:bg-slate-700/50"><span><span class="block font-semibold text-slate-900 dark:text-white">Manajemen pengguna</span><span class="mt-1 block text-sm text-slate-500 dark:text-slate-400">Akun, peran, dan impor mahasiswa</span></span><span class="text-xl text-indigo-600 transition group-hover:translate-x-1 dark:text-indigo-400" aria-hidden="true">&rarr;</span></a>
                            <a href="{{ route('admin.prodis.index') }}" wire:navigate class="group flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:hover:bg-slate-700/50"><span><span class="block font-semibold text-slate-900 dark:text-white">Program studi</span><span class="mt-1 block text-sm text-slate-500 dark:text-slate-400">Atur data prodi dan fakultas</span></span><span class="text-xl text-indigo-600 transition group-hover:translate-x-1 dark:text-indigo-400" aria-hidden="true">&rarr;</span></a>
                            <a href="{{ route('admin.subjects.index') }}" wire:navigate class="group flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:hover:bg-slate-700/50"><span><span class="block font-semibold text-slate-900 dark:text-white">Mata kuliah</span><span class="mt-1 block text-sm text-slate-500 dark:text-slate-400">Kelola daftar mata kuliah untuk soal</span></span><span class="text-xl text-indigo-600 transition group-hover:translate-x-1 dark:text-indigo-400" aria-hidden="true">&rarr;</span></a>
                            <a href="{{ route('admin.exam-results.index') }}" wire:navigate class="group flex items-center justify-between gap-4 rounded-xl border border-slate-200 p-4 transition hover:border-indigo-300 hover:bg-indigo-50/50 focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:hover:bg-slate-700/50"><span><span class="block font-semibold text-slate-900 dark:text-white">Hasil ujian</span><span class="mt-1 block text-sm text-slate-500 dark:text-slate-400">Periksa pengerjaan dan nilai mahasiswa</span></span><span class="text-xl text-indigo-600 transition group-hover:translate-x-1 dark:text-indigo-400" aria-hidden="true">&rarr;</span></a>
                        </div>
                    </section>
                    @endrole
                </div>
                @endif

                <!-- DOSEN VIEW -->
                @if($user->hasRole('Dosen') && !$user->hasRole('Admin'))
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Card Bank Soal -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                        <h4 class="text-gray-500 dark:text-gray-400 font-medium">Soal di Bank Soal Anda</h4>
                        <p class="text-3xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $stats['totalQuestions'] }}</p>
                        <a href="{{ route('panel.questions.index') }}" class="mt-4 inline-block text-indigo-600 dark:text-indigo-400 hover:underline">Kelola Bank Soal &rarr;</a>
                    </div>
                    <!-- Card Manajemen Ujian -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                        <h4 class="text-gray-500 dark:text-gray-400 font-medium">Ujian yang Telah Dibuat</h4>
                        <p class="text-3xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $stats['totalExams'] }}</p>
                        <a href="{{ route('panel.exams.index') }}" class="mt-4 inline-block text-indigo-600 dark:text-indigo-400 hover:underline">Kelola Ujian &rarr;</a>
                    </div>
                </div>
                @endif

                <!-- MAHASISWA VIEW -->
                @if($user->hasRole('Mahasiswa') && !$user->hasAnyRole(['Admin', 'Dosen']))
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Card Ujian Tersedia -->
                    <a href="{{ route('mahasiswa.exams.list') }}" class="block bg-indigo-600 p-8 rounded-lg shadow-lg text-white hover:bg-indigo-700 transition">
                        <h4 class="text-xl font-bold">Lihat Ujian Tersedia</h4>
                        <p class="mt-2 opacity-80">Temukan dan kerjakan ujian yang telah dijadwalkan untuk Anda.</p>
                        <span class="mt-4 inline-block font-semibold">Mulai Kerjakan &rarr;</span>
                    </a>
                    <!-- Card Riwayat Ujian -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                        <h4 class="text-gray-500 dark:text-gray-400 font-medium">Ujian Selesai</h4>
                        <p class="text-3xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $stats['completedExams'] }}</p>
                    </div>
                    <!-- Card Sertifikat -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                        <h4 class="text-gray-500 dark:text-gray-400 font-medium">Sertifikat Diraih</h4>
                        <p class="text-3xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $stats['totalCertificates'] }}</p>
                        <a href="{{ route('mahasiswa.certificates.list') }}" class="mt-4 inline-block text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Sertifikat &rarr;</a>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
