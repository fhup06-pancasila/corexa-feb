<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\QuestionOption>
 */
class QuestionOptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // 'question_id' akan diisi dari seeder
            'option_text' => ucfirst($this->faker->words($this->faker->numberBetween(5, 12), true)) . '.',
            'is_correct' => false, // Defaultnya salah, akan di-override di seeder jika benar
            'score' => null,
        ];
    }
}

