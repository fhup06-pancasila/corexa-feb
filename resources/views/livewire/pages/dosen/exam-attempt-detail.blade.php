<?php

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Services\ExamAttemptService;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Exam $exam;
    public ExamAttempt $attempt;
    public string $reviewNote = '';

    public function reviewViolation(string $decision, ExamAttemptService $service): void
    {
        $this->reviewNote = trim($this->reviewNote);
        $this->validate(
            ['reviewNote' => 'required|string|min:10|max:500'],
            [
                'reviewNote.required' => 'Alasan keputusan wajib diisi.',
                'reviewNote.min' => 'Alasan keputusan minimal 10 karakter.',
                'reviewNote.max' => 'Alasan keputusan maksimal 500 karakter.',
            ]
        );
        $this->attempt = $service->reviewViolation($this->attempt, $decision, $this->reviewNote)->load('student');
        $this->reset('reviewNote');
    }

    public function mount(Exam $exam, ExamAttempt $attempt): void
    {
        abort_unless(app(ExamAttemptService::class)->canReview(auth()->user(), $exam), 403);
        abort_unless($attempt->exam_id === $exam->id, 404);

        $this->exam = $exam;
        $this->attempt = $attempt->load('student');
    }

    public function with(): array
    {
        $service = app(ExamAttemptService::class);
        $questions = $this->attempt->questions()->with('options')->get();
        $answers = $this->attempt->answers()->get()->keyBy('question_id');
        $breakdown = $service->scoreBreakdown($this->attempt)->keyBy('question_id');
        $questionNumbers = $questions->mapWithKeys(fn ($question) => [$question->id => $question->pivot->order]);
        $optionLabels = [];

        foreach ($questions as $question) {
            foreach ($service->orderedOptions($this->attempt, $question) as $index => $option) {
                $optionLabels[$question->id][$option->id] = chr(65 + $index).'. '.$option->option_text;
            }
        }

        $rows = $questions->map(function ($question) use ($service, $answers, $breakdown) {
            $score = $breakdown->get($question->id);
            $options = $service->orderedOptions($this->attempt, $question);
            $optionLabel = function (?int $optionId) use ($options): ?string {
                if ($optionId === null) return null;
                $index = $options->search(fn ($option) => $option->id === $optionId);
                if ($index === false) return 'Pilihan tidak tersedia';
                return chr(65 + $index).'. '.$options[$index]->option_text;
            };

            return [
                'number' => $question->pivot->order,
                'question' => $question->question_text,
                'selected' => $optionLabel($score['selected_option_id']) ?? 'Kosong',
                'key' => $score['key_issue'] ? 'Kunci tidak valid' : $optionLabel($score['correct_option_id']),
                'status' => $score['key_issue'] ? 'Salah (kunci tidak valid)' : ($score['is_correct'] ? 'Benar' : 'Salah'),
                'is_correct' => $score['is_correct'],
                'saved_at' => $answers->get($question->id)?->updated_at,
            ];
        });

        $correctCount = $breakdown->where('is_correct', true)->count();

        // Penutupan menyimpan bukti yang sama untuk semua alasan.
        $closureDetail = function (array $metadata): string {
            $parts = [];
            if (isset($metadata['answered_count'], $metadata['question_count'])) {
                $parts[] = "jawaban diterima server {$metadata['answered_count']} dari {$metadata['question_count']} soal";
            }
            if (!empty($metadata['pending_count'])) {
                $parts[] = "{$metadata['pending_count']} jawaban belum terkirim dari perangkat peserta dan tidak dinilai";
            }
            if (!empty($metadata['deadline'])) {
                $parts[] = 'batas waktu '.\Illuminate\Support\Carbon::parse($metadata['deadline'])->timezone(config('app.timezone'))->format('d/m/Y H:i:s');
            }

            return $parts === [] ? '' : '; '.implode('; ', $parts);
        };

        $history = $this->attempt->events()
            ->with('actor:id,name')
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(function (ExamAttemptEvent $event) use ($questionNumbers, $optionLabels, $closureDetail) {
                $metadata = $event->metadata ?? [];
                $questionNumber = $event->question_id === null
                    ? null
                    : $questionNumbers->get($event->question_id);
                $optionLabel = fn ($id) => $optionLabels[$event->question_id][$id] ?? ($id ? "Pilihan #{$id}" : null);
                $detail = match ($event->event_type) {
                    ExamAttemptEvent::ANSWER_SAVED => !empty($metadata['changed']) && !empty($metadata['previous_option_id'])
                        ? 'Jawaban diubah dari '.$optionLabel($metadata['previous_option_id']).' menjadi '.$optionLabel($metadata['selected_option_id'])
                        : 'Jawaban tersimpan: '.($optionLabel($metadata['selected_option_id']) ?? 'kosong'),
                    ExamAttemptEvent::ANSWER_STALE => 'Pilihan '.$optionLabel($metadata['ignored_option_id'] ?? null).' datang terlambat dari tab atau perangkat lain; yang berlaku '.$optionLabel($metadata['selected_option_id'] ?? null),
                    ExamAttemptEvent::ANSWER_SAVE_FAILED => 'Penyimpanan gagal: '.match ($metadata['reason'] ?? '') {
                        'attempt_inactive_or_expired' => 'attempt tidak aktif atau waktu ujian habis',
                        'question_or_option_invalid' => 'soal atau pilihan tidak sesuai dengan attempt',
                        'attempt_forbidden' => 'akses attempt ditolak',
                        default => 'kesalahan penyimpanan',
                    },
                    ExamAttemptEvent::VIOLATION_DETECTED => 'Penyebab: '.match ($metadata['cause'] ?? '') {
                        'tab_hidden' => 'berpindah tab atau jendela',
                        'fullscreen_exit' => 'keluar dari layar penuh',
                        default => 'tidak diketahui',
                    },
                    ExamAttemptEvent::VIOLATION_REVIEWED => ($metadata['decision'] ?? '') === ExamAttemptEvent::REVIEW_FAILED
                        ? 'Nilai 0 (sebelumnya '.($metadata['before']['score'] ?? 'belum dinilai').'). Alasan: '.($metadata['note'] ?? '-')
                            .(!empty($metadata['revoked_certificate_code']) ? ' Sertifikat '.$metadata['revoked_certificate_code'].' dicabut.' : '')
                        : 'Tidak ada sanksi. Alasan: '.($metadata['note'] ?? '-'),
                    ExamAttemptEvent::SUBMITTED => 'Nilai akhir: '.($metadata['score'] ?? '-').$closureDetail($metadata),
                    ExamAttemptEvent::TIMEOUT => 'Ujian ditutup saat batas waktu tercapai'.$closureDetail($metadata),
                    ExamAttemptEvent::VIOLATION => 'Ujian ditutup setelah '.($metadata['violation_count'] ?? '-').' pelanggaran'.$closureDetail($metadata),
                    default => null,
                };

                return [
                    'label' => $event->label(),
                    'question' => $questionNumber ? "Soal {$questionNumber}" : ($event->question_id ? "ID soal {$event->question_id}" : null),
                    'detail' => $detail,
                    'actor' => $event->actor?->name,
                    'request_id' => $event->request_id,
                    'occurred_at' => $event->occurred_at,
                ];
            });

        return [
            'rows' => $rows,
            'correctCount' => $correctCount,
            'legacyKeyCount' => $breakdown->where('key_snapshot', false)->count(),
            'totalQuestions' => $breakdown->count(),
            'lastSavedAt' => $answers->sortByDesc('updated_at')->first()?->updated_at,
            'history' => $history,
            'violations' => $this->attempt->violations()->orderBy('id')->get(),
        ];
    }
}; ?>

