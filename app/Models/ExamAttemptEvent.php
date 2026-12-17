<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttemptEvent extends Model
{
    public $timestamps = false;

    public const CREATED = 'attempt_created';
    public const STARTED = 'attempt_started';
    public const RESUMED = 'attempt_resumed';
    public const ANSWER_SAVED = 'answer_saved';
    public const ANSWER_STALE = 'answer_stale_ignored';
    public const ANSWER_SAVE_FAILED = 'answer_save_failed';
    public const SUBMITTED = 'submitted';
    public const TIMEOUT = 'timeout';
    public const VIOLATION = 'violation';
    public const VIOLATION_DETECTED = 'violation_detected';
    public const VIOLATION_REVIEWED = 'violation_reviewed';

    public const REVIEW_CLEARED = 'cleared';
    public const REVIEW_FAILED = 'failed';
    public const REVIEW_DECISIONS = [self::REVIEW_CLEARED, self::REVIEW_FAILED];

    protected $fillable = [
        'event_type',
        'question_id',
        'metadata',
        'actor_id',
        'request_id',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function label(): string
    {
        return match ($this->event_type) {
            self::CREATED => 'Sesi ujian dibuat',
            self::STARTED => 'Ujian dimulai',
            self::RESUMED => 'Sesi ujian dilanjutkan',
            self::ANSWER_SAVED => 'Jawaban berhasil disimpan',
            self::ANSWER_STALE => 'Jawaban lama diabaikan',
            self::ANSWER_SAVE_FAILED => 'Jawaban gagal disimpan',
            self::SUBMITTED => 'Ujian dikumpulkan',
            self::TIMEOUT => 'Waktu ujian habis',
            self::VIOLATION_DETECTED => 'Pelanggaran terdeteksi',
            self::VIOLATION_REVIEWED => 'Keputusan pengawas atas pelanggaran',
            self::VIOLATION => 'Ujian diakhiri karena pelanggaran',
            default => 'Aktivitas ujian',
        };
    }
}
