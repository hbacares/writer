<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Character;
use App\Models\Paragraph;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EntityUsageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Story $story;

    private Character $character;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->story = Story::factory()->for($this->user)->create();
        $this->character = Character::factory()->create(['story_id' => $this->story->id]);
    }

    private function paragraphAt(string $chapterTitle, int $chapterOrder, int $sectionOrder, int $order): Paragraph
    {
        $chapter = Chapter::where('story_id', $this->story->id)->where('title', $chapterTitle)->first()
            ?? Chapter::factory()->create(['story_id' => $this->story->id, 'title' => $chapterTitle, 'order' => $chapterOrder]);
        $section = Section::where('chapter_id', $chapter->id)->where('order', $sectionOrder)->first()
            ?? Section::factory()->create(['chapter_id' => $chapter->id, 'order' => $sectionOrder]);

        return Paragraph::factory()->create(['section_id' => $section->id, 'order' => $order]);
    }

    public function test_usage_is_in_reading_order_with_positions(): void
    {
        $late = $this->paragraphAt('Two', 1, 0, 0);
        $this->paragraphAt('One', 0, 0, 0);
        $third = $this->paragraphAt('One', 0, 0, 1);
        $this->character->paragraphs()->attach([$late->id, $third->id]);

        Sanctum::actingAs($this->user);

        $this->getJson("/api/v1/characters/{$this->character->id}/usage")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.chapter_title', 'One')
            ->assertJsonPath('data.0.paragraph_number', 2)
            ->assertJsonPath('data.1.chapter_title', 'Two')
            ->assertJsonPath('data.1.paragraph_number', 1);
    }

    public function test_deleted_paragraphs_are_left_out(): void
    {
        $gone = $this->paragraphAt('One', 0, 0, 0);
        $this->character->paragraphs()->attach($gone->id);
        $gone->delete();

        Sanctum::actingAs($this->user);

        $this->getJson("/api/v1/characters/{$this->character->id}/usage")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_other_users_cannot_see_usage(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/characters/{$this->character->id}/usage")->assertForbidden();
    }

    public function test_web_show_page_lists_the_usage_table(): void
    {
        $paragraph = $this->paragraphAt('One', 0, 0, 0);
        $this->character->paragraphs()->attach($paragraph->id);

        $this->actingAs($this->user)
            ->get(route('characters.show', $this->character))
            ->assertOk()
            ->assertSee('Chapter')
            ->assertSee("#paragraph-{$paragraph->id}", false);
    }
}