<div>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Detail Attempt: {{ $exam->title }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <a href="{{ route('panel.exams.monitor', $exam) }}" wire:navigate class="inline-block text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">&larr; Kembali ke monitor</a>

            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                <h3 class="text-lg font-semibold mb-4">Peserta dan hasil</h3>
                <dl class="grid gap-4 sm:grid-cols-2 text-sm">
                    <div><dt class="text-gray-500 dark:text-gray-400">Nama peserta</dt><dd class="font-medium">{{ $attempt->student->name }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">NPM</dt><dd class="font-medium">{{ $attempt->student->identifier }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Ujian</dt><dd class="font-medium">{{ $exam->title }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Status</dt><dd class="font-medium">{{ $attempt->status === 'in_progress' ? 'Sedang mengerjakan' : 'Selesai' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Nilai akhir</dt><dd class="font-medium">{{ $attempt->score === null ? 'Belum dinilai' : $attempt->score }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Jawaban benar</dt><dd class="font-medium">{{ $correctCount }} dari {{ $totalQuestions }} soal</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Alasan selesai</dt><dd class="font-medium">{{ $attempt->closure_reason ? $attempt->closureReasonLabel() : '-' }}</dd></div>
                    <div><dt class="text-gray-500 dark:text-gray-400">Jawaban terakhir tersimpan</dt><dd class="font-medium">{{ $lastSavedAt?->format('d/m/Y H:i:s') ?? 'Belum ada jawaban' }}</dd></div>
                </dl>
                @if($attempt->closure_reason === ExamAttempt::REASON_VIOLATION)
                    <p class="mt-4 text-sm text-red-700 dark:text-red-300">Nilai akhir 0 karena ujian diakhiri akibat pelanggaran, meskipun rincian jawaban dapat berisi pilihan benar.</p>
                @elseif($attempt->score !== null)
                    <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">Nilai dihitung dari jumlah jawaban benar dibagi jumlah soal, lalu dibulatkan ke bilangan bulat.</p>
                @endif
            </div>

            @if($attempt->violation_count > 0)
                <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                    <h3 class="text-lg font-semibold">Tinjauan pelanggaran</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ $attempt->violation_count }} kejadian tercatat. Notifikasi atau dialog perangkat juga dapat terbaca sebagai pelanggaran, jadi periksa waktunya dan minta keterangan peserta.</p>
                    @if($violations->isNotEmpty())
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach($violations as $violation)
                                <li>{{ $violation->occurred_at->format('d/m/Y H:i:s') }}: {{ $violation->cause === 'tab_hidden' ? 'berpindah tab atau jendela' : 'keluar dari layar penuh' }}</li>
                            @endforeach
                        </ul>
                    @endif

                    @if($attempt->closure_reason !== ExamAttempt::REASON_VIOLATION)
                        <div class="mt-4">
                            <x-input-label for="review_note" value="Alasan keputusan" />
                            <textarea wire:model="reviewNote" id="review_note" rows="3" maxlength="500" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"></textarea>
                            <x-input-error :messages="$errors->get('reviewNote')" class="mt-2" />
                        </div>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <x-secondary-button type="button" wire:click="reviewViolation('cleared')" wire:loading.attr="disabled">Tidak ada sanksi</x-secondary-button>
                            <x-danger-button type="button" wire:click="reviewViolation('failed')" wire:loading.attr="disabled"
                                wire:confirm="{{ $attempt->status === 'in_progress' ? 'Akhiri ujian peserta ini sekarang dengan nilai 0?' : 'Ubah nilai peserta ini menjadi 0? Sertifikatnya, bila ada, ikut dicabut.' }} Tindakan ini tidak dapat dibatalkan dari aplikasi.">
                                {{ $attempt->status === 'in_progress' ? 'Akhiri ujian dengan nilai 0' : 'Beri nilai 0' }}
                            </x-danger-button>
                        </div>
                    @endif
                </section>
            @endif

            @if($legacyKeyCount > 0)
                <p class="rounded-md bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-testid="legacy-key-warning">Attempt lama: {{ $legacyKeyCount }} soal tidak menyimpan salinan kunci saat ujian. Status benar/salah di halaman ini memakai kunci bank soal saat ini dan tidak dapat dijadikan bukti kunci historis.</p>
            @endif

            <div class="space-y-4">
                @forelse($rows as $row)
                    <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                        <div class="flex flex-wrap justify-between gap-2">
                            <h3 class="font-semibold">Soal {{ $row['number'] }}</h3>
                            <span class="text-sm font-semibold {{ $row['is_correct'] ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400' }}">{{ $row['status'] }}</span>
                        </div>
                        <p class="mt-3 whitespace-pre-line">{{ $row['question'] }}</p>
                        <dl class="mt-4 grid gap-3 sm:grid-cols-2 text-sm">
                            <div><dt class="text-gray-500 dark:text-gray-400">Pilihan peserta</dt><dd class="font-medium">{{ $row['selected'] }}</dd></div>
                            <div><dt class="text-gray-500 dark:text-gray-400">Kunci jawaban</dt><dd class="font-medium">{{ $row['key'] }}</dd></div>
                            <div><dt class="text-gray-500 dark:text-gray-400">Terakhir disimpan</dt><dd>{{ $row['saved_at']?->format('d/m/Y H:i:s') ?? '-' }}</dd></div>
                        </dl>
                    </section>
                @empty
                    <div class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-500 dark:text-gray-400">Tidak ada soal pada attempt ini.</div>
                @endforelse
            </div>

            <section class="bg-white dark:bg-gray-800 shadow sm:rounded-xl p-6 text-gray-900 dark:text-gray-100">
                <h3 class="text-lg font-semibold">Riwayat aktivitas attempt</h3>
                <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">Riwayat ini tersedia sejak pencatatan aktivitas diaktifkan. Aktivitas sebelum fitur ini tidak dapat direkonstruksi dari jawaban terkini.</p>
                @if($history->isEmpty())
                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Belum ada riwayat aktivitas untuk attempt ini.</p>
                @else
                    <ol class="mt-4 divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($history as $event)
                            <li class="py-3 flex flex-col gap-1 sm:flex-row sm:justify-between sm:gap-6">
                                <div>
                                    <p class="font-medium">{{ $event['label'] }}@if($event['question']) <span class="text-gray-500 dark:text-gray-400">({{ $event['question'] }})</span>@endif</p>
                                    @if($event['detail'])<p class="text-sm text-gray-600 dark:text-gray-400">{{ $event['detail'] }}</p>@endif
                                    @if($event['request_id'])<p class="text-xs text-gray-400 dark:text-gray-500">Akun: {{ $event['actor'] ?? '-' }} &middot; ID permintaan: {{ $event['request_id'] }}</p>@endif
                                </div>
                                <time class="text-sm text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ $event['occurred_at']->format('d/m/Y H:i:s') }}</time>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>
</div>
