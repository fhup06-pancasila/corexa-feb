<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan data ujian yang hanya membaca. Jalankan sebelum menambah constraint database
 * dan sesudah ujian besar. Keluaran berisi ID saja, tanpa nama atau NPM peserta.
 */
class AuditExamIntegrity extends Command
{
    protected $signature = 'exam:audit-integrity {--limit=10 : Jumlah contoh ID per temuan}';

    protected $description = 'Periksa konsistensi data ujian, soal, dan jawaban (tanpa mengubah data)';

    public function handle(): int
    {
        $limit = max(0, (int) $this->option('limit'));
        $rows = [];
        $found = false;

        foreach ($this->checks() as [$label, $query, $column]) {
            // Dibungkus subquery agar hitungan benar juga untuk query dengan GROUP BY.
            $count = DB::query()->fromSub($query, 'temuan')->count();
            $samples = $count > 0 && $limit > 0
                ? DB::query()->fromSub($query, 'temuan')->orderBy($column)->limit($limit)->pluck($column)->implode(', ')
                : '-';
            $rows[] = [$label, $count, $samples];
            $found = $found || $count > 0;
        }

        $this->table(['Pemeriksaan', 'Jumlah', 'Contoh ID'], $rows);

        $legacy = DB::table('attempt_question')->whereNull('key_valid')->distinct()->count('exam_attempt_id');
        $this->line("Info: {$legacy} attempt lama tidak menyimpan salinan kunci saat ujian.");

        if ($found) {
            $this->warn('Ada temuan. Tinjau datanya; perintah ini tidak mengubah apa pun.');

            return self::FAILURE;
        }

        $this->info('Tidak ada temuan.');

        return self::SUCCESS;
    }

    /** @return array<int, array{string, Builder, string}> */
    private function checks(): array
    {
        return [
            [
                'Peserta dengan lebih dari satu attempt pada ujian yang sama (ID attempt pertama)',
                DB::table('exam_attempts')->selectRaw('MIN(id) as id')->groupBy('user_id', 'exam_id')->havingRaw('COUNT(*) > 1'),
                'id',
            ],
            [
                'Soal pilihan ganda aktif tanpa tepat satu kunci (ID soal)',
                DB::table('questions')
                    ->leftJoin('question_options', fn ($join) => $join->on('question_options.question_id', '=', 'questions.id')
                        ->where('question_options.is_correct', true))
                    ->where('questions.is_active', true)
                    ->whereIn('questions.question_format', ['A', 'B', 'C'])
                    ->select('questions.id')
                    ->groupBy('questions.id')
                    ->havingRaw('COUNT(question_options.id) <> 1'),
                'id',
            ],
            [
                'Jawaban dengan opsi milik soal lain (ID jawaban)',
                DB::table('student_answers')
                    ->join('question_options', 'question_options.id', '=', 'student_answers.question_option_id')
                    ->whereColumn('question_options.question_id', '<>', 'student_answers.question_id')
                    ->select('student_answers.id'),
                'id',
            ],
            [
                'Jawaban untuk soal di luar attempt (ID jawaban)',
                DB::table('student_answers')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')
                        ->from('attempt_question')
                        ->whereColumn('attempt_question.exam_attempt_id', 'student_answers.exam_attempt_id')
                        ->whereColumn('attempt_question.question_id', 'student_answers.question_id'))
                    ->select('student_answers.id'),
                'id',
            ],
            [
                'Nomor urut soal ganda dalam satu attempt (ID attempt)',
                DB::table('attempt_question')->select('exam_attempt_id')->distinct()
                    ->groupBy('exam_attempt_id', 'order')->havingRaw('COUNT(*) > 1'),
                'exam_attempt_id',
            ],
            [
                'Salinan kunci menunjuk opsi milik soal lain (ID attempt)',
                DB::table('attempt_question')
                    ->join('question_options', 'question_options.id', '=', 'attempt_question.correct_option_id')
                    ->whereColumn('question_options.question_id', '<>', 'attempt_question.question_id')
                    ->select('attempt_question.exam_attempt_id')->distinct(),
                'exam_attempt_id',
            ],
            [
                'Attempt selesai tanpa waktu selesai (ID attempt)',
                DB::table('exam_attempts')->where('status', '<>', 'in_progress')->whereNull('submitted_at')->select('id'),
                'id',
            ],
            [
                'Attempt selesai tanpa alasan penutupan (ID attempt)',
                DB::table('exam_attempts')->where('status', '<>', 'in_progress')->whereNull('closure_reason')->select('id'),
                'id',
            ],
        ];
    }
}
