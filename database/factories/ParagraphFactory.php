<?php

namespace Database\Factories;

use App\Models\Paragraph;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Paragraph>
 */
class ParagraphFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'content' => '<div>'.fake()->paragraph().'</div>',
            'order' => 0,
        ];
    }
}
