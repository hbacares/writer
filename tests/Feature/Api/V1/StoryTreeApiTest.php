<?php

namespace Tests\Feature\Api\V1;

use App\Models\Chapter;
use App\Models\Paragraph;
use App\Models\Scratchpad;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoryTreeApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_user_builds_a_story_tree_and_reads_it_back(): void
    {
        $storyId = $this->postJson('/api/v1/stories', ['title' => 'My Story'])
            ->assertCreated()->json('data.id');

        $chapterId = $this->postJson("/api/v1/stories/{$storyId}/chapters", ['title' => 'One'])
            ->assertCreated()->assertJsonPath('data.order', 0)->json('data.id');

        $sectionId = $this->postJson("/api/v1/chapters/{$chapterId}/sections", ['title' => 'Scene'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/sections/{$sectionId}/paragraphs", ['content' => '<div>Hello brave new world</div>'])
            ->assertCreated()
            ->assertJsonPath('data.word_count', 4)
            ->assertJsonPath('data.order', 0);

        $this->getJson("/api/v1/stories/{$storyId}?include=tree")
            ->assertOk()
            ->assertJsonPath('data.word_count', 4)
            ->assertJsonPath('data.chapters.0.sections.0.paragraphs.0.content', '<div>Hello brave new world</div>');
    }

    public function test_users_cannot_access_other_users_stories(): void
    {
        $story = Story::factory()->create();
        $chapter = Chapter::factory()->for($story)->create();

        $this->getJson("/api/v1/stories/{$story->id}")->assertForbidden();
        $this->patchJson("/api/v1/chapters/{$chapter->id}", ['title' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/stories/{$story->id}/chapters", ['title' => 'x'])->assertForbidden();
        $this->assertCount(0, $this->getJson('/api/v1/stories')->json('data'));
    }

    public function test_updating_with_a_stale_base_updated_at_returns_conflict(): void
    {
        $story = Story::factory()->for($this->user)->create(['title' => 'Server title']);

        $this->patchJson("/api/v1/stories/{$story->id}", [
            'title' => 'Offline title',
            'base_updated_at' => now()->subDay()->toIso8601String(),
        ])->assertStatus(409)->assertJsonPath('data.title', 'Server title');

        $this->patchJson("/api/v1/stories/{$story->id}", [
            'title' => 'Offline title',
            'base_updated_at' => $story->updated_at->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.title', 'Offline title');
    }

    public function test_deleting_a_story_soft_deletes_the_whole_tree(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $chapter = Chapter::factory()->for($story)->create();
        $section = Section::factory()->for($chapter)->create();
        $paragraph = Paragraph::factory()->for($section)->create();
        $scratchpad = Scratchpad::factory()->for($story)->create();

        $this->deleteJson("/api/v1/stories/{$story->id}")->assertNoContent();

        foreach ([$story, $chapter, $section, $paragraph, $scratchpad] as $model) {
            $this->assertSoftDeleted($model);
        }
        $this->getJson("/api/v1/stories/{$story->id}")->assertNotFound();
    }

    public function test_deleting_a_chapter_updates_the_story_word_count(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $chapter = Chapter::factory()->for($story)->create();
        $section = Section::factory()->for($chapter)->create();
        Paragraph::factory()->for($section)->create(['content' => '<div>one two three</div>']);

        $this->assertSame(3, $story->fresh()->word_count);

        $this->deleteJson("/api/v1/chapters/{$chapter->id}")->assertNoContent();

        $this->assertSame(0, $story->fresh()->word_count);
    }

    public function test_reordering_chapters_sections_and_paragraphs(): void
    {
        $story = Story::factory()->for($this->user)->create();
        [$a, $b] = Chapter::factory()->for($story)->count(2)->sequence(['order' => 0], ['order' => 1])->create();

        $this->postJson("/api/v1/stories/{$story->id}/reorder-chapters", ['chapters' => [$b->id, $a->id]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $b->id);

        $section = Section::factory()->for($a)->create();
        [$p1, $p2] = Paragraph::factory()->for($section)->count(2)->sequence(['order' => 0], ['order' => 1])->create();

        $this->postJson("/api/v1/sections/{$section->id}/reorder-paragraphs", ['paragraphs' => [$p2->id, $p1->id]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $p2->id);

        $this->postJson("/api/v1/stories/{$story->id}/reorder-chapters", ['chapters' => [Chapter::factory()->create()->id]])
            ->assertUnprocessable();
    }

    public function test_scratchpad_can_be_moved_into_a_section_as_a_paragraph(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $section = Section::factory()->for(Chapter::factory()->for($story))->create();
        $scratchpad = Scratchpad::factory()->for($story)->create(['content' => '<div>Idea here</div>']);

        $this->postJson("/api/v1/scratchpads/{$scratchpad->id}/move", ['section_id' => $section->id])
            ->assertCreated()
            ->assertJsonPath('data.content', '<div>Idea here</div>');

        $this->assertSoftDeleted($scratchpad);

        $otherSection = Section::factory()->create();
        $another = Scratchpad::factory()->for($story)->create();
        $this->postJson("/api/v1/scratchpads/{$another->id}/move", ['section_id' => $otherSection->id])
            ->assertUnprocessable();
    }

    public function test_story_can_be_exported_as_pdf_and_docx(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $section = Section::factory()->for(Chapter::factory()->for($story))->create();
        Paragraph::factory()->for($section)->create();

        $this->get("/api/v1/stories/{$story->id}/export/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get("/api/v1/stories/{$story->id}/export/docx")->assertOk();

        $other = Story::factory()->create();
        $this->getJson("/api/v1/stories/{$other->id}/export/pdf")->assertForbidden();
    }
}
