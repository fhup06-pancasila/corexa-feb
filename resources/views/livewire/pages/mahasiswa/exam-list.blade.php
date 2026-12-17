<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Illuminate\Support\Facades\Auth;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Services\ExamAttemptService;
use Illuminate\Database\Eloquent\Collection;

new #[Layout('layouts.app')] class extends Component
{
    public Collection $availableExams;
    public Collection $activeAttempts;
    public Collection $completedAttempts;

    /**
     * Mount the component and fetch the student's exam data.
     */
    public function mount(ExamAttemptService $examAttemptService): void
    {
        $user = Auth::user();

        $activeAttempts = ExamAttempt::where('user_id', $user->id)
            ->where('status', 'in_progress')
            ->with('exam')
            ->get();

        foreach ($activeAttempts as $attempt) {
            $examAttemptService->finishExpiredAttempt($attempt);
        }

        $this->activeAttempts = ExamAttempt::where('user_id', $user->id)
            ->where('status', 'in_progress')
            ->with('exam')
            ->latest('id')
            ->get();

        // 1. Ambil semua ujian yang berpotensi tersedia (berdasarkan prodi, jadwal, dan belum dikerjakan)
        $potentiallyAvailableExams = Exam::where('prodi_id', $user->prodi_id)
            ->where('start_time', '<=', now())
            ->where('end_time', '>=', now())
            ->whereDoesntHave('attempts', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->with(['rules.subject', 'prodi']) // Eager load relasi yang dibutuhkan
            ->withSum('rules', 'question_count')
            ->latest('start_time')
            ->get();

        // 2. Filter koleksi untuk memastikan bank soal mencukupi untuk setiap aturan
        $this->availableExams = $potentiallyAvailableExams->filter(function ($exam) {
            // Jika ujian tidak punya aturan, jangan tampilkan
            if ($exam->rules->isEmpty()) {
                return false;
            }

            foreach ($exam->rules as $rule) {
                // Hitung jumlah soal yang tersedia di bank data untuk aturan ini
                $questionCountInBank = Question::where('prodi_id', $exam->prodi_id)
                    ->where('subject_id', $rule->subject_id)
                    ->where('is_active', true)
                    ->count();

                // Jika jumlah soal di bank data kurang dari yang dibutuhkan, jangan tampilkan ujian ini
                if ($questionCountInBank < $rule->question_count) {
                    // (Opsional) Anda bisa menambahkan log di sini untuk admin
                    // Log::warning("Ujian '{$exam->title}' disembunyikan karena bank soal tidak cukup untuk topik '{$rule->subject->name}'.");
                    return false;
                }
            }

            // Jika semua aturan terpenuhi, tampilkan ujian ini
            return true;
        });


        // Ambil riwayat ujian yang telah selesai (logika ini tetap sama).
        $this->completedAttempts = ExamAttempt::where('user_id', $user->id)
            ->where('status', '!=', 'in_progress')
            ->with('exam')
            ->latest('submitted_at')
            ->get();
    }

    /**
     * Menjaga sesi login tetap aktif selama mahasiswa menunggu ujian dibuka.
     */
    #[Renderless]
    public function heartbeat(): bool
    {
        return true;
    }
}; ?>

<div>
    <div wire:poll.300s.keep-alive="heartbeat" class="hidden" aria-hidden="true"></div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Ujian Saya
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-12">

            @if ($activeAttempts->isNotEmpty())
                <section>
                    <header>
                        <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Ujian yang Sedang Berjalan</h3>
                        <p class="mt-2 text-lg text-gray-600 dark:text-gray-400">Lanjutkan sesi ujian Anda yang belum selesai.</p>
                    </header>
                    <div class="mt-6 space-y-6">
                        @foreach ($activeAttempts as $attempt)
                            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border-l-8 border-amber-500">
                                <div class="p-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                                    <div>
                                        <h4 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $attempt->exam->title }}</h4>
                                        <p class="mt-2 text-gray-600 dark:text-gray-400">
                                            {{ $attempt->started_at ? 'Sesi sedang berlangsung. Sisa waktu akan dimuat dari server.' : 'Sesi sudah dibuat dan menunggu Anda menekan Mulai Ujian.' }}
                                        </p>
                                    </div>
                                    <a href="{{ route('mahasiswa.exams.take', $attempt->exam) }}" wire:navigate class="inline-flex items-center justify-center px-8 py-4 border border-transparent text-lg font-bold rounded-xl shadow-sm text-white bg-amber-600 hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-amber-500">
                                        Lanjutkan ujian
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <!-- Bagian Ujian yang Tersedia -->
            <section>
                <header>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Ujian yang Tersedia</h3>
                    <p class="mt-2 text-lg text-gray-600 dark:text-gray-400">Pilih ujian di bawah ini untuk memulai.</p>
                </header>

                <div class="mt-6 space-y-6">
                    @forelse ($availableExams as $exam)
                        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border-l-8 border-indigo-500 transition-all duration-300 hover:shadow-2xl hover:scale-[1.01]">
                            <div class="p-8 flex flex-col md:flex-row items-start md:items-center justify-between">
                                <div class="flex-grow">
                                    <h4 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ $exam->title }}</h4>
                                    <p class="mt-2 text-gray-600 dark:text-gray-400 max-w-2xl">{{ $exam->description }}</p>
                                    <div class="mt-5 flex items-center space-x-8 text-md text-gray-500 dark:text-gray-400">
                                        <div class="flex items-center space-x-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            <span class="font-medium">{{ $exam->duration_minutes }} Menit</span>
                                        </div>
                                        <div class="flex items-center space-x-2">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            <span class="font-medium">{{ $exam->rules_sum_question_count }} Soal</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-6 md:mt-0 md:ml-8 flex-shrink-0">
                                    <a href="{{ route('mahasiswa.exams.take', $exam) }}" wire:navigate class="inline-flex items-center justify-center px-8 py-4 border border-transparent text-lg font-bold rounded-xl shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800 transition transform hover:-translate-y-1">
                                        Kerjakan Ujian
                                    </a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg">
                            <div class="p-8 text-center text-gray-500 dark:text-gray-400">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-gray-100">Tidak Ada Ujian</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Saat ini tidak ada ujian yang tersedia untuk Anda.</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- Bagian Riwayat Ujian -->
            <section>
                <header>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Riwayat Ujian</h3>
                    <p class="mt-2 text-lg text-gray-600 dark:text-gray-400">Daftar ujian yang telah Anda selesaikan.</p>
                </header>

                <div class="mt-6 bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-700/50">
                            <tr>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Nama Ujian</th>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Tanggal Pengerjaan</th>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Skor</th>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Status</th>
                                <th scope="col" class="relative px-6 py-3">
                                    <span class="sr-only">Aksi</span>
                                </th>
                            </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($completedAttempts as $attempt)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                    <td class="px-6 py-5 whitespace-nowrap text-md font-medium text-gray-900 dark:text-gray-100">{{ $attempt->exam->title }}</td>
                                    <td class="px-6 py-5 whitespace-nowrap text-md text-gray-500 dark:text-gray-400">{{ $attempt->submitted_at->format('d F Y, H:i') }} WIB</td>
                                    <td class="px-6 py-5 whitespace-nowrap text-md font-bold text-gray-900 dark:text-gray-100">{{ $attempt->score }}</td>
                                    <td class="px-6 py-5 whitespace-nowrap text-md">
                                        @if($attempt->status == 'passed')
                                            <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-green-100 dark:bg-green-900/50 text-green-800 dark:text-green-300">Lulus</span>
                                        @else
                                            <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-red-100 dark:bg-red-900/50 text-red-800 dark:text-red-300">Tidak Lulus</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-5 whitespace-nowrap text-right text-md font-medium">
                                        <a href="{{ route('mahasiswa.exams.result', $attempt) }}" wire:navigate class="text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Hasil</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-8 text-center text-md text-gray-500 dark:text-gray-400">
                                        Anda belum pernah menyelesaikan ujian.
                                    </td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </div>
</div>

