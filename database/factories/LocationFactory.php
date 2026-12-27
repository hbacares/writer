<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Story;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'story_id' => Story::factory(),
            'name' => fake()->city(),
            'description' => fake()->sentence(),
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
