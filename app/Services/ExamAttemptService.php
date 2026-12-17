<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ExamAttemptService
{
    /** Urutan opsi yang sama untuk tampilan ujian dan audit attempt ini. */
    public function orderedOptions(ExamAttempt $attempt, Question $question): Collection
    {
        return $question->options
            ->sortBy(fn (QuestionOption $option): string => hash(
                'sha256',
                "{$attempt->id}:{$question->id}:{$option->id}"
            ))
            ->values();
    }

    /** Gunakan sesi yang ada dan cegah pembuatan sesi ganda dari dua permintaan serentak. */
    public function resumeOrStartAttempt(Exam $exam, User $student): ExamAttempt
    {
        return DB::transaction(function () use ($exam, $student) {
            User::whereKey($student->id)->lockForUpdate()->firstOrFail();

            $attempts = ExamAttempt::where('user_id', $student->id)
                ->where('exam_id', $exam->id);

            $active = (clone $attempts)->where('status', 'in_progress')->latest('id')->first();
            if ($active) {
                $this->recordAttemptEvent($active, ExamAttemptEvent::RESUMED, null, [
                    'started' => $active->started_at !== null,
                ]);
                return $active;
            }

            $completed = (clone $attempts)->latest('id')->first();
            if ($completed) {
                return $completed;
            }

            abort_unless($exam->prodi_id === $student->prodi_id, 403);
            abort_unless($exam->start_time?->lessThanOrEqualTo(now()) && $exam->end_time?->greaterThanOrEqualTo(now()), 403);

            return $this->startAttempt($exam, $student);
        });
    }

    /** Tutup sesi yang tenggatnya lewat ketika peserta kembali setelah offline. */
    public function finishExpiredAttempt(ExamAttempt $attempt, array $clientPending = []): ExamAttempt
    {
        return $this->closeAttempt($attempt, ExamAttempt::REASON_TIMEOUT, $clientPending);
    }

    /**
     * Memulai sesi pengerjaan ujian untuk seorang mahasiswa.
     * Merakit soal secara dinamis berdasarkan aturan ujian.
     *
     * @param Exam $exam
     * @param User $student
     * @return ExamAttempt
     * @throws \Exception
     */
    public function startAttempt(Exam $exam, User $student): ExamAttempt
    {
        return DB::transaction(function () use ($exam, $student) {
            // 1. Buat record percobaan ujian (attempt)
            $attempt = ExamAttempt::create([
                'user_id' => $student->id,
                'exam_id' => $exam->id,
                'status' => 'in_progress',
            ]);

            // 2. Rakit soal berdasarkan resep/aturan ujian
            $questionIds = $this->assembleQuestionsForExam($exam);

            // Jika tidak ada soal yang bisa dirakit, lemparkan error
            if (empty($questionIds)) {
                throw new \Exception("Gagal merakit soal untuk ujian '{$exam->title}'. Pastikan bank soal mencukupi.");
            }

            $lockedQuestions = Question::whereIn('id', $questionIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($lockedQuestions->count() !== count($questionIds)) {
                throw new \Exception('Bank soal berubah saat sesi dibuat. Silakan coba lagi.');
            }

            // Salin kunci saat soal dibagikan; penilaian attempt ini selalu memakai salinan ini.
            $correctOptions = QuestionOption::whereIn('question_id', $questionIds)
                ->where('is_correct', true)
                ->get(['id', 'question_id'])
                ->groupBy('question_id');

            // 3. Acak urutan soal dan simpan ke tabel pivot 'attempt_question'
            $shuffledQuestions = collect($questionIds)->shuffle();
            $pivotData = [];
            foreach ($shuffledQuestions as $order => $questionId) {
                $keys = $correctOptions->get($questionId, collect());
                $pivotData[] = [
                    'exam_attempt_id' => $attempt->id,
                    'question_id' => $questionId,
                    'order' => $order + 1, // Urutan dimulai dari 1
                    'correct_option_id' => $keys->count() === 1 ? $keys->first()->id : null,
                    'key_valid' => $keys->count() === 1,
                ];
            }
            DB::table('attempt_question')->insert($pivotData);
            $this->recordAttemptEvent($attempt, ExamAttemptEvent::CREATED);

            return $attempt;
        });
    }

    /** Mulai hitung waktu tepat ketika peserta menekan tombol mulai. */
    public function beginAttempt(ExamAttempt $attempt): ExamAttempt
    {
        return DB::transaction(function () use ($attempt) {
            $activeAttempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($activeAttempt->status !== 'in_progress') {
                throw new InvalidArgumentException('Sesi ujian sudah berakhir.');
            }

            if ($activeAttempt->started_at === null) {
                $activeAttempt->update(['started_at' => now()]);
                $this->recordAttemptEvent($activeAttempt, ExamAttemptEvent::STARTED);
            }

            return $activeAttempt->load('exam');
        });
    }

    /** Satu acuan waktu untuk tampilan awal dan sinkronisasi timer. */
    public function timeState(ExamAttempt $attempt): array
    {
        $serverNow = now();
        $deadline = $attempt->started_at?->copy()->addMinutes($attempt->exam->duration_minutes);

        return [
            'started' => $deadline !== null,
            'status' => $attempt->status,
            'server_now_ms' => $serverNow->getTimestampMs(),
            'deadline_ms' => $deadline?->getTimestampMs(),
            'remaining_seconds' => $deadline
                ? max(0, (int) ceil($serverNow->diffInMilliseconds($deadline, false) / 1000))
                : $attempt->exam->duration_minutes * 60,
        ];
    }

    /**
     * Menyimpan atau memperbarui jawaban mahasiswa untuk sebuah soal.
     *
     * @param ExamAttempt $attempt
     * @param integer $questionId
     * @param integer $optionId
     * @param integer|null $revision Waktu server (ms) saat peserta memilih, menurut browser.
     * @return StudentAnswer Jawaban yang berlaku; opsinya berbeda dari $optionId bila permintaan ini usang.
     */
    public function saveAnswer(ExamAttempt $attempt, int $questionId, int $optionId, ?int $revision = null): StudentAnswer
    {
        try {
            return DB::transaction(function () use ($attempt, $questionId, $optionId, $revision) {
                $activeAttempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();

                abort_unless(Auth::id() === $activeAttempt->user_id, 403, 'Sesi ujian bukan milik Anda.');
                abort_unless($activeAttempt->status === 'in_progress' && $activeAttempt->started_at !== null, 409, 'Sesi ujian tidak aktif.');
                abort_if(
                    now()->greaterThanOrEqualTo($activeAttempt->started_at->copy()->addMinutes($activeAttempt->exam->duration_minutes)),
                    409,
                    'Waktu ujian telah habis.'
                );
                abort_unless(
                    DB::table('attempt_question')->where('exam_attempt_id', $activeAttempt->id)->where('question_id', $questionId)->exists(),
                    422,
                    'Soal tidak termasuk dalam sesi ujian.'
                );
                abort_unless(
                    QuestionOption::whereKey($optionId)->where('question_id', $questionId)->exists(),
                    422,
                    'Pilihan jawaban tidak sesuai dengan soal.'
                );

                $answer = $activeAttempt->answers()->firstOrNew(['question_id' => $questionId]);
                $previousOptionId = $answer->exists ? (int) $answer->question_option_id : null;

                // Revisi dari masa depan dibatasi agar jam perangkat yang salah tidak mengunci jawaban.
                $nowMs = now()->getTimestampMs();
                $revision = $revision === null ? $nowMs : max(1, min($revision, $nowMs));
                if ($answer->exists && $answer->client_revision !== null && $revision < $answer->client_revision) {
                    $this->recordAttemptEvent($activeAttempt, ExamAttemptEvent::ANSWER_STALE, $questionId, [
                        'ignored_option_id' => $optionId,
                        'ignored_revision' => $revision,
                        'selected_option_id' => $previousOptionId,
                        'revision' => $answer->client_revision,
                    ]);

                    return $answer;
                }

                if ($answer->exists && $previousOptionId === $optionId) {
                    // Waktu simpan tidak berubah karena pilihannya sama; hanya revisinya yang maju.
                    $answer->client_revision = $revision;
                    $answer->timestamps = false;
                    $answer->save();
                    $answer->timestamps = true;
                    $this->recordAttemptEvent($activeAttempt, ExamAttemptEvent::ANSWER_SAVED, $questionId, [
                        'selected_option_id' => $optionId,
                        'revision' => $revision,
                        'changed' => false,
                    ]);

                    return $answer;
                }

                $answer->question_option_id = $optionId;
                $answer->client_revision = $revision;
                $answer->save();
                $this->recordAttemptEvent($activeAttempt, ExamAttemptEvent::ANSWER_SAVED, $questionId, [
                    'previous_option_id' => $previousOptionId,
                    'selected_option_id' => $optionId,
                    'revision' => $revision,
                    'changed' => true,
                ]);

                return $answer;
            });
        } catch (Throwable $exception) {
            if (Auth::id() === $attempt->user_id) {
                try {
                    $this->recordAttemptEvent($attempt, ExamAttemptEvent::ANSWER_SAVE_FAILED, $questionId, [
                        'reason' => $this->answerSaveFailureReason($exception),
                        'http_status' => $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500,
                    ]);
                } catch (Throwable) {
                    // Simpan kegagalan asli sebagai respons utama jika database juga tidak menerima audit.
                }
            }

            throw $exception;
        }
    }

    /**
     * Rincian penilaian per soal; kunci yang tidak tunggal tidak memberi nilai.
     * Attempt baru dinilai dengan salinan kunci saat soal dibagikan (attempt_question);
     * attempt lama tanpa salinan dinilai dengan kunci di bank soal.
     */
    public function scoreBreakdown(ExamAttempt $attempt): Collection
    {
        $pivots = DB::table('attempt_question')
            ->where('exam_attempt_id', $attempt->id)
            ->orderBy('order')
            ->get(['question_id', 'correct_option_id', 'key_valid']);
        $optionsByQuestion = QuestionOption::whereIn('question_id', $pivots->pluck('question_id'))
            ->get()
            ->groupBy('question_id');
        $answers = $attempt->answers()->pluck('question_option_id', 'question_id');

        return $pivots->map(function ($pivot) use ($optionsByQuestion, $answers) {
            $questionId = (int) $pivot->question_id;
            $currentCorrect = $optionsByQuestion->get($questionId, collect())->where('is_correct', true);
            $currentKeyValid = $currentCorrect->count() === 1;
            $currentCorrectId = $currentKeyValid ? (int) $currentCorrect->first()->id : null;

            $hasSnapshot = $pivot->key_valid !== null;
            $keyIsValid = $hasSnapshot ? (bool) $pivot->key_valid : $currentKeyValid;
            $correctOptionId = $hasSnapshot
                ? ($keyIsValid ? (int) $pivot->correct_option_id : null)
                : $currentCorrectId;
            $selectedOptionId = $answers->get($questionId);

            return [
                'question_id' => $questionId,
                'selected_option_id' => $selectedOptionId === null ? null : (int) $selectedOptionId,
                'correct_option_id' => $correctOptionId,
                'key_issue' => !$keyIsValid,
                'is_correct' => $keyIsValid
                    && $selectedOptionId !== null
                    && (int) $selectedOptionId === $correctOptionId,
                'key_snapshot' => $hasSnapshot,
                // Kunci di bank soal sekarang berbeda dari kunci saat soal dibagikan.
                'key_changed' => $hasSnapshot && ($currentKeyValid !== $keyIsValid || $currentCorrectId !== $correctOptionId),
            ];
        });
    }

    /**
     * Menyelesaikan ujian, menghitung skor, dan membuat sertifikat jika lulus.
     *
     * @param ExamAttempt $attempt
     * @return ExamAttempt
     */
    public function submitAndCalculateScore(ExamAttempt $attempt): ExamAttempt
    {
        return $this->closeAttempt($attempt, ExamAttempt::REASON_MANUAL);
    }

    /** Semua pemicu penutupan melewati pemeriksaan status dan waktu yang sama. */
    private function closeAttempt(ExamAttempt $attempt, string $requestedReason, array $clientPending = []): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $requestedReason, $clientPending) {
            $attempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($attempt->status !== 'in_progress') {
                return $attempt;
            }

            if ($attempt->started_at === null) {
                abort_if($requestedReason !== ExamAttempt::REASON_TIMEOUT, 409, 'Ujian belum dimulai.');
                return $attempt;
            }

            $expired = now()->greaterThanOrEqualTo($attempt->started_at->copy()->addMinutes($attempt->exam->duration_minutes));
            if ($requestedReason === ExamAttempt::REASON_TIMEOUT && !$expired) {
                return $attempt;
            }

            $reason = $expired ? ExamAttempt::REASON_TIMEOUT : $requestedReason;
            if ($reason === ExamAttempt::REASON_VIOLATION) {
                abort_unless($attempt->violation_count >= 1, 409, 'Tidak ada pelanggaran yang tercatat.');
                $attempt->update([
                    'score' => 0,
                    'status' => 'failed',
                    'closure_reason' => $reason,
                    'submitted_at' => now(),
                ]);
                $this->recordAttemptEvent($attempt, ExamAttemptEvent::VIOLATION, null, [
                    ...$this->closureEvidence($attempt, $reason, $clientPending),
                    'violation_count' => $attempt->violation_count,
                ]);

                return $attempt;
            }

            $breakdown = $this->scoreBreakdown($attempt);
            $totalQuestions = $breakdown->count();
            $correctCount = $breakdown->where('is_correct', true)->count();
            $score = $totalQuestions > 0
                ? min(100, (int) round($correctCount / $totalQuestions * 100))
                : 0;

            // Tentukan status kelulusan
            $status = ($score >= $attempt->exam->passing_grade) ? 'passed' : 'failed';

            // Perbarui data attempt
            $attempt->update([
                'score' => $score,
                'status' => $status,
                'closure_reason' => $reason,
                'submitted_at' => now(),
            ]);
            $this->recordAttemptEvent($attempt, $reason === ExamAttempt::REASON_TIMEOUT
                ? ExamAttemptEvent::TIMEOUT
                : ExamAttemptEvent::SUBMITTED, null, [
                    ...$this->closureEvidence($attempt, $reason, $clientPending),
                    'score' => $score,
                ]);

            // *** PERBAIKAN DAN PENYEMPURNAAN DI SINI ***
            // Jika mahasiswa lulus DAN ujiannya memiliki template sertifikat, buat sertifikatnya.
            if ($status === 'passed' && $attempt->exam->certificateTemplate) {
                // Panggil CertificateService dari service container Laravel
                $certificateService = app(CertificateService::class);
                $certificateService->createRecordForAttempt($attempt);
            }

            return $attempt;
        });
    }

    /** Admin, atau dosen pembuat ujian, yang boleh memutuskan pelanggaran. */
    public function canReview(User $user, Exam $exam): bool
    {
        return $user->hasRole('Admin') || ($user->hasRole('Dosen') && (int) $exam->user_id === (int) $user->id);
    }

    /**
     * Keputusan pengawas atas pelanggaran yang tercatat. Sistem tidak pernah memutuskan sendiri.
     * Nilai 0 berlaku untuk ujian yang masih berjalan maupun yang sudah selesai; keadaan sebelumnya
     * disimpan di riwayat.
     */
    public function reviewViolation(ExamAttempt $attempt, string $decision, string $note): ExamAttempt
    {
        $note = trim($note);
        abort_unless(in_array($decision, ExamAttemptEvent::REVIEW_DECISIONS, true), 422, 'Keputusan tidak dikenal.');
        abort_if(mb_strlen($note) < 10 || mb_strlen($note) > 500, 422, 'Alasan keputusan harus 10 sampai 500 karakter.');

        return DB::transaction(function () use ($attempt, $decision, $note) {
            $attempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            abort_unless(Auth::user() && $this->canReview(Auth::user(), $attempt->exam), 403);
            abort_unless($attempt->violation_count >= 1, 409, 'Tidak ada pelanggaran yang tercatat.');
            abort_if($attempt->closure_reason === ExamAttempt::REASON_VIOLATION, 409, 'Ujian ini sudah diberi nilai 0 karena pelanggaran.');

            $before = $attempt->only(['status', 'score', 'closure_reason']);
            $certificateCode = null;

            if ($decision === ExamAttemptEvent::REVIEW_FAILED) {
                if ($attempt->status === 'in_progress') {
                    $attempt = $this->closeAttempt($attempt, ExamAttempt::REASON_VIOLATION);
                }

                // Ujian sudah selesai, atau tenggatnya lewat sehingga ditutup sebagai waktu habis.
                if ($attempt->closure_reason !== ExamAttempt::REASON_VIOLATION) {
                    $certificate = $attempt->certificate()->first();
                    $certificateCode = $certificate?->certificate_code;
                    $certificate?->delete();
                    $attempt->update([
                        'score' => 0,
                        'status' => 'failed',
                        'closure_reason' => ExamAttempt::REASON_VIOLATION,
                    ]);
                }
            }

            $this->recordAttemptEvent($attempt, ExamAttemptEvent::VIOLATION_REVIEWED, null, [
                'decision' => $decision,
                'note' => $note,
                'violation_count' => $attempt->violation_count,
                'before' => $before,
                'after' => $attempt->only(['status', 'score', 'closure_reason']),
                'revoked_certificate_code' => $certificateCode,
            ]);

            return $attempt;
        });
    }

    /** Bukti yang disimpan pada setiap penutupan, apa pun pemicunya. */
    private function closureEvidence(ExamAttempt $attempt, string $reason, array $clientPending): array
    {
        $pending = $this->sanitizePending($attempt, $clientPending);

        return [
            'reason' => $reason,
            'decided_by' => match ($reason) {
                ExamAttempt::REASON_MANUAL => 'peserta',
                ExamAttempt::REASON_VIOLATION => 'pengawas',
                default => 'sistem',
            },
            'status_before' => 'in_progress',
            'status_after' => $attempt->status,
            'deadline' => $attempt->started_at->copy()->addMinutes($attempt->exam->duration_minutes)->toIso8601String(),
            'answered_count' => $attempt->answers()->count(),
            'question_count' => DB::table('attempt_question')->where('exam_attempt_id', $attempt->id)->count(),
            'pending_count' => count($pending),
            'pending_answers' => $pending,
        ];
    }

    /**
     * Pilihan yang menurut browser belum sampai ke server. Hanya bukti untuk ditinjau:
     * tidak pernah ikut dinilai karena berasal dari perangkat peserta.
     */
    private function sanitizePending(ExamAttempt $attempt, array $clientPending): array
    {
        if ($clientPending === []) {
            return [];
        }

        $questionIds = DB::table('attempt_question')
            ->where('exam_attempt_id', $attempt->id)
            ->pluck('question_id')
            ->flip();

        return collect($clientPending)
            ->filter(fn ($item) => is_array($item)
                && is_numeric($item['question_id'] ?? null)
                && is_numeric($item['option_id'] ?? null)
                && $questionIds->has((int) $item['question_id']))
            ->unique(fn ($item) => (int) $item['question_id'])
            ->map(fn ($item) => [
                'question_id' => (int) $item['question_id'],
                'option_id' => (int) $item['option_id'],
                'revision' => is_numeric($item['revision'] ?? null) ? (int) $item['revision'] : null,
            ])
            ->values()
            ->all();
    }

    /** Catat hanya pemicu browser yang sah, sekali untuk satu kejadian. Ujian tetap berjalan. */
    public function recordViolation(ExamAttempt $attempt, string $cause, string $eventToken, array $clientPending = []): array
    {
        abort_unless(in_array($cause, ['tab_hidden', 'fullscreen_exit'], true), 422, 'Penyebab pelanggaran tidak dikenal.');
        abort_unless((bool) preg_match('/^[A-Za-z0-9-]{8,80}$/', $eventToken), 422, 'Token kejadian tidak valid.');

        $result = DB::transaction(function () use ($attempt, $cause, $eventToken, $clientPending) {
            $active = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            abort_unless(Auth::id() === $active->user_id, 403, 'Sesi ujian bukan milik Anda.');

            if ($active->status !== 'in_progress') {
                return ['attempt' => $active, 'recorded' => false, 'event' => null];
            }
            abort_unless($active->started_at !== null, 409, 'Ujian belum dimulai.');

            if (now()->greaterThanOrEqualTo($active->started_at->copy()->addMinutes($active->exam->duration_minutes))) {
                return ['attempt' => $this->closeAttempt($active, ExamAttempt::REASON_TIMEOUT, $clientPending), 'recorded' => false, 'event' => null];
            }

            if ($active->violations()->where('event_token', $eventToken)->exists()) {
                return ['attempt' => $active, 'recorded' => false, 'event' => null];
            }

            // visibilitychange dan fullscreenchange sering berasal dari satu perpindahan tab.
            $lastEvent = $active->violations()->latest('id')->first();
            if ($lastEvent && $lastEvent->occurred_at->greaterThan(now()->subSeconds(3))) {
                return ['attempt' => $active, 'recorded' => false, 'event' => null];
            }

            $event = $active->violations()->create([
                'event_token' => $eventToken,
                'cause' => $cause,
                'occurred_at' => now(),
            ]);
            $active->increment('violation_count');
            $active->refresh();
            $this->recordAttemptEvent($active, ExamAttemptEvent::VIOLATION_DETECTED, null, [
                'cause' => $cause,
                'violation_count' => $active->violation_count,
            ]);

            return ['attempt' => $active, 'recorded' => true, 'event' => $event];
        });

        if ($result['recorded']) {
            Log::warning('Pelanggaran ujian tercatat', [
                'attempt_id' => $result['attempt']->id,
                'user_id' => $result['attempt']->user_id,
                'cause' => $result['event']->cause,
                'occurred_at' => $result['event']->occurred_at->toIso8601String(),
                'violation_count' => $result['attempt']->violation_count,
                'closure_reason' => $result['attempt']->closure_reason,
            ]);
        }

        return $result;
    }

    private function recordAttemptEvent(ExamAttempt $attempt, string $eventType, ?int $questionId = null, array $metadata = []): void
    {
        $attempt->events()->create([
            'event_type' => $eventType,
            'question_id' => $questionId,
            'metadata' => $metadata ?: null,
            'actor_id' => Auth::id(),
            'request_id' => Context::get('request_id'),
            'occurred_at' => now(),
        ]);
    }

    private function answerSaveFailureReason(Throwable $exception): string
    {
        if ($exception instanceof HttpExceptionInterface) {
            return match ($exception->getStatusCode()) {
                409 => 'attempt_inactive_or_expired',
                422 => 'question_or_option_invalid',
                403 => 'attempt_forbidden',
                default => 'request_rejected',
            };
        }

        return 'save_error';
    }

    /**
     * Merakit ID soal berdasarkan aturan yang ada di sebuah ujian.
     *
     * @param Exam $exam
     * @return array
     */
    private function assembleQuestionsForExam(Exam $exam): array
    {
        $questionIds = new Collection();
        $rules = $exam->rules;

        if ($rules->isEmpty()) {
            throw new InvalidArgumentException("Ujian '{$exam->title}' tidak memiliki aturan pengambilan soal.");
        }

        foreach ($rules as $rule) {
            $ids = Question::where('prodi_id', $exam->prodi_id)
                ->where('subject_id', $rule->subject_id)
                ->where('is_active', true)
                // Pastikan tidak mengambil soal yang sudah terpilih oleh aturan lain
                ->whereNotIn('id', $questionIds)
                ->inRandomOrder()
                ->take($rule->question_count)
                ->pluck('id');

            if ($ids->count() < $rule->question_count) {
                $missingCount = $rule->question_count - $ids->count();
                throw new \Exception("Bank soal tidak memiliki cukup soal ({$missingCount} kurang) untuk Topik '{$rule->subject->name}' di Prodi '{$exam->prodi->name}'.");
            }

            $questionIds = $questionIds->merge($ids);
        }

        return $questionIds->unique()->all();
    }
}

