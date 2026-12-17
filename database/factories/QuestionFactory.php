<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Question>
 */
class QuestionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Secara acak memilih format soal
        $format = $this->faker->randomElement(['A', 'B', 'C']);
        $questionText = '';
        $explanationText = '';

        switch ($format) {
            case 'B':
                // Membuat soal format Sebab-Akibat
                $statement = $this->faker->sentence(8);
                $reason = $this->faker->sentence(10);
                $questionText = "Pernyataan:\n{$statement}\n\nAlasan:\n{$reason}";
                $explanationText = "Jawaban yang tepat adalah A karena pernyataan benar, alasan benar, dan keduanya menunjukkan hubungan sebab-akibat yang jelas.";
                break;

            case 'C':
                // Membuat soal format Melengkapi Berganda
                $mainQuestion = $this->faker->sentence(7) . ":";
                $point1 = "(1) " . $this->faker->words(5, true);
                $point2 = "(2) " . $this->faker->words(5, true);
                $point3 = "(3) " . $this->faker->words(5, true);
                $questionText = "{$mainQuestion}\n{$point1}\n{$point2}\n{$point3}";
                $explanationText = "Jawaban yang tepat adalah D karena pernyataan (1), (2), dan (3) semuanya benar terkait dengan pertanyaan utama.";
                break;

            default: // Case 'A'
                // Membuat soal Pilihan Ganda biasa
                $questionText = "Manakah di antara pernyataan berikut yang paling tepat menjelaskan tentang " . strtolower($this->faker->bs()) . "?";
                $explanationText = "Opsi yang dipilih adalah yang paling akurat karena mencakup aspek-aspek kunci dari konsep yang ditanyakan.";
                break;
        }

        return [
            // Relasi (prodi_id, subject_id, user_id) akan diisi dari seeder

            // Metadata Akademik Dummy
            'tik' => 'TIK ' . $this->faker->randomElement(['1.1', '1.2', '2.1', '2.2']),
            'topic_module' => 'Topik ' . $this->faker->bs(),
            'cognitive_level' => $this->faker->randomElement(['C1', 'C2', 'C3', 'C4']),
            'difficulty_level' => $this->faker->randomElement(['Md', 'Sd', 'Sk']),
            'question_format' => $format,
            'indicator' => 'Mahasiswa dapat ' . $this->faker->sentence(4),

            // Konten Soal yang sudah disesuaikan
            'question_text' => $questionText,
            'explanation' => $explanationText,
        ];
    }
}

