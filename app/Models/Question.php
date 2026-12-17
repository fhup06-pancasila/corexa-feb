<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Validation\ValidationException;

class Question extends Model
{
    use HasFactory;

    protected $fillable = [
        'prodi_id',
        'subject_id',
        'user_id',
        'tik',
        'topic_module',
        'cognitive_level',
        'difficulty_level',
        'question_format',
        'indicator',
        'question_text',
        'explanation',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(function (Question $question) {
            if ($question->isUsed() && array_diff(array_keys($question->getDirty()), ['is_active'])) {
                $question->rejectHistoricalChange();
            }
        });

        static::deleting(function (Question $question) {
            if ($question->isUsed()) {
                $question->rejectHistoricalChange();
            }
        });
    }

    public function attempts(): BelongsToMany
    {
        return $this->belongsToMany(ExamAttempt::class, 'attempt_question');
    }

    public function isUsed(): bool
    {
        return $this->attempts()->exists();
    }

    public function rejectHistoricalChange(): never
    {
        throw ValidationException::withMessages([
            'question' => 'Soal sudah dipakai dalam ujian. Arsipkan soal lama dan buat soal baru untuk perubahan isi atau kunci.',
        ]);
    }

    /**
     * Get the prodi that owns the question.
     */
    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class);
    }

    /**
     * Get the subject that owns the question.
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * Get the user (author) who created the question.
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the options for the question (for multiple choice).
     */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class);
    }

    /**
     * Get the exact match answers for the question (for exact match type).
     */
    public function exactMatchAnswers(): HasMany
    {
        return $this->hasMany(ExactMatchAnswer::class);
    }

    /**
     * Get all the student answers submitted for this question.
     */
    public function answers(): HasMany
    {
        return $this->hasMany(StudentAnswer::class);
    }
}

