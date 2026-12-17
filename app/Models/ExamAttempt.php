<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany; // Import kelas yang benar

class ExamAttempt extends Model
{
    use HasFactory;

    public const REASON_MANUAL = 'manual';
    public const REASON_TIMEOUT = 'timeout';
    public const REASON_VIOLATION = 'violation';

    protected $fillable = [
        'user_id',
        'exam_id',
        'score',
        'status',
        'closure_reason',
        'started_at',
        'submitted_at',
        'violation_count'
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function closureReasonLabel(): string
    {
        return match ($this->closure_reason) {
            self::REASON_MANUAL => 'Diselesaikan oleh peserta',
            self::REASON_TIMEOUT => 'Waktu ujian habis',
            self::REASON_VIOLATION => 'Pelanggaran aturan ujian',
            default => 'Alasan penutupan tidak tercatat',
        };
    }

    /**
     * Get the user (student) who owns the attempt.
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the exam for the attempt.
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * Get the answers for the attempt.
     */
    public function answers(): HasMany
    {
        return $this->hasMany(StudentAnswer::class);
    }

    public function violations(): HasMany
    {
        return $this->hasMany(ExamAttemptViolation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ExamAttemptEvent::class);
    }

    /**
     * Get the certificate associated with the attempt.
     */
    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class);
    }

    /**
     * Get the questions that were assembled for this attempt.
     */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'attempt_question')->withPivot('order')->orderBy('order');
    }
}

