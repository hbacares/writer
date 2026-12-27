<?php

namespace Tests\Feature\Api\V1;

use App\Models\Chapter;
use App\Models\Character;
use App\Models\Paragraph;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ParagraphApiTest extends TestCase
{
    use RefreshDatabase;

    private Story $story;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.api_key' => null]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->story = Story::factory()->for($user)->create();
        $this->section = Section::factory()->for(Chapter::factory()->for($this->story))->create();
    }

    public function test_paragraph_can_be_created_with_manual_links(): void
    {
        $character = Character::factory()->for($this->story)->create();

        $this->postJson("/api/v1/sections/{$this->section->id}/paragraphs", [
            'content' => '<div>Anna waits.</div>',
            'characters' => [$character->id],
        ])->assertCreated()->assertJsonPath('data.character_ids', [$character->id]);
    }

    public function test_links_must_belong_to_the_same_story(): void
    {
        $foreign = Character::factory()->create();

        $this->postJson("/api/v1/sections/{$this->section->id}/paragraphs", [
            'content' => '<div>x</div>',
            'characters' => [$foreign->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('characters.0');
    }

    public function test_update_changes_content_and_keeps_links_when_not_sent(): void
    {
        $character = Character::factory()->for($this->story)->create();
        $paragraph = Paragraph::factory()->for($this->section)->create();
        $paragraph->characters()->attach($character);

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>Changed text</div>'])
            ->assertOk()
            ->assertJsonPath('data.content', '<div>Changed text</div>')
            ->assertJsonPath('data.character_ids', [$character->id]);

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['characters' => []])
            ->assertOk()
            ->assertJsonPath('data.character_ids', []);
    }

    public function test_merge_with_previous_combines_content_and_removes_the_paragraph(): void
    {
        [$first, $second] = Paragraph::factory()->for($this->section)->count(2)
            ->sequence(['content' => '<div>One</div>', 'order' => 0], ['content' => '<div>Two</div>', 'order' => 1])
            ->create();

        $this->postJson("/api/v1/paragraphs/{$second->id}/merge-with-previous")
            ->assertOk()
            ->assertJsonPath('data.id', $first->id)
            ->assertJsonPath('data.content', '<div>One</div><br><br><div>Two</div>');

        $this->assertSoftDeleted($second);
        $this->postJson("/api/v1/paragraphs/{$first->id}/merge-with-previous")->assertUnprocessable();
    }

    public function test_deleting_a_paragraph_renumbers_the_rest(): void
    {
        [$a, $b, $c] = Paragraph::factory()->for($this->section)->count(3)
            ->sequence(['order' => 0], ['order' => 1], ['order' => 2])->create();

        $this->deleteJson("/api/v1/paragraphs/{$a->id}")->assertNoContent();

        $this->assertSame(0, $b->fresh()->order);
        $this->assertSame(1, $c->fresh()->order);
    }

    public function test_ai_suggestions_require_a_grammar_prompt(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();

        $this->postJson("/api/v1/paragraphs/{$paragraph->id}/ai-suggestions")->assertStatus(400);
    }
}
