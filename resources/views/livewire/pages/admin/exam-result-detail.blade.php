<?php

use App\Models\ExamAttempt;
use App\Services\ExamAttemptService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ExamAttempt $attempt;

    public function mount(ExamAttempt $attempt): void
    {
        $this->attempt = $attempt->load(['student', 'exam']);
    }

    public function with(): array
    {
        $service = app(ExamAttemptService::class);
        $breakdown = $service->scoreBreakdown($this->attempt)->keyBy('question_id');

        // Opsi ditampilkan dalam urutan yang sama seperti yang dilihat mahasiswa saat ujian.
        $rows = $this->attempt->questions()->with('options')->get()->map(function ($question) use ($service, $breakdown) {
            $result = $breakdown->get($question->id);
            // Kunci yang ditandai adalah kunci yang dipakai menilai (salinan saat soal dibagikan bila ada).
            $options = $service->orderedOptions($this->attempt, $question)->values()->map(fn ($option, $index) => [
                'id' => $option->id,
                'letter' => chr(65 + $index),
                'text' => $option->option_text,
                'is_correct' => $result['key_issue']
                    ? (bool) $option->is_correct
                    : $option->id === $result['correct_option_id'],
            ]);
            $selected = $options->firstWhere('id', $result['selected_option_id']);
            $correct = $options->where('is_correct', true)->values();

            $status = match (true) {
                $result['selected_option_id'] === null => 'empty',
                $result['is_correct'] => 'correct',
                default => 'wrong',
            };

            return [
                'number' => $question->pivot->order,
                'question' => $question->question_text,
                'options' => $options,
                'selected_id' => $result['selected_option_id'],
                'selected' => $selected,
                'selected_missing' => $result['selected_option_id'] !== null && $selected === null,
                'correct' => $correct,
                'key_issue' => $result['key_issue'],
                'key_changed' => $result['key_changed'] ?? false,
                'key_legacy' => !($result['key_snapshot'] ?? false),
                'status' => $status,
            ];
        });

        $summary = [
            'total' => $rows->count(),
            'correct' => $rows->where('status', 'correct')->count(),
            'wrong' => $rows->where('status', 'wrong')->count(),
            'empty' => $rows->where('status', 'empty')->count(),
            'key_issues' => $rows->where('key_issue', true)->count(),
            'key_changed' => $rows->where('key_changed', true)->count(),
            'key_legacy' => $rows->where('key_legacy', true)->count(),
        ];

        // Rumus yang sama dengan ExamAttemptService::closeAttempt():
        // skor = benar / total x 100, dibulatkan ke bilangan bulat, maksimal 100.
        $raw = $summary['total'] > 0 ? $summary['correct'] / $summary['total'] * 100 : 0;
        $rounded = (int) round($raw);
        $calculation = [
            'raw' => $raw,
            'rounded' => $rounded,
            'capped' => min(100, $rounded),
            'per_question' => $summary['total'] > 0 ? 100 / $summary['total'] : 0,
            // Data lama belum menyimpan closure_reason; ujian yang ditutup karena 2 pelanggaran
            // tercatat dengan skor 0 dan violation_count >= 2.
            'violation' => $this->attempt->closure_reason === ExamAttempt::REASON_VIOLATION
                || ($this->attempt->closure_reason === null
                    && $this->attempt->status !== 'in_progress'
                    && (int) $this->attempt->violation_count >= 2
                    && (int) $this->attempt->score === 0),
        ];

        return [
            'rows' => $rows,
            'summary' => $summary,
            'calculation' => $calculation,
        ];
    }
}; ?>

<div x-data="{ tab: 'answers' }">
@php
    $statusLabel = ['correct' => 'Benar', 'wrong' => 'Salah', 'empty' => 'Tidak dijawab'];
    $statusClass = [
        'correct' => 'bg-green-100 text-green-800 dark:bg-green-900/50 dark:text-green-300',
        'wrong' => 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-300',
        'empty' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
    ];
    $keyText = fn ($row) => $row['key_issue']
        ? 'Kunci tidak valid ('.$row['correct']->count().' opsi ditandai benar)'
        : $row['correct']->map(fn ($o) => $o['letter'].'. '.$o['text'])->implode(', ');
