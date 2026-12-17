<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Exam;
use App\Models\User;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use Illuminate\Support\Collection;

new #[Layout('layouts.app')] class extends Component
{
    public Exam $exam;
    public array $stats = [];

    public function mount(Exam $exam): void
    {
        $user = auth()->user();
        abort_unless($user->hasRole('Admin') || ($user->hasRole('Dosen') && $exam->user_id === $user->id), 403);
        $this->exam = $exam;
    }

    /**
     * Data yang akan di-passing ke view.
     * Akan dijalankan ulang setiap kali polling.
     */
    public function with(): array
    {
        // 1. Ambil semua mahasiswa yang seharusnya mengikuti ujian ini (berdasarkan prodi)
        $eligibleStudents = User::role('Mahasiswa')
            ->where('prodi_id', $this->exam->prodi_id)
            ->orderBy('name')
            ->get();

        // 2. Ambil semua sesi pengerjaan (attempts) yang sudah ada untuk ujian ini
        $attempts = ExamAttempt::where('exam_id', $this->exam->id)
            ->withMax(['events as last_violation_event' => fn ($query) => $query->where('event_type', ExamAttemptEvent::VIOLATION_DETECTED)], 'id')
            ->withMax(['events as last_review_event' => fn ($query) => $query->where('event_type', ExamAttemptEvent::VIOLATION_REVIEWED)], 'id')
            ->get()
            ->keyBy('user_id'); // Jadikan user_id sebagai key untuk pencarian cepat

        // 3. Inisialisasi statistik
        $this->stats = [
            'total' => $eligibleStudents->count(),
            'finished' => 0,
            'in_progress' => 0,
            'not_started' => 0,
        ];

        // 4. Proses data untuk menentukan status setiap mahasiswa
        $participants = $eligibleStudents->map(function ($student) use ($attempts) {
            $attempt = $attempts->get($student->id);

            $status = 'Belum Memulai';
            $statusColor = 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
            $score = '-';
            $submittedAt = null;
            $closureReason = '-';

            if ($attempt) {
                if ($attempt->status === 'in_progress' && $attempt->started_at === null) {
                    $this->stats['not_started']++;
                } elseif ($attempt->status === 'in_progress') {
                    $status = 'Sedang Mengerjakan';
                    $statusColor = 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300';
                    $this->stats['in_progress']++;
                } else {
                    $status = 'Selesai';
                    $statusColor = $attempt->status === 'passed'
                        ? 'bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300'
                        : 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-300';
                    $score = $attempt->score;
                    $submittedAt = $attempt->submitted_at;
                    $closureReason = $attempt->closureReasonLabel();
                    $this->stats['finished']++;
                }
            } else {
                $this->stats['not_started']++;
            }

            return [
                'attempt_id' => $attempt?->id,
                'name' => $student->name,
                'identifier' => $student->identifier,
                'status' => $status,
                'status_color' => $statusColor,
                'score' => $score,
                'submitted_at' => $submittedAt,
                'closure_reason' => $closureReason,
                'violation_count' => (int) $attempt?->violation_count,
                // Pelanggaran baru setelah keputusan terakhir perlu ditinjau lagi.
                'needs_review' => $attempt !== null
                    && $attempt->closure_reason !== ExamAttempt::REASON_VIOLATION
                    && (int) $attempt->last_violation_event > (int) $attempt->last_review_event,
            ];
        });

        return [
            'participants' => $participants,
        ];
    }
}; ?>

<div wire:poll.10s>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Monitor Ujian: {{ $exam->title }}
        </h2>
        <p class="text-sm text-gray-600 dark:text-gray-400">Durasi: {{ $exam->duration_minutes }} menit</p>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-6">

            <!-- Ringkasan Statistik -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Total Peserta</h4>
                    <p class="text-3xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $stats['total'] }}</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Sudah Selesai</h4>
                    <p class="text-3xl font-bold text-green-600 dark:text-green-400 mt-2">{{ $stats['finished'] }}</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Sedang Mengerjakan</h4>
                    <p class="text-3xl font-bold text-blue-600 dark:text-blue-400 mt-2">{{ $stats['in_progress'] }}</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-lg shadow-md">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Belum Memulai</h4>
                    <p class="text-3xl font-bold text-gray-500 dark:text-gray-400 mt-2">{{ $stats['not_started'] }}</p>
                </div>
            </div>

            <!-- Daftar Peserta -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl relative">
                <!-- Indikator Loading -->
                <div wire:loading class="absolute inset-0 bg-white/50 dark:bg-gray-800/50 flex items-center justify-center">
                    <div class="text-center">
                        <svg class="animate-spin h-8 w-8 text-indigo-600 dark:text-indigo-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="mt-2 block text-sm font-medium text-gray-600 dark:text-gray-300">Memperbarui data...</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Nama Mahasiswa</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">NPM</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Status</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Waktu Selesai</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Alasan Selesai</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Skor</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Pelanggaran</th>
                            <th scope="col" class="px-6 py-4 text-left text-sm font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">Detail</th>
                        </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($participants as $participant)
                            <tr wire:key="{{ $participant['identifier'] }}" class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                <td class="px-6 py-5 whitespace-nowrap text-md font-medium text-gray-900 dark:text-gray-100">{{ $participant['name'] }}</td>
                                <td class="px-6 py-5 whitespace-nowrap text-md text-gray-500 dark:text-gray-400">{{ $participant['identifier'] }}</td>
                                <td class="px-6 py-5 whitespace-nowrap">
                                        <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full {{ $participant['status_color'] }}">
                                            {{ $participant['status'] }}
                                        </span>
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-md text-gray-500 dark:text-gray-400">
                                    {{ $participant['submitted_at'] ? $participant['submitted_at']->format('H:i:s') : '-' }}
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-md text-gray-500 dark:text-gray-400">
                                    {{ $participant['closure_reason'] }}
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-md font-bold text-gray-900 dark:text-gray-100">
                                    {{ $participant['score'] }}
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-md text-gray-500 dark:text-gray-400">
                                    {{ $participant['violation_count'] ?: '-' }}
                                    @if($participant['needs_review'])
                                        <span class="ms-2 px-2 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Perlu ditinjau</span>
                                    @endif
                                </td>
                                <td class="px-6 py-5 whitespace-nowrap text-sm">
                                    @if($participant['attempt_id'])
                                        <a href="{{ route('panel.exams.attempt-detail', ['exam' => $exam, 'attempt' => $participant['attempt_id']]) }}" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">Lihat detail</a>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-8 text-center text-md text-gray-500 dark:text-gray-400">
                                    Tidak ada mahasiswa yang terdaftar pada prodi untuk ujian ini.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
