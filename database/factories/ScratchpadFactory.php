<?php

namespace Database\Factories;

use App\Models\Scratchpad;
use App\Models\Story;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Scratchpad>
 */
class ScratchpadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'story_id' => Story::factory(),
            'title' => fake()->sentence(3),
            'content' => '<div>'.fake()->paragraph().'</div>',
            'order' => 0,
        ];
    }
}
