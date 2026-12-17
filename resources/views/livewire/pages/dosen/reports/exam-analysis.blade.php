<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use Livewire\Attributes\Url;
use Illuminate\Support\Facades\DB;
use App\Exports\ExamResultExport;
use App\Exports\ItemAnalysisExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Str;

new #[Layout('layouts.app')] class extends Component
{
    public $exams;

    #[Url]
    public ?int $exam_id = null;

    public ?Exam $selectedExam = null;
    public array $stats = [];
    public array $scoreDistributionData = [];
    public array $passingRateData = [];
    public $itemAnalysis = [];
    public string $search = '';

    public function mount(): void
    {
        // Ambil hanya ujian yang sudah pernah dikerjakan
        $this->exams = Exam::whereHas('attempts')->orderBy('title')->get();

        if ($this->exam_id) {
            $this->loadExamData();
        }
    }

    public function updatedExamId(): void
    {
        $this->loadExamData();
    }

    public function loadExamData(): void
    {
        if (!$this->exam_id) {
            $this->selectedExam = null;
            return;
        }

        $this->selectedExam = Exam::with('prodi')->find($this->exam_id);

        $allAttempts = ExamAttempt::where('exam_id', $this->exam_id)->where('status', '!=', 'in_progress')->get();
        $totalParticipants = $allAttempts->count();
        $passedCount = $allAttempts->where('status', 'passed')->count();

        $this->stats = [
            'total_participants' => $totalParticipants,
            'average_score' => $totalParticipants > 0 ? round($allAttempts->avg('score')) : 0,
            'passing_rate' => $totalParticipants > 0 ? round(($passedCount / $totalParticipants) * 100) : 0,
        ];

        // Data for Score Distribution (Histogram)
        $scores = $allAttempts->pluck('score');
        $this->scoreDistributionData = [
            'labels' => ['0-10', '11-20', '21-30', '31-40', '41-50', '51-60', '61-70', '71-80', '81-90', '91-100'],
            'values' => collect(range(0, 9))->map(fn($i) => $scores->filter(fn($score) => $score > $i * 10 && $score <= ($i + 1) * 10)->count())->toArray(),
        ];

        // Data for Passing Rate (Donut Chart)
        $this->passingRateData = [
            'labels' => ['Lulus', 'Tidak Lulus'],
            'values' => [$passedCount, $totalParticipants - $passedCount],
        ];

        // Item Analysis Data
        $this->loadItemAnalysis();

        // Dispatch event for Alpine.js to update charts
        $this->dispatch('update-exam-charts', score: $this->scoreDistributionData, passing: $this->passingRateData);
    }

    public function loadItemAnalysis(): void
    {
        // 1. Dapatkan semua ID sesi pengerjaan (attempt) untuk ujian ini.
        $attemptIds = $this->selectedExam->attempts()->pluck('id');

        // 2. Dapatkan semua ID soal unik yang muncul di semua sesi tersebut.
        $questionIds = DB::table('attempt_question')
            ->whereIn('exam_attempt_id', $attemptIds)
            ->distinct()
            ->pluck('question_id');

        if ($questionIds->isEmpty()) {
            $this->itemAnalysis = collect();
            return;
        }

        // 3. Muat soal-soal tersebut, beserta pilihan jawabannya, dan jawaban mahasiswa HANYA dari sesi ujian ini.
        $questions = Question::with([
            'options',
            'answers' => fn($query) => $query->whereIn('exam_attempt_id', $attemptIds)
        ])->find($questionIds);

        $analysis = [];
        foreach ($questions as $question) {
            // Temukan ID opsi yang benar untuk soal ini
            $correctOptionId = $question->options->where('is_correct', true)->first()?->id;

            $correctAnswers = 0;
            if ($correctOptionId) {
                // Hitung berapa banyak jawaban mahasiswa yang cocok dengan ID opsi yang benar
                $correctAnswers = $question->answers->where('question_option_id', $correctOptionId)->count();
            }

            $totalAnswers = $question->answers->count();

            $analysis[] = [
                'question_text' => $question->question_text,
                'correct_count' => $correctAnswers,
                'incorrect_count' => $totalAnswers - $correctAnswers,
                'total_answers' => $totalAnswers,
                'correct_percentage' => $totalAnswers > 0 ? round(($correctAnswers / $totalAnswers) * 100) : 0,
            ];
        }
        $this->itemAnalysis = collect($analysis);
    }

    public function with(): array
    {
        $attempts = collect(); // Default ke collection kosong
        if ($this->selectedExam) {
            $attempts = ExamAttempt::query()
                ->where('exam_id', $this->exam_id)
                ->where('status', '!=', 'in_progress')
                ->whereHas('student', fn($q) => $q->where('name', 'like', "%{$this->search}%")->orWhere('identifier', 'like', "%{$this->search}%"))
                ->with('student')
                ->paginate(10);
        }

        return ['attempts' => $attempts];
    }

    public function exportResults()
    {
        if (!$this->selectedExam) return;
        $fileName = 'hasil-peserta-' . Str::slug($this->selectedExam->title) . '.xlsx';
        return Excel::download(new ExamResultExport($this->selectedExam->id), $fileName);
    }

    public function exportItemAnalysis()
    {
        if (!$this->selectedExam || $this->itemAnalysis->isEmpty()) return;
        $fileName = 'analisis-soal-' . Str::slug($this->selectedExam->title) . '.xlsx';
        return Excel::download(new ItemAnalysisExport($this->itemAnalysis), $fileName);
    }

}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Analisis Ujian
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-8">

            <!-- Header & Filter -->
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Analisis Ujian</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Pilih ujian untuk melihat analisis mendalam.</p>
                </div>
                <div class="w-full md:w-1/3">
                    <select wire:model.live="exam_id" class="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                        <option value="">-- Pilih Ujian --</option>
                        @foreach($exams as $exam)
                            <option value="{{ $exam->id }}">{{ $exam->title }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if($selectedExam)
                <div wire:key="exam-analysis-{{ $selectedExam->id }}" class="space-y-8">
                    <!-- Ringkasan Ujian & KPI -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                            <h4 class="text-gray-500 dark:text-gray-400 font-medium">Total Peserta</h4>
                            <p class="text-4xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ number_format($stats['total_participants']) }}</p>
                        </div>
                        <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                            <h4 class="text-gray-500 dark:text-gray-400 font-medium">Skor Rata-rata</h4>
                            <p class="text-4xl font-bold text-indigo-600 dark:text-indigo-400 mt-2">{{ $stats['average_score'] }}</p>
                        </div>
                        <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                            <h4 class="text-gray-500 dark:text-gray-400 font-medium">Tingkat Kelulusan</h4>
                            <p class="text-4xl font-bold text-green-600 dark:text-green-400 mt-2">{{ $stats['passing_rate'] }}%</p>
                        </div>
                    </div>

                    <!-- Grafik -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8"
                         x-data="{
                        scoreChart: null,
                        passingChart: null,
                        init() {
                            this.drawScoreChart(@js($scoreDistributionData));
                            this.drawPassingChart(@js($passingRateData));
                            $wire.on('update-exam-charts', ({score, passing}) => {
                                this.drawScoreChart(score);
                                this.drawPassingChart(passing);
                            });
                        },
                        drawScoreChart(data) {
                            if (this.scoreChart) this.scoreChart.destroy();
                            this.scoreChart = new Chart(this.$refs.scoreDistributionChart, {
                                type: 'bar',
                                data: {
                                    labels: data.labels,
                                    datasets: [{ label: 'Jumlah Mahasiswa', data: data.values, backgroundColor: 'rgba(79, 70, 229, 0.6)', borderColor: 'rgba(79, 70, 229, 1)', borderWidth: 1 }]
                                },
                                options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
                            });
                        },
                        drawPassingChart(data) {
                            if (this.passingChart) this.passingChart.destroy();
                            this.passingChart = new Chart(this.$refs.passingRateChart, {
                                type: 'doughnut',
                                data: {
                                    labels: data.labels,
                                    datasets: [{ data: data.values, backgroundColor: ['rgba(22, 163, 74, 0.7)', 'rgba(220, 38, 38, 0.7)'], borderColor: ['rgba(22, 163, 74, 1)', 'rgba(220, 38, 38, 1)'], borderWidth: 1 }]
                                },
                                options: { responsive: true, plugins: { legend: { position: 'top' } } }
                            });
                        }
                     }"
                         wire:ignore>
                        <div class="lg:col-span-2 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Distribusi Nilai</h3>
                            <canvas x-ref="scoreDistributionChart"></canvas>
                        </div>
                        <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700 flex flex-col justify-center">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Proporsi Kelulusan</h3>
                            <canvas x-ref="passingRateChart"></canvas>
                        </div>
                    </div>

                    <!-- Tabel Hasil Peserta -->
                    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700">
                        <div class="p-6 flex flex-col md:flex-row justify-between items-center gap-4 border-b border-gray-200 dark:border-gray-700">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Hasil Peserta</h3>
                            <div class="flex items-center space-x-2 w-full md:w-auto">
                                <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama atau NPM..." class="w-full md:w-64"/>
                                <x-primary-button wire:click="exportResults">
                                    <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                    Ekspor Excel
                                </x-primary-button>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">NPM</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Nama</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Skor</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Status</th>
                                </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($attempts as $attempt)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">{{ $attempt->student->identifier }}</td>
                                        <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-100">{{ $attempt->student->name }}</td>
                                        <td class="px-6 py-4 text-sm font-bold text-gray-900 dark:text-gray-100">{{ $attempt->score }}</td>
                                        <td class="px-6 py-4"><span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $attempt->status == 'passed' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $attempt->status == 'passed' ? 'Lulus' : 'Tidak Lulus' }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-6 py-6 text-center text-sm text-gray-500">Tidak ada peserta ditemukan.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if(isset($attempts) && $attempts->hasPages())
                            <div class="p-4 bg-gray-50 dark:bg-gray-700/50">{{ $attempts->links() }}</div>
                        @endif
                    </div>

                    <!-- Analisis Butir Soal -->
                    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700">
                        <div class="p-6 flex justify-between items-center border-b border-gray-200 dark:border-gray-700">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Analisis Butir Soal</h3>
                            <x-primary-button wire:click="exportItemAnalysis">
                                <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                Ekspor Analisis
                            </x-primary-button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-px bg-gray-200 dark:bg-gray-700">
                            <!-- Soal Paling Sulit -->
                            <div class="bg-white dark:bg-gray-800 p-6">
                                <h4 class="font-semibold text-red-600 dark:text-red-400">Soal Paling Sulit</h4>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Soal dengan persentase jawaban benar terendah.</p>
                                <ul class="mt-4 space-y-3">
                                    @forelse($itemAnalysis->sortBy('correct_percentage')->take(5) as $item)
                                        <li class="text-sm">
                                            <div class="flex justify-between">
                                                <p class="truncate max-w-xs text-gray-700 dark:text-gray-300">{{ $item['question_text'] }}</p>
                                                <p class="font-bold text-red-500">{{ $item['correct_percentage'] }}%</p>
                                            </div>
                                        </li>
                                    @empty
                                        <li><p class="text-sm text-gray-500">Tidak ada data.</p></li>
                                    @endforelse
                                </ul>
                            </div>
                            <!-- Soal Paling Mudah -->
                            <div class="bg-white dark:bg-gray-800 p-6">
                                <h4 class="font-semibold text-green-600 dark:text-green-400">Soal Paling Mudah</h4>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Soal dengan persentase jawaban benar tertinggi.</p>
                                <ul class="mt-4 space-y-3">
                                    @forelse($itemAnalysis->sortByDesc('correct_percentage')->take(5) as $item)
                                        <li class="text-sm">
                                            <div class="flex justify-between">
                                                <p class="truncate max-w-xs text-gray-700 dark:text-gray-300">{{ $item['question_text'] }}</p>
                                                <p class="font-bold text-green-500">{{ $item['correct_percentage'] }}%</p>
                                            </div>
                                        </li>
                                    @empty
                                        <li><p class="text-sm text-gray-500">Tidak ada data.</p></li>
                                    @endforelse
                                </ul>
                            </div>
                        </div>
                    </div>

                </div>
            @else
                <div class="text-center bg-white dark:bg-gray-800 rounded-lg shadow-md p-12">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <h3 class="mt-2 text-lg font-medium text-gray-900 dark:text-gray-100">Pilih Ujian</h3>
                    <p class="mt-1 text-md text-gray-500 dark:text-gray-400">Silakan pilih salah satu ujian dari dropdown di atas untuk melihat laporannya.</p>
                </div>
            @endif
        </div>
    </div>
</div>

