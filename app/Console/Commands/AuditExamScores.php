<?php

namespace App\Console\Commands;

use App\Models\ExamAttempt;
use App\Services\ExamAttemptService;
use Illuminate\Console\Command;

/**
 * Pemeriksaan rutin (hanya membaca) setelah ujian: skor tersimpan harus sama dengan hasil
 * hitung ulang, dan kunci di bank soal tidak boleh berubah dari salinan saat soal dibagikan.
 */
class AuditExamScores extends Command
{
    protected $signature = 'exam:audit-scores
        {--exam= : Hanya periksa ID ujian ini}
        {--since= : Hanya attempt yang selesai sejak tanggal ini (YYYY-MM-DD)}
        {--all : Ikut periksa attempt lama yang belum menyimpan salinan kunci}';

    protected $description = 'Periksa konsistensi skor ujian dengan rumus penilaian dan kunci jawaban (tanpa mengubah data)';

    public function handle(ExamAttemptService $service): int
    {
        $attempts = ExamAttempt::query()
            ->where('status', '!=', 'in_progress')
            ->when($this->option('exam'), fn ($q, $exam) => $q->where('exam_id', $exam))
            ->when($this->option('since'), fn ($q, $since) => $q->where('submitted_at', '>=', $since))
            // Bawaan: hanya attempt baru (punya salinan kunci); data lama dibiarkan apa adanya.
            ->unless($this->option('all'), fn ($q) => $q->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('attempt_question')
                ->whereColumn('attempt_question.exam_attempt_id', 'exam_attempts.id')
                ->whereNotNull('attempt_question.key_valid')))
            ->orderBy('id')
            ->get();

        $checked = 0;
        $problems = [];

        foreach ($attempts as $attempt) {
            $breakdown = $service->scoreBreakdown($attempt);
            $violation = $attempt->closure_reason === ExamAttempt::REASON_VIOLATION
                || ($attempt->closure_reason === null && (int) $attempt->violation_count >= 2 && (int) $attempt->score === 0);

            $expected = $violation ? 0 : ($breakdown->count() > 0
                ? min(100, (int) round($breakdown->where('is_correct', true)->count() / $breakdown->count() * 100))
                : 0);
            $keyChanged = $breakdown->where('key_changed', true)->count();
            $keyIssues = $breakdown->where('key_issue', true)->count();
            $checked++;

            $notes = [];
            if ((int) $attempt->score !== $expected) {
                $notes[] = "skor tersimpan {$attempt->score}, seharusnya {$expected}";
            }
            if ($keyChanged > 0) {
                $notes[] = "{$keyChanged} kunci di bank soal berubah sejak ujian";
            }
            if ($keyIssues > 0) {
                $notes[] = "{$keyIssues} soal kuncinya tidak tunggal";
            }
            if ($attempt->closure_reason === null) {
                $notes[] = 'alasan penutupan kosong';
            }
            if ($attempt->submitted_at && $attempt->answers()->where('updated_at', '>', $attempt->submitted_at)->exists()) {
                $notes[] = 'ada jawaban tersimpan setelah ujian ditutup';
            }

            if ($notes) {
                $problems[] = [$attempt->id, $attempt->exam_id, $attempt->submitted_at?->format('Y-m-d H:i'), implode('; ', $notes)];
            }
        }

        $consistent = $checked - count($problems);
        $percent = $checked > 0 ? round($consistent / $checked * 100, 2) : 100;
        $this->info("Attempt diperiksa: {$checked}. Tanpa temuan: {$consistent} ({$percent}%).");

        if ($problems) {
            $this->table(['Attempt', 'Ujian', 'Selesai', 'Temuan'], $problems);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
