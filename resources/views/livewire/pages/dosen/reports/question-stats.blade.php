<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\Question;
use App\Models\Prodi;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use App\Exports\QuestionInventoryExport;
use Maatwebsite\Excel\Facades\Excel;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    public array $prodiDistributionData = [];
    public array $topicDistributionData = [];

    public function mount(): void
    {
        // Data untuk Sebaran Soal per Prodi (Pie Chart)
        $prodiDistribution = Prodi::withCount('questions')->get();
        $this->prodiDistributionData = [
            'labels' => $prodiDistribution->pluck('name')->toArray(),
            'values' => $prodiDistribution->pluck('questions_count')->toArray(),
        ];

        // Data untuk Sebaran Soal per Topik (Bar Chart)
        $topicDistribution = Subject::withCount('questions')->orderBy('questions_count', 'desc')->take(10)->get();
        $this->topicDistributionData = [
            'labels' => $topicDistribution->pluck('name')->toArray(),
            'values' => $topicDistribution->pluck('questions_count')->toArray(),
        ];
    }

    public function with(): array
    {
        // Data untuk Tabel Analisis Penggunaan Soal
        $questionStats = Question::with(['prodi', 'subject'])
            ->withCount(['answers as usage_count']) // Hitung berapa kali soal pernah dijawab
            ->addSelect([
                // Subquery untuk menghitung jumlah jawaban benar
                'correct_answers_count' => DB::table('student_answers')
                    ->select(DB::raw('count(*)'))
                    ->join('question_options', 'student_answers.question_option_id', '=', 'question_options.id')
                    ->whereColumn('student_answers.question_id', 'questions.id')
                    ->where('question_options.is_correct', true)
            ])
            ->paginate(10);

        return ['questionStats' => $questionStats];
    }

    public function exportInventory()
    {
        return Excel::download(new QuestionInventoryExport, 'inventaris-bank-soal.xlsx');
    }

}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Statistik Bank Soal
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-8">

            <!-- Header -->
            <div>
                <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Statistik Bank Soal</h3>
                <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Analisis kualitas dan kuantitas aset intelektual bank soal.</p>
            </div>

            <!-- Grafik -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8"
                 x-data="{
                    prodiChart: null,
                    topicChart: null,
                    init() {
                        this.drawProdiChart(@js($prodiDistributionData));
                        this.drawTopicChart(@js($topicDistributionData));
                    },
                    drawProdiChart(data) {
                        if (this.prodiChart) this.prodiChart.destroy();
                        this.prodiChart = new Chart(this.$refs.prodiChart, {
                            type: 'pie',
                            data: {
                                labels: data.labels,
                                datasets: [{
                                    data: data.values,
                                    backgroundColor: ['#4F46E5', '#10B981', '#F59E0B', '#EF4444', '#3B82F6', '#6D28D9', '#D946EF'],
                                }]
                            },
                            options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
                        });
                    },
                    drawTopicChart(data) {
                        if (this.topicChart) this.topicChart.destroy();
                        this.topicChart = new Chart(this.$refs.topicChart, {
                            type: 'bar',
                            data: {
                                labels: data.labels,
                                datasets: [{
                                    label: 'Jumlah Soal',
                                    data: data.values,
                                    backgroundColor: 'rgba(14, 165, 233, 0.6)',
                                    borderColor: 'rgba(14, 165, 233, 1)',
                                    borderWidth: 1
                                }]
                            },
                            options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
                        });
                    }
                 }"
                 wire:ignore>
                <div class="lg:col-span-1 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Sebaran Soal per Prodi</h3>
                    <canvas x-ref="prodiChart" class="mt-4"></canvas>
                </div>
                <div class="lg:col-span-2 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">10 Topik Soal Terbanyak</h3>
                    <canvas x-ref="topicChart" class="mt-4"></canvas>
                </div>
            </div>

            <!-- Tabel Analisis Penggunaan Soal -->
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700">
                <div class="p-6 flex justify-between items-center border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Analisis Penggunaan & Kualitas Soal</h3>
                    <x-primary-button wire:click="exportInventory">
                        <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                        Ekspor Inventaris
                    </x-primary-button>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Butir Soal</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Topik</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Total Penggunaan</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Tingkat Kebenaran</th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($questionStats as $question)
                            @php
                                $correctPercentage = ($question->usage_count > 0) ? round(($question->correct_answers_count / $question->usage_count) * 100) : 0;
                            @endphp
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-100 max-w-sm truncate">{{ $question->question_text }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">{{ $question->subject->name }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400 text-center">{{ $question->usage_count }}</td>
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400 text-center font-bold {{ $correctPercentage >= 75 ? 'text-green-600' : ($correctPercentage < 40 ? 'text-red-600' : 'text-yellow-600') }}">
                                    {{ $correctPercentage }}%
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500">Bank soal masih kosong.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($questionStats->hasPages())
                    <div class="p-4 bg-gray-50 dark:bg-gray-700/50">{{ $questionStats->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

