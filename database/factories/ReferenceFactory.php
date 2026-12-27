<?php

namespace Database\Factories;

use App\Models\Reference;
use App\Models\Story;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reference>
 */
class ReferenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'story_id' => Story::factory(),
            'title' => fake()->sentence(3),
            'content' => fake()->paragraph(),
            'url' => null,
            'status' => 'confirmed',
        ];
    }

    public function aiCreated(): static
    {
        return $this->state(['status' => 'ai_created']);
    }

    public function rejected(): static
    {
        return $this->state(['status' => 'rejected']);
    }
}
