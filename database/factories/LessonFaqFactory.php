<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\LessonFaq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LessonFaq>
 */
class LessonFaqFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lesson_id' => Lesson::factory(),
            'question' => fake()->sentence().'?',
            'answer' => fake()->paragraph(),
            'is_published' => true,
            'position' => 0,
        ];
    }
}
