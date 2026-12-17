<?php

namespace App\Exports;

use App\Models\Question;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Illuminate\Support\Facades\DB;

class QuestionInventoryExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    /**
     * @return \Illuminate\Database\Query\Builder
     */
    public function query()
    {
        return Question::query()
            ->with(['prodi', 'subject'])
            ->withCount(['answers as usage_count'])
            ->addSelect([
                'correct_answers_count' => DB::table('student_answers')
                    ->select(DB::raw('count(*)'))
                    ->join('question_options', 'student_answers.question_option_id', '=', 'question_options.id')
                    ->whereColumn('student_answers.question_id', 'questions.id')
                    ->where('question_options.is_correct', true)
            ]);
    }

    /**
     * @return array
     */
    public function headings(): array
    {
        return [
            'ID Soal',
            'Butir Soal',
            'Program Studi',
            'Topik/Mata Kuliah',
            'Format Soal',
            'Jumlah Digunakan',
            'Persentase Jawaban Benar (%)',
        ];
    }

    /**
     * @param Question $question
     * @return array
     */
    public function map($question): array
    {
        $correctPercentage = ($question->usage_count > 0)
            ? round(($question->correct_answers_count / $question->usage_count) * 100)
            : 0;

        return [
            $question->id,
            $question->question_text,
            $question->prodi->name,
            $question->subject->name,
            $question->question_format,
            $question->usage_count,
            $correctPercentage,
        ];
    }
}
