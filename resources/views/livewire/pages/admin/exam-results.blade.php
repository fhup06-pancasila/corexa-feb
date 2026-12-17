<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';
    #[Url]
    public ?int $examFilter = null;
    #[Url]
    public string $statusFilter = '';

    public function updated($property): void
    {
        if (in_array($property, ['search', 'examFilter', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $attempts = ExamAttempt::query()
            ->with(['student', 'exam'])
            ->withCount('questions')
            ->when($this->search !== '', function ($query) {
                $term = "%{$this->search}%";
                $query->whereHas('student', fn ($q) => $q->where('name', 'like', $term)->orWhere('identifier', 'like', $term));
            })
            ->when($this->examFilter, fn ($query) => $query->where('exam_id', $this->examFilter))
            ->when($this->statusFilter === 'finished', fn ($query) => $query->where('status', '!=', 'in_progress'))
            ->when($this->statusFilter === 'in_progress', fn ($query) => $query->where('status', 'in_progress'))
            ->latest('id')
            ->paginate(15);

        return [
            'attempts' => $attempts,
            'exams' => Exam::orderBy('title')->get(['id', 'title']),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Hasil Ujian Mahasiswa</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-xl">
                <div class="p-4 flex flex-col md:flex-row gap-3 border-b dark:border-gray-700">
                    <x-text-input wire:model.live.debounce.300ms="search" placeholder="Cari nama atau NPM mahasiswa..." class="w-full md:flex-1"/>
                    <select wire:model.live="examFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                        <option value="">Semua ujian</option>
                        @foreach($exams as $exam)
                            <option value="{{ $exam->id }}">{{ $exam->title }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="statusFilter" class="border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md shadow-sm">
                        <option value="">Semua status</option>
                        <option value="finished">Selesai</option>
                        <option value="in_progress">Sedang mengerjakan</option>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                        <tr class="text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            <th class="px-4 py-3">Mahasiswa</th>
                            <th class="px-4 py-3">Ujian</th>
                            <th class="px-4 py-3">Jumlah Soal</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Skor</th>
                            <th class="px-4 py-3">Selesai</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-gray-100">
                        @forelse($attempts as $attempt)
                            <tr wire:key="attempt-{{ $attempt->id }}">
                                <td class="px-4 py-3">
                                    <div class="font-medium">{{ $attempt->student?->name ?? '-' }}</div>
                                    <div class="text-gray-500 dark:text-gray-400">{{ $attempt->student?->identifier }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $attempt->exam?->title ?? '-' }}</td>
                                <td class="px-4 py-3">{{ $attempt->questions_count }}</td>
                                <td class="px-4 py-3">
                                    @if($attempt->status === 'in_progress')
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Sedang mengerjakan</span>
                                    @else
                                        <span class="px-2 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Selesai</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-semibold">{{ $attempt->score ?? '-' }}</td>
                                <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $attempt->submitted_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.exam-results.show', $attempt) }}" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">Lihat jawaban</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada data ujian yang sesuai.</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="p-4 bg-gray-50 dark:bg-gray-700/50 border-t dark:border-gray-700">{{ $attempts->links() }}</div>
            </div>
        </div>
    </div>
</div>