@endphp
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Detail Hasil Ujian Mahasiswa</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <a href="{{ route('admin.exam-results.index') }}" wire:navigate class="inline-block text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">&larr; Kembali ke daftar hasil ujian</a>

            {{-- Identitas & skor --}}
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-6">
                    <dl class="grid gap-4 sm:grid-cols-2 text-sm flex-1">
                        <div><dt class="text-gray-500 dark:text-gray-400">Nama mahasiswa</dt><dd class="font-medium">{{ $attempt->student?->name ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500 dark:text-gray-400">NPM</dt><dd class="font-medium">{{ $attempt->student?->identifier ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500 dark:text-gray-400">Ujian</dt><dd class="font-medium">{{ $attempt->exam?->title ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500 dark:text-gray-400">Status</dt><dd class="font-medium">{{ $attempt->status === 'in_progress' ? 'Sedang mengerjakan' : 'Selesai' }}@if($attempt->closure_reason) &middot; {{ $attempt->closureReasonLabel() }}@endif</dd></div>
                        <div><dt class="text-gray-500 dark:text-gray-400">Mulai</dt><dd>{{ $attempt->started_at?->format('d/m/Y H:i:s') ?? '-' }}</dd></div>
                        <div><dt class="text-gray-500 dark:text-gray-400">Selesai</dt><dd>{{ $attempt->submitted_at?->format('d/m/Y H:i:s') ?? '-' }}</dd></div>
                    </dl>
                    <div class="text-center md:text-right">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Skor akhir</p>
                        <p class="text-5xl font-bold" data-testid="final-score">{{ $attempt->score ?? '-' }}</p>
                        @if($attempt->exam?->passing_grade !== null && $attempt->score !== null)
                            <p class="mt-1 text-sm {{ $attempt->score >= $attempt->exam->passing_grade ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400' }}">
                                {{ $attempt->score >= $attempt->exam->passing_grade ? 'Lulus' : 'Tidak lulus' }} (batas {{ $attempt->exam->passing_grade }})
                            </p>
                        @endif
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-900/50 p-3"><p class="text-2xl font-bold">{{ $summary['total'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400">Total soal</p></div>
                    <div class="rounded-lg bg-green-50 dark:bg-green-900/30 p-3"><p class="text-2xl font-bold text-green-700 dark:text-green-400">{{ $summary['correct'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400">Benar</p></div>
                    <div class="rounded-lg bg-red-50 dark:bg-red-900/30 p-3"><p class="text-2xl font-bold text-red-700 dark:text-red-400">{{ $summary['wrong'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400">Salah</p></div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-900/50 p-3"><p class="text-2xl font-bold">{{ $summary['empty'] }}</p><p class="text-xs text-gray-500 dark:text-gray-400">Tidak dijawab</p></div>
                </div>

                @if($calculation['violation'])
                    <p class="mt-4 text-sm text-red-700 dark:text-red-300">Skor akhir 0 karena ujian diakhiri akibat pelanggaran, meskipun rincian jawaban dapat berisi jawaban benar.</p>
                @endif
                @if($summary['key_issues'] > 0)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">{{ $summary['key_issues'] }} soal memiliki kunci jawaban tidak valid di sistem, sehingga tidak dihitung benar.</p>
                @endif
                @if($summary['key_legacy'] > 0)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300" data-testid="legacy-key-warning">Data lama: {{ $summary['key_legacy'] }} soal tidak menyimpan salinan kunci saat ujian. Rincian di halaman ini memakai kunci bank soal saat ini dan tidak dapat dijadikan bukti kunci historis.</p>
                @endif
                @if($summary['key_changed'] > 0)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300" data-testid="key-changed-warning">{{ $summary['key_changed'] }} soal kuncinya di bank soal sudah berbeda dari kunci saat ujian. Skor tetap dinilai dengan kunci saat ujian (yang ditandai di halaman ini).</p>
                @endif
            </div>

            {{-- Tab --}}
            <div class="border-b border-gray-200 dark:border-gray-700 flex gap-6 text-sm font-medium overflow-x-auto whitespace-nowrap" role="tablist">
                <button type="button" role="tab" @click="tab = 'answers'" :aria-selected="tab === 'answers'" :class="tab === 'answers' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="pb-3 border-b-2">Jawaban Mahasiswa</button>
                <button type="button" role="tab" @click="tab = 'key'" :aria-selected="tab === 'key'" :class="tab === 'key' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="pb-3 border-b-2">Kunci Jawaban Sistem</button>
                <button type="button" role="tab" @click="tab = 'compare'" :aria-selected="tab === 'compare'" :class="tab === 'compare' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="pb-3 border-b-2">Ringkasan Perbandingan</button>
                <button type="button" role="tab" @click="tab = 'calculation'" :aria-selected="tab === 'calculation'" :class="tab === 'calculation' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="pb-3 border-b-2">Rincian Perhitungan</button>
            </div>

            {{-- Tab 1: seluruh soal + jawaban mahasiswa (tanpa kunci) --}}
            <div x-show="tab === 'answers'" data-section="answers" class="space-y-4">
                @forelse($rows as $row)
                    <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                        <div class="flex flex-wrap justify-between gap-2">
                            <h3 class="font-semibold">Soal {{ $row['number'] }}</h3>
                            <span class="px-2 py-1 rounded-full text-xs font-semibold {{ $statusClass[$row['status']] }}">{{ $statusLabel[$row['status']] }}</span>
                        </div>
                        <p class="mt-3 whitespace-pre-line">{{ $row['question'] }}</p>
                        <ul class="mt-4 space-y-2 text-sm">
                            @foreach($row['options'] as $option)
                                @php $chosen = $option['id'] === $row['selected_id']; @endphp
                                <li class="flex items-start gap-3 p-3 rounded-lg border {{ $chosen ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/40' : 'border-gray-200 dark:border-gray-700' }}">
                                    <span class="font-semibold">{{ $option['letter'] }}.</span>
                                    <span class="flex-1">{{ $option['text'] }}</span>
                                    @if($chosen)<span class="text-xs font-semibold text-indigo-700 dark:text-indigo-300 whitespace-nowrap">Dipilih mahasiswa</span>@endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 text-sm">
                            <span class="text-gray-500 dark:text-gray-400">Jawaban mahasiswa:</span>
                            <span class="font-medium">
                                @if($row['selected']) {{ $row['selected']['letter'] }}. {{ $row['selected']['text'] }}
                                @elseif($row['selected_missing']) Pilihan sudah tidak tersedia di sistem
                                @else Tidak dijawab
                                @endif
                            </span>
                        </p>
                    </section>
                @empty
                    <div class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-500 dark:text-gray-400">Tidak ada soal pada ujian ini.</div>
                @endforelse
            </div>

            {{-- Tab 2: kunci jawaban yang tersimpan di sistem, terpisah dari jawaban mahasiswa --}}
            <div x-show="tab === 'key'" data-section="key" style="display: none;" class="space-y-4">
                @foreach($rows as $row)
                    <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                        <h3 class="font-semibold">Soal {{ $row['number'] }}</h3>
                        <p class="mt-3 whitespace-pre-line">{{ $row['question'] }}</p>
                        <ul class="mt-4 space-y-2 text-sm">
                            @foreach($row['options'] as $option)
                                <li class="flex items-start gap-3 p-3 rounded-lg border {{ $option['is_correct'] ? 'border-green-500 bg-green-50 dark:bg-green-900/30' : 'border-gray-200 dark:border-gray-700' }}">
                                    <span class="font-semibold">{{ $option['letter'] }}.</span>
                                    <span class="flex-1">{{ $option['text'] }}</span>
                                    @if($option['is_correct'])<span class="text-xs font-semibold text-green-700 dark:text-green-300 whitespace-nowrap">Kunci jawaban</span>@endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-3 text-sm {{ $row['key_issue'] ? 'text-amber-700 dark:text-amber-300' : '' }}">
                            <span class="text-gray-500 dark:text-gray-400">Kunci jawaban:</span>
                            <span class="font-medium">{{ $keyText($row) ?: 'Tidak ada opsi yang ditandai benar' }}</span>
                        </p>
                    </section>
                @endforeach
            </div>

            {{-- Tab 3: tabel ringkas jawaban vs kunci --}}
            <div x-show="tab === 'compare'" data-section="compare" style="display: none;" class="bg-white dark:bg-gray-800 shadow sm:rounded-xl overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-700/50">
                    <tr class="text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                        <th class="px-4 py-3">No</th>
                        <th class="px-4 py-3">Soal</th>
                        <th class="px-4 py-3">Jawaban Mahasiswa</th>
                        <th class="px-4 py-3">Kunci Jawaban</th>
                        <th class="px-4 py-3">Status</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700 text-gray-900 dark:text-gray-100">
                    @foreach($rows as $row)
                        <tr>
                            <td class="px-4 py-3 align-top">{{ $row['number'] }}</td>
                            <td class="px-4 py-3 align-top max-w-md">{{ \Illuminate\Support\Str::limit($row['question'], 120) }}</td>
                            <td class="px-4 py-3 align-top">{{ $row['selected'] ? $row['selected']['letter'].'. '.$row['selected']['text'] : ($row['selected_missing'] ? 'Pilihan tidak tersedia' : '-') }}</td>
                            <td class="px-4 py-3 align-top">{{ $keyText($row) ?: '-' }}</td>
                            <td class="px-4 py-3 align-top"><span class="px-2 py-1 rounded-full text-xs font-semibold {{ $statusClass[$row['status']] }}">{{ $statusLabel[$row['status']] }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tab 4: rincian perhitungan skor --}}
            <div x-show="tab === 'calculation'" data-section="calculation" style="display: none;" class="space-y-4">
                <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                    <h3 class="text-lg font-semibold">Rincian Perhitungan Skor</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        {{ $attempt->student?->name ?? '-' }} (NPM {{ $attempt->student?->identifier ?? '-' }}) &middot; {{ $attempt->exam?->title ?? '-' }}
                    </p>

                    <div class="mt-5 rounded-lg bg-gray-50 dark:bg-gray-900/50 p-4">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Rumus</p>
                        <p class="mt-1 font-semibold">skor = jumlah soal benar &divide; jumlah soal &times; 100, dibulatkan ke bilangan bulat, maksimal 100</p>
                    </div>

                    <div class="mt-4 rounded-lg border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-900/30 p-4" data-testid="calculation-formula">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Perhitungan untuk mahasiswa ini</p>
                        <p class="mt-1 text-2xl font-bold">
                            skor = {{ $summary['correct'] }} &divide; {{ $summary['total'] }} &times; 100 = {{ $calculation['rounded'] }}
                        </p>
                    </div>

                    <table class="mt-5 min-w-full text-sm divide-y divide-gray-200 dark:divide-gray-700">
                        <thead>
                        <tr class="text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                            <th class="py-2 pr-4">Langkah</th>
                            <th class="py-2 pr-4">Perhitungan</th>
                            <th class="py-2 text-right">Hasil</th>
                        </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        <tr><td class="py-2 pr-4">1. Jumlah soal pada ujian ini</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">seluruh soal pada attempt</td><td class="py-2 text-right font-semibold">{{ $summary['total'] }}</td></tr>
                        <tr><td class="py-2 pr-4">2. Jawaban benar</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">pilihan sama dengan kunci tunggal yang valid</td><td class="py-2 text-right font-semibold text-green-700 dark:text-green-400">{{ $summary['correct'] }}</td></tr>
                        <tr><td class="py-2 pr-4">3. Jawaban salah</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">tidak mengurangi nilai</td><td class="py-2 text-right font-semibold text-red-700 dark:text-red-400">{{ $summary['wrong'] }}</td></tr>
                        <tr><td class="py-2 pr-4">4. Tidak dijawab</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">dihitung salah</td><td class="py-2 text-right font-semibold">{{ $summary['empty'] }}</td></tr>
                        <tr><td class="py-2 pr-4">5. Nilai per soal</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">100 &divide; {{ $summary['total'] }}</td><td class="py-2 text-right font-semibold">{{ rtrim(rtrim(number_format($calculation['per_question'], 4, ',', '.'), '0'), ',') }}</td></tr>
                        <tr><td class="py-2 pr-4">6. Persentase benar</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">{{ $summary['correct'] }} &divide; {{ $summary['total'] }} &times; 100</td><td class="py-2 text-right font-semibold">{{ rtrim(rtrim(number_format($calculation['raw'], 4, ',', '.'), '0'), ',') }}</td></tr>
                        <tr><td class="py-2 pr-4">7. Dibulatkan ke bilangan bulat</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">round({{ rtrim(rtrim(number_format($calculation['raw'], 4, ',', '.'), '0'), ',') }})</td><td class="py-2 text-right font-semibold">{{ $calculation['rounded'] }}</td></tr>
                        <tr><td class="py-2 pr-4">8. Batas maksimal 100</td><td class="py-2 pr-4 text-gray-500 dark:text-gray-400">min(100, {{ $calculation['rounded'] }})</td><td class="py-2 text-right font-semibold">{{ $calculation['capped'] }}</td></tr>
                        <tr class="bg-gray-50 dark:bg-gray-900/50">
                            <td class="py-3 pr-4 font-semibold" colspan="2">Skor hasil perhitungan</td>
                            <td class="py-3 text-right text-xl font-bold">{{ $calculation['capped'] }}</td>
                        </tr>
                        <tr>
                            <td class="py-3 pr-4 font-semibold" colspan="2">Skor tersimpan di sistem (yang tampil sebagai skor akhir)</td>
                            <td class="py-3 text-right text-xl font-bold" data-testid="stored-score">{{ $attempt->score ?? '-' }}</td>
                        </tr>
                        </tbody>
                    </table>

                    <div class="mt-4 space-y-2 text-sm">
                        @if($calculation['violation'])
                            <p class="text-red-700 dark:text-red-300">Skor tersimpan 0 karena ujian diakhiri akibat pelanggaran. Pada kasus ini rumus di atas tidak dipakai, perhitungan di atas hanya menunjukkan hasil bila jawaban dinilai.</p>
                        @elseif($attempt->score === null)
                            <p class="text-amber-700 dark:text-amber-300">Ujian belum selesai, skor belum disimpan. Perhitungan di atas berdasarkan jawaban yang tersimpan saat ini.</p>
                        @elseif((int) $attempt->score === $calculation['capped'])
                            <p class="text-green-700 dark:text-green-400">Skor hasil perhitungan sama dengan skor tersimpan.</p>
                        @else
                            <p class="text-amber-700 dark:text-amber-300">Skor hasil perhitungan ({{ $calculation['capped'] }}) berbeda dengan skor tersimpan ({{ $attempt->score }}). Kemungkinan kunci jawaban atau soal diubah setelah ujian selesai pada data lama yang belum menyimpan salinan kunci; skor tersimpan tidak dihitung ulang otomatis.</p>
                        @endif
                        @if($summary['key_issues'] > 0)
                            <p class="text-amber-700 dark:text-amber-300">{{ $summary['key_issues'] }} soal memiliki kunci tidak valid (tidak ada atau lebih dari satu opsi benar) sehingga tidak dihitung benar.</p>
                        @endif
                        @if($attempt->exam?->passing_grade !== null && $attempt->score !== null)
                            <p>Status kelulusan: skor {{ $attempt->score }} {{ $attempt->score >= $attempt->exam->passing_grade ? '&ge;' : '&lt;' }} batas lulus {{ $attempt->exam->passing_grade }} &rarr; <strong>{{ $attempt->score >= $attempt->exam->passing_grade ? 'Lulus' : 'Tidak lulus' }}</strong>.</p>
                        @endif
                    </div>
                </section>

                <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                    <h3 class="font-semibold">Rincian per soal</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Setiap soal bernilai sama ({{ rtrim(rtrim(number_format($calculation['per_question'], 4, ',', '.'), '0'), ',') }} poin dari 100). Soal benar menyumbang nilai tersebut, soal salah atau kosong menyumbang 0.</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm divide-y divide-gray-200 dark:divide-gray-700">
                            <thead>
                            <tr class="text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">
                                <th class="py-2 pr-4">No</th>
                                <th class="py-2 pr-4">Status</th>
                                <th class="py-2 pr-4 text-right">Dihitung benar</th>
                                <th class="py-2 text-right">Kontribusi nilai</th>
                            </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach($rows as $row)
                                <tr>
                                    <td class="py-2 pr-4">{{ $row['number'] }}</td>
                                    <td class="py-2 pr-4"><span class="px-2 py-1 rounded-full text-xs font-semibold {{ $statusClass[$row['status']] }}">{{ $statusLabel[$row['status']] }}</span></td>
                                    <td class="py-2 pr-4 text-right">{{ $row['status'] === 'correct' ? 1 : 0 }}</td>
                                    <td class="py-2 text-right">{{ $row['status'] === 'correct' ? rtrim(rtrim(number_format($calculation['per_question'], 4, ',', '.'), '0'), ',') : 0 }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                            <tr class="font-semibold bg-gray-50 dark:bg-gray-900/50">
                                <td class="py-2 pr-4" colspan="2">Total</td>
                                <td class="py-2 pr-4 text-right">{{ $summary['correct'] }}</td>
                                <td class="py-2 text-right">{{ rtrim(rtrim(number_format($calculation['raw'], 4, ',', '.'), '0'), ',') }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
