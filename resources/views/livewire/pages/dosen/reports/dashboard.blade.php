<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\Prodi;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

new #[Layout('layouts.app')] class extends Component
{
    public string $dateRange = '30_days';
    public array $stats = [];
    public array $activityChartData = [];
    public array $prodiPerformanceData = [];
    public $latestExams;

    public function mount(): void
    {
        $this->loadReportData();
    }

    public function updatedDateRange(): void
    {
        $this->loadReportData();
        // Dispatch event untuk Alpine.js untuk memperbarui data
        $this->dispatch('update-chart-data', activityData: $this->activityChartData, prodiData: $this->prodiPerformanceData);
    }

    public function loadReportData(): void
    {
        [$startDate, $endDate] = $this->parseDateRange($this->dateRange);
        $allowedProdiIds = $this->allowedProdiIds();

        $query = ExamAttempt::query()
            ->whereNotNull('submitted_at')
            ->whereBetween('submitted_at', [$startDate, $endDate])
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereHas(
                'exam', fn ($examQuery) => $examQuery->whereIn('prodi_id', $allowedProdiIds)
            ));

        $completedAttempts = $query->clone()->get();
        $totalFinished = $completedAttempts->count();
        $passedCount = $completedAttempts->where('status', 'passed')->count();

        $this->stats = [
            'totalExamsFinished' => $totalFinished,
            'passingRate' => $totalFinished > 0 ? round(($passedCount / $totalFinished) * 100) : 0,
            'totalParticipants' => $completedAttempts->unique('user_id')->count(),
            'totalQuestions' => Question::query()
                ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('prodi_id', $allowedProdiIds))
                ->count(),
        ];

        $activity = $query->clone()
            ->select(DB::raw('DATE(submitted_at) as date'), DB::raw('count(*) as count'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $this->activityChartData = [
            'labels' => $activity->pluck('date')->map(fn ($date) => Carbon::parse($date)->format('d M'))->toArray(),
            'values' => $activity->pluck('count')->toArray(),
        ];

        $prodiPerformance = DB::table('exam_attempts')
            ->join('exams', 'exam_attempts.exam_id', '=', 'exams.id')
            ->join('prodis', 'exams.prodi_id', '=', 'prodis.id')
            ->select('prodis.name as prodi_name', DB::raw('AVG(exam_attempts.score) as average_score'))
            ->whereNotNull('exam_attempts.score')
            ->whereBetween('exam_attempts.submitted_at', [$startDate, $endDate])
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('exams.prodi_id', $allowedProdiIds))
            ->groupBy('prodis.name')
            ->orderBy('average_score', 'desc')
            ->get();

        $this->prodiPerformanceData = [
            'labels' => $prodiPerformance->pluck('prodi_name')->toArray(),
            'values' => $prodiPerformance->pluck('average_score')->map(fn($score) => round($score, 2))->toArray(),
        ];

        $this->latestExams = Exam::query()
            ->when($allowedProdiIds !== null, fn ($query) => $query->whereIn('prodi_id', $allowedProdiIds))
            ->whereHas('attempts', fn ($query) => $query->whereNotNull('submitted_at')
                ->whereBetween('submitted_at', [$startDate, $endDate]))
            ->with('prodi')
            ->latest()
            ->take(5)
            ->get();
    }

    /** Null berarti semua prodi; array kosong berarti tidak ada prodi yang diizinkan. */
    private function allowedProdiIds(): ?array
    {
        $user = auth()->user();

        return match ($user->identifier) {
            'admin' => null,
            'admin_manajemen' => $this->prodiIdsByName('Manajemen'),
            'admin_akuntansi' => $this->prodiIdsByName('Akuntansi'),
            default => $user->hasRole('Dosen') && $user->prodi_id !== null
                ? [(int) $user->prodi_id]
                : [],
        };
    }

    private function prodiIdsByName(string $name): array
    {
        $id = Prodi::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->value('id');

        return $id === null ? [] : [(int) $id];
    }

    private function parseDateRange(string $range): array
    {
        return match ($range) {
            '7_days' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            '30_days' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()],
            'this_year' => [now()->startOfYear(), now()->endOfYear()],
            'last_year' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear()],
            default => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
        };
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Dashboard Laporan
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-8">

            <!-- Filter & Header -->
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Ringkasan Akademik</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Analisis performa ujian sesuai lingkup prodi Anda.</p>
                </div>
                <div class="flex-shrink-0">
                    <select wire:model.live="dateRange" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm">
                        <option value="7_days">7 Hari Terakhir</option>
                        <option value="30_days">30 Hari Terakhir</option>
                        <option value="this_month">Bulan Ini</option>
                        <option value="last_month">Bulan Lalu</option>
                        <option value="this_year">Tahun Ini</option>
                        <option value="last_year">Tahun Lalu</option>
                    </select>
                </div>
            </div>

            <!-- Kartu KPI -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Ujian Selesai</h4>
                    <p class="text-4xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ number_format($stats['totalExamsFinished']) }}</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Tingkat Kelulusan</h4>
                    <p class="text-4xl font-bold text-green-600 dark:text-green-400 mt-2">{{ $stats['passingRate'] }}%</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Partisipan Unik</h4>
                    <p class="text-4xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ number_format($stats['totalParticipants']) }}</p>
                </div>
                <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h4 class="text-gray-500 dark:text-gray-400 font-medium">Total Soal di Bank Data</h4>
                    <p class="text-4xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ number_format($stats['totalQuestions']) }}</p>
                </div>
            </div>

            <!-- Area Grafik -->
            <div class="grid grid-cols-1 lg:grid-cols-5 gap-8"
                 x-data="{
                    activityChart: null,
                    prodiChart: null,
                    activityData: @js($activityChartData),
                    prodiData: @js($prodiPerformanceData),

                    init() {
                        this.drawActivityChart();
                        this.drawProdiChart();

                        // Listener untuk memperbarui chart saat data dari Livewire berubah
                        $wire.on('update-chart-data', ({ activityData, prodiData }) => {
                            this.activityData = activityData;
                            this.prodiData = prodiData;
                            this.drawActivityChart();
                            this.drawProdiChart();
                        });
                    },

                    drawActivityChart() {
                        if (this.activityChart) this.activityChart.destroy();
                        this.activityChart = new Chart(this.$refs.activityChart, {
                            type: 'line',
                            data: {
                                labels: this.activityData.labels,
                                datasets: [{
                                    label: 'Jumlah Ujian Selesai',
                                    data: this.activityData.values,
                                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                                    borderColor: 'rgba(79, 70, 229, 1)',
                                    borderWidth: 2, tension: 0.4, fill: true,
                                }]
                            },
                            options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
                        });
                    },

                    drawProdiChart() {
                        if (this.prodiChart) this.prodiChart.destroy();
                        this.prodiChart = new Chart(this.$refs.prodiChart, {
                            type: 'bar',
                            data: {
                                labels: this.prodiData.labels,
                                datasets: [{
                                    label: 'Skor Rata-rata',
                                    data: this.prodiData.values,
                                    backgroundColor: 'rgba(14, 165, 233, 0.6)',
                                    borderColor: 'rgba(14, 165, 233, 1)',
                                    borderWidth: 1
                                }]
                            },
                            options: { indexAxis: 'y', scales: { x: { beginAtZero: true, max: 100 } } }
                        });
                    }
                 }"
                 wire:ignore>
                <!-- Grafik Aktivitas Ujian (Line Chart) -->
                <div class="lg:col-span-3 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Aktivitas Ujian per Hari</h3>
                    <canvas x-ref="activityChart"></canvas>
                </div>
                <!-- Performa Rata-rata per Prodi (Bar Chart) -->
                <div class="lg:col-span-2 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Skor Rata-rata per Prodi</h3>
                    <canvas x-ref="prodiChart"></canvas>
                </div>
            </div>

            <!-- Tabel Ujian Terbaru -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 p-6 border-b border-gray-200 dark:border-gray-700">Ujian Terbaru yang Selesai</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($latestExams as $exam)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $exam->title }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $exam->prodi->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <a href="{{ route('panel.reports.exam-analysis') }}?exam_id={{ $exam->id }}" wire:navigate class="text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Analisis Detail &rarr;</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-6 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada data ujian yang selesai pada rentang waktu ini.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

