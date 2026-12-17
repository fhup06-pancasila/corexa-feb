<?php

namespace Database\Seeders;

use App\Models\Prodi;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class QuestionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Hanya jalankan seeder ini di lingkungan development
        if (!app()->environment('local')) {
            return;
        }

        // Ambil data master yang dibutuhkan
        $dosen = User::role('Dosen')->first();
        $subjects = Subject::all();
        $questionsPerSubject = 15; // Buat 15 soal per matkul

        // Pengecekan untuk menghindari error jika data master kosong
        if (!$dosen || $subjects->isEmpty()) {
            $this->command->warn('Data Dosen atau Subject tidak ditemukan. Melewati QuestionSeeder.');
            return;
        }

        $this->command->info("Membuat {$questionsPerSubject} soal dummy untuk setiap mata kuliah...");

        foreach ($subjects as $subject) {
            // Tentukan prodi berdasarkan nama mata kuliah untuk data dummy yang lebih logis
            $prodiName = str_contains(strtolower($subject->name), 'manajemen') || str_contains(strtolower($subject->name), 'ekonomi') || str_contains(strtolower($subject->name), 'akuntansi')
                ? 'Manajemen'
                : 'Teknik Informatika';
            $prodi = Prodi::where('name', $prodiName)->first();

            // Lewati iterasi ini jika prodi tidak ditemukan
            if (!$prodi) {
                continue;
            }

            Question::factory($questionsPerSubject)
                ->make()
                ->each(function (Question $question) use ($prodi, $subject, $dosen) {
                    // Set relasi
                    $question->prodi_id = $prodi->id;
                    $question->subject_id = $subject->id;
                    $question->user_id = $dosen->id;
                    $question->save();

                    // Buat opsi jawaban yang sesuai dengan format soal
                    if ($question->question_format === 'A') {
                        // Tipe A: Pilihan Ganda Biasa
                        $correctOptionIndex = Arr::random([0, 1, 2, 3]);
                        for ($i = 0; $i < 4; $i++) {
                            QuestionOption::factory()->create([
                                'question_id' => $question->id,
                                'is_correct' => ($i === $correctOptionIndex),
                            ]);
                        }
                    } elseif ($question->question_format === 'B') {
                        // Tipe B: Sebab Akibat
                        $options = [
                            'Pernyataan benar, alasan benar, dan keduanya menunjukkan hubungan sebab-akibat.',
                            'Pernyataan benar, alasan benar, tetapi keduanya tidak menunjukkan hubungan sebab-akibat.',
                            'Pernyataan benar dan alasan salah.',
                            'Pernyataan salah dan alasan benar.',
                            'Pernyataan dan alasan keduanya salah.',
                        ];
                        $correctKey = Arr::random(['A', 'B', 'C', 'D', 'E']);
                        foreach($options as $index => $text) {
                            $question->options()->create([
                                'option_text' => $text,
                                'is_correct' => (chr(65 + $index) === $correctKey),
                            ]);
                        }
                    } elseif ($question->question_format === 'C') {
                        // Tipe C: Melengkapi Berganda
                        $options = [
                            'jika (1), (2), dan (3) benar',
                            'jika (1) dan (3) benar',
                            'jika (2) dan (4) benar', // Contoh variasi
                            'jika hanya (4) yang benar',
                        ];
                        $correctIndex = Arr::random([0, 1, 2, 3]);
                        foreach($options as $index => $text) {
                            $question->options()->create([
                                'option_text' => $text,
                                'is_correct' => ($index === $correctIndex),
                            ]);
                        }
                    }
                });
        }
    }
}

