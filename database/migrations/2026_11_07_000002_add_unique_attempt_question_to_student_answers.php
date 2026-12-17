<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pertahankan jawaban yang paling akhir diubah untuk setiap soal dalam attempt.
        $duplicates = DB::table('student_answers')
            ->select('exam_attempt_id', 'question_id')
            ->groupBy('exam_attempt_id', 'question_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $group) {
            $keepId = DB::table('student_answers')
                ->where('exam_attempt_id', $group->exam_attempt_id)
                ->where('question_id', $group->question_id)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->value('id');

            DB::table('student_answers')
                ->where('exam_attempt_id', $group->exam_attempt_id)
                ->where('question_id', $group->question_id)
                ->where('id', '!=', $keepId)
                ->delete();
        }

        Schema::table('student_answers', function (Blueprint $table) {
            $table->unique(['exam_attempt_id', 'question_id'], 'student_answers_attempt_question_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            $table->dropUnique('student_answers_attempt_question_unique');
        });
    }
};
