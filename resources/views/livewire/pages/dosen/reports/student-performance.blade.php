<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\WithPagination;
use App\Models\User;
use App\Models\ExamAttempt;
use Livewire\Attributes\Url;
use App\Exports\StudentHistoryExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Str;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?User $selectedStudent = null;
    public array $stats = [];
    public array $performanceChartData = [];

    /**
     * Menjalankan pencarian saat properti $search diubah.
     */
    public function searchStudents()
    {
        if (empty($this->search)) {
            $this->selectedStudent = null;
            return [];
        }

        return User::role('Mahasiswa')
            ->where(function ($query) {
                $query->where('name', 'like', '%' . $this->search . '%')
                    ->orWhere('identifier', 'like', '%' . $this->search . '%');
            })
            ->with('prodi')
            ->take(5)
            ->get();
    }

    /**
     * Memuat laporan lengkap untuk mahasiswa yang dipilih.
     */
    public function loadStudentReport(int $studentId): void
    {
        $student = User::with(['prodi', 'examAttempts' => function($q){
            $q->whereNotNull('score')->with('exam')->latest('submitted_at');
        }])->findOrFail($studentId);

        $this->selectedStudent = $student;
        $this->search = $student->name;

        $completedAttempts = $student->examAttempts;

        $this->stats = [
            'average_score' => $completedAttempts->avg('score') ? round($completedAttempts->avg('score')) : 0,
            'total_certificates' => $student->certificates()->count(),
        ];

        // PERBAIKAN: Gunakan .values() untuk memastikan array memiliki key berurutan
        $this->performanceChartData = [
            'labels' => $completedAttempts->pluck('exam.title')->reverse()->values()->toArray(),
            'values' => $completedAttempts->pluck('score')->reverse()->values()->toArray(),
        ];

        $this->dispatch('update-performance-chart', performance: $this->performanceChartData);
    }

    public function with(): array
    {
        $attempts = collect();
        if ($this->selectedStudent) {
            $attempts = $this->selectedStudent->examAttempts()->paginate(5);
        }

        return [
            'searchResults' => $this->searchStudents(),
            'attempts' => $attempts,
        ];
    }

    public function exportHistory()
    {
        if (!$this->selectedStudent) return;
        $fileName = 'riwayat-ujian-' . Str::slug($this->selectedStudent->name) . '.xlsx';
        return Excel::download(new StudentHistoryExport($this->selectedStudent), $fileName);
    }

}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Performa Mahasiswa
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-12xl mx-auto sm:px-6 lg:px-8 space-y-8">

            <!-- Panel Diagnostik (Hanya untuk Admin) -->
            @role('Admin')
            <div class="bg-yellow-50 dark:bg-yellow-900/50 border-l-4 border-yellow-400 p-4 rounded-r-lg">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <svg class="h-5 w-5 text-yellow-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-yellow-700 dark:text-yellow-200">
                            Panel Diagnostik: Peran Anda saat ini adalah:
                            <strong class="font-semibold text-yellow-800 dark:text-yellow-100">
                                {{ auth()->user()->getRoleNames()->implode(', ') ?: 'Tidak ada peran' }}
                            </strong>
                        </p>
                    </div>
                </div>
            </div>
            @endrole

            <!-- Header & Kotak Pencarian -->
            <div class="flex flex-col md:flex-row justify-between items-start gap-4">
                <div>
                    <h3 class="text-3xl font-bold tracking-tight text-gray-900 dark:text-gray-100">Performa Mahasiswa</h3>
                    <p class="mt-1 text-lg text-gray-600 dark:text-gray-400">Cari dan analisis jejak akademik setiap mahasiswa.</p>
                </div>
                <div class="w-full md:w-1/3 relative">
                    <x-text-input wire:model.live.debounce.300ms="search" placeholder="Ketik Nama atau NPM Mahasiswa..." class="w-full"/>
                    @if(!empty($search) && !$selectedStudent)
                        <div class="absolute z-10 w-full mt-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg">
                            <ul class="max-h-60 overflow-y-auto">
                                @forelse($searchResults as $student)
                                    <li wire:key="{{ $student->id }}" wire:click="loadStudentReport({{ $student->id }})"
                                        class="p-3 cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700 border-b border-gray-200 dark:border-gray-700">
                                        <p class="font-semibold text-gray-800 dark:text-gray-200">{{ $student->name }}</p>
                                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $student->identifier }} - {{ $student->prodi->name }}</p>
                                    </li>
                                @empty
                                    <li class="p-3 text-center text-sm text-gray-500 dark:text-gray-400">Mahasiswa tidak ditemukan.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </div>
            </div>

            @if($selectedStudent)
                <div wire:key="student-report-{{ $selectedStudent->id }}" class="space-y-8">
                    <!-- Kartu Profil & Statistik Utama -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="lg:col-span-1 bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700 text-center">
                            {{-- Placeholder untuk foto profil --}}
                            <div class="w-24 h-24 rounded-full bg-gray-200 dark:bg-gray-700 mx-auto flex items-center justify-center">
                                <svg class="w-16 h-16 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                            </div>
                            <h3 class="mt-4 text-xl font-bold text-gray-900 dark:text-gray-100">{{ $selectedStudent->name }}</h3>
                            <p class="text-gray-500 dark:text-gray-400">{{ $selectedStudent->identifier }}</p>
                            <p class="mt-2 px-3 py-1 inline-block text-xs font-semibold rounded-full bg-indigo-100 text-indigo-800">{{ $selectedStudent->prodi->name }}</p>
                        </div>
                        <div class="lg:col-span-2 grid grid-cols-2 gap-6">
                            <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                                <h4 class="text-gray-500 dark:text-gray-400 font-medium">Skor Rata-rata</h4>
                                <p class="text-4xl font-bold text-indigo-600 dark:text-indigo-400 mt-2">{{ $stats['average_score'] }}</p>
                            </div>
                            <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700">
                                <h4 class="text-gray-500 dark:text-gray-400 font-medium">Sertifikat Diraih</h4>
                                <p class="text-4xl font-bold text-green-600 dark:text-green-400 mt-2">{{ $stats['total_certificates'] }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Grafik Tren Performa -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700"
                         x-data="{
                        chart: null,
                        data: @js($performanceChartData),
                        init() {
                            this.drawChart(this.data);
                            $wire.on('update-performance-chart', ({ performance }) => {
                                this.data = performance;
                                this.drawChart(this.data);
                            });
                        },
                        drawChart(data) {
                            if (this.chart) this.chart.destroy();
                            this.chart = new Chart(this.$refs.performanceChart, {
                                type: 'line',
                                data: {
                                    labels: data.labels,
                                    datasets: [{
                                        label: 'Skor Ujian',
                                        data: data.values,
                                        backgroundColor: 'rgba(79, 70, 229, 0.1)',
                                        borderColor: 'rgba(79, 70, 229, 1)',
                                        borderWidth: 2,
                                        tension: 0.3,
                                        fill: true,
                                    }]
                                },
                                options: { scales: { y: { beginAtZero: true, max: 100 } } }
                            });
                        }
                      }"
                         wire:ignore>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Tren Performa Ujian</h3>
                        <canvas x-ref="performanceChart" class="mt-4"></canvas>
                    </div>

                    <!-- Tabel Riwayat Ujian -->
                    <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-lg sm:rounded-2xl border border-gray-200 dark:border-gray-700">
                        <div class="p-6 flex justify-between items-center border-b border-gray-200 dark:border-gray-700">
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Riwayat Ujian Lengkap</h3>
                            <x-primary-button wire:click="exportHistory">
                                <svg class="w-5 h-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                Ekspor Riwayat
                            </x-primary-button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Nama Ujian</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Tanggal</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Skor</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase">Status</th>
                                    <th class="relative px-6 py-3"><span class="sr-only">Aksi</span></th>
                                </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($attempts as $attempt)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-6 py-4 text-sm font-medium text-gray-900 dark:text-gray-100">{{ $attempt->exam->title }}</td>
                                        <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">{{ $attempt->submitted_at->format('d M Y') }}</td>
                                        <td class="px-6 py-4 text-sm font-bold text-gray-900 dark:text-gray-100">{{ $attempt->score }}</td>
                                        <td class="px-6 py-4"><span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full {{ $attempt->status == 'passed' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $attempt->status == 'passed' ? 'Lulus' : 'Tidak Lulus' }}</span></td>
                                        <td class="px-6 py-4 text-right text-sm font-medium">
                                            <a href="{{ route('panel.reports.attempt.result', $attempt) }}" wire:navigate class="text-indigo-600 dark:text-indigo-400 hover:underline">Lihat Hasil</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-6 py-6 text-center text-sm text-gray-500">Mahasiswa ini belum pernah menyelesaikan ujian.</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($attempts->hasPages())
                            <div class="p-4 bg-gray-50 dark:bg-gray-700/50">{{ $attempts->links() }}</div>
                        @endif
                    </div>
                </div>
            @else
                <div class="text-center bg-white dark:bg-gray-800 rounded-lg shadow-md p-12">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                    <h3 class="mt-2 text-lg font-medium text-gray-900 dark:text-gray-100">Cari Mahasiswa</h3>
                    <p class="mt-1 text-md text-gray-500 dark:text-gray-400">Gunakan kotak pencarian di atas untuk menemukan mahasiswa dan melihat performa akademiknya.</p>
                </div>
            @endif
        </div>
    </div>
</div>

