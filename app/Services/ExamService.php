<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ExamService
{
    /**
     * Membuat paket ujian baru beserta aturan-aturannya dalam satu transaksi.
     *
     * @param array $examData Data utama ujian (title, prodi_id, duration, etc.)
     * @param array $rulesData Array dari aturan ujian [['subject_id' => x, 'question_count' => y], ...]
     * @param User $creator Pengguna (Dosen) yang membuat ujian
     * @return Exam
     * @throws \Exception
     */
    public function createExam(array $examData, array $rulesData, User $creator): Exam
    {
        $this->validateDuration($examData);

        if (empty($rulesData)) {
            throw new InvalidArgumentException('Ujian harus memiliki setidaknya satu aturan pengambilan soal.');
        }

        return DB::transaction(function () use ($examData, $rulesData, $creator) {
            // 1. Buat entitas ujian utama
            $exam = $creator->exams()->create([
                'title' => $examData['title'],
                'description' => $examData['description'],
                'prodi_id' => $examData['prodi_id'],
                // 'subject_id' => $examData['subject_id'], // <-- BARIS INI DIHAPUS KARENA MENYEBABKAN ERROR
                'duration_minutes' => $examData['duration_minutes'],
                'passing_grade' => $examData['passing_grade'],
                'start_time' => $examData['start_time'] ?? null,
                'end_time' => $examData['end_time'] ?? null,
                'certificate_template_id' => $examData['certificate_template_id'] ?? null,
            ]);

            // 2. Simpan setiap aturan (resep) yang terhubung dengan ujian ini
            $exam->rules()->createMany($rulesData);

            return $exam;
        });
    }

    /**
     * Memperbarui paket ujian beserta aturan-aturannya.
     * Aturan lama akan dihapus dan diganti dengan yang baru.
     *
     * @param Exam $exam Instance ujian yang akan diperbarui
     * @param array $examData Data utama ujian yang baru
     * @param array $rulesData Array dari aturan ujian yang baru
     * @return Exam
     * @throws \Exception
     */
    public function updateExam(Exam $exam, array $examData, array $rulesData): Exam
    {
        $this->validateDuration($examData);

        if (empty($rulesData)) {
            throw new InvalidArgumentException('Ujian harus memiliki setidaknya satu aturan pengambilan soal.');
        }

        return DB::transaction(function () use ($exam, $examData, $rulesData) {
            // 1. Perbarui data utama ujian
            $exam->update($examData);

            // 2. Hapus semua aturan lama untuk ujian ini
            $exam->rules()->delete();

            // 3. Buat kembali aturan baru berdasarkan data yang diberikan
            $exam->rules()->createMany($rulesData);

            // Muat ulang relasi rules agar data yang dikembalikan up-to-date
            return $exam->load('rules');
        });
    }

    private function validateDuration(array $examData): void
    {
        if (!isset($examData['duration_minutes'])
            || filter_var($examData['duration_minutes'], FILTER_VALIDATE_INT) !== Exam::DURATION_MINUTES) {
            throw new InvalidArgumentException('Durasi ujian harus 100 menit.');
        }
    }
}

