<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionOption extends Model
{
    use HasFactory;

    protected $fillable = [
        'question_id',
        'option_text',
        'is_correct',
        'score',
    ];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (QuestionOption $option) {
            $question = Question::find($option->question_id);
            if ($question?->isUsed()) {
                $question->rejectHistoricalChange();
            }
        });

        static::updating(function (QuestionOption $option) {
            $originalQuestion = Question::find($option->getOriginal('question_id'));
            $newQuestion = Question::find($option->question_id);
            if ($originalQuestion?->isUsed()) {
                $originalQuestion->rejectHistoricalChange();
            }
            if ($newQuestion?->isUsed()) {
                $newQuestion->rejectHistoricalChange();
            }
        });

        static::deleting(function (QuestionOption $option) {
            $question = Question::find($option->question_id);
            if ($question?->isUsed()) {
                $question->rejectHistoricalChange();
            }
        });
    }

    /**
     * Get the question that owns the option.
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}

