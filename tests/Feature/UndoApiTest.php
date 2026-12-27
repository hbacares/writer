<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\Chapter;
use App\Models\Character;
use App\Models\Paragraph;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use App\Services\ChangeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UndoApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Story $story;

    private Chapter $chapter;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.api_key' => null]);

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);

        $this->story = Story::factory()->for($this->user)->create();
        $this->chapter = Chapter::factory()->for($this->story)->create();
        $this->section = Section::factory()->for($this->chapter)->create();
    }

    public function test_editing_a_paragraph_can_be_undone_and_redone(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create(['content' => '<div>one two</div>']);

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>one two three four</div>'])->assertOk();
        $this->assertSame(4, $this->story->fresh()->word_count);

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")
            ->assertOk()
            ->assertJsonPath('data.undone', true)
            ->assertJsonPath('data.summary', 'Edited paragraph “one two three four”');

        $this->assertSame('<div>one two</div>', $paragraph->fresh()->content);
        $this->assertSame(2, $paragraph->fresh()->word_count);
        $this->assertSame(2, $this->story->fresh()->word_count);

        $this->postJson("/api/v1/stories/{$this->story->id}/redo")->assertOk()->assertJsonPath('data.undone', false);

        $this->assertSame('<div>one two three four</div>', $paragraph->fresh()->content);
        $this->assertSame(4, $this->story->fresh()->word_count);
    }

    public function test_creating_a_paragraph_can_be_undone(): void
    {
        $id = $this->postJson("/api/v1/sections/{$this->section->id}/paragraphs", ['content' => '<div>new text</div>'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        $this->assertSoftDeleted('paragraphs', ['id' => $id]);
        $this->assertSame(0, $this->story->fresh()->word_count);

        $this->postJson("/api/v1/stories/{$this->story->id}/redo")->assertOk();
        $this->assertNotSoftDeleted('paragraphs', ['id' => $id]);
    }

    public function test_reordering_can_be_undone(): void
    {
        [$a, $b] = Chapter::factory()->for($this->story)->count(2)->sequence(['order' => 5], ['order' => 6])->create();

        $this->postJson("/api/v1/stories/{$this->story->id}/reorder-chapters", ['chapters' => [$b->id, $a->id]])->assertOk();
        $this->assertSame(0, $b->fresh()->order);

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")
            ->assertOk()
            ->assertJsonPath('data.summary', 'Reordered chapters');

        $this->assertSame(5, $a->fresh()->order);
        $this->assertSame(6, $b->fresh()->order);
    }

    public function test_deleted_story_can_be_restored_with_its_whole_tree(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();

        $this->deleteJson("/api/v1/stories/{$this->story->id}")->assertNoContent();
        $this->assertSoftDeleted($paragraph);

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        foreach ([$this->story, $this->chapter, $this->section, $paragraph] as $model) {
            $this->assertNotSoftDeleted($model);
        }
        $this->getJson("/api/v1/stories/{$this->story->id}")->assertOk();
    }

    public function test_deleting_a_chapter_and_merging_paragraphs_can_be_undone(): void
    {
        [$first, $second] = Paragraph::factory()->for($this->section)->count(2)
            ->sequence(['content' => '<div>A</div>', 'order' => 0], ['content' => '<div>B</div>', 'order' => 1])->create();

        $this->postJson("/api/v1/paragraphs/{$second->id}/merge-with-previous")->assertOk();
        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        $this->assertSame('<div>A</div>', $first->fresh()->content);
        $this->assertNotSoftDeleted($second);

        $this->deleteJson("/api/v1/chapters/{$this->chapter->id}")->assertNoContent();
        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        $this->assertNotSoftDeleted($this->chapter);
        $this->assertNotSoftDeleted($first);
    }

    public function test_converting_an_entity_can_be_undone_including_paragraph_links(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();
        $character = Character::factory()->for($this->story)->create();
        $paragraph->characters()->attach($character);

        $newId = $this->postJson("/api/v1/characters/{$character->id}/convert-to-location")->assertCreated()->json('data.id');

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        $this->assertNotSoftDeleted($character);
        $this->assertSoftDeleted('locations', ['id' => $newId]);
        $this->getJson("/api/v1/paragraphs/{$paragraph->id}")->assertJsonPath('data.character_ids', [$character->id]);
        $this->getJson("/api/v1/paragraphs/{$paragraph->id}")->assertJsonPath('data.location_ids', []);
    }

    public function test_a_new_edit_discards_the_redo_history(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>first</div>']);
        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();
        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>second</div>']);

        $this->postJson("/api/v1/stories/{$this->story->id}/redo")->assertNotFound();
        $this->assertSame(1, Change::count());
    }

    public function test_requests_that_change_nothing_record_nothing(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => ''])->assertUnprocessable();
        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => $paragraph->content])->assertOk();

        $this->assertSame(0, Change::count());
        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertNotFound();
    }

    public function test_undo_refuses_when_the_rows_changed_outside_the_log_unless_forced(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create(['content' => '<div>start</div>']);

        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>edit</div>'])->assertOk();
        $paragraph->update(['content' => '<div>edited elsewhere</div>']);

        $this->postJson("/api/v1/stories/{$this->story->id}/undo")
            ->assertStatus(409)
            ->assertJsonPath('conflicts.0.table', 'paragraphs');

        $this->assertSame('<div>edited elsewhere</div>', $paragraph->fresh()->content);

        $this->postJson("/api/v1/stories/{$this->story->id}/undo", ['force' => true])->assertOk();
        $this->assertSame('<div>start</div>', $paragraph->fresh()->content);
    }

    public function test_only_the_latest_fifty_changes_are_kept(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create();

        foreach (range(1, ChangeLog::KEEP + 5) as $i) {
            $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => "<div>edit {$i}</div>"])->assertOk();
        }

        $this->assertSame(ChangeLog::KEEP, Change::count());
        $this->getJson("/api/v1/stories/{$this->story->id}/changes")->assertOk()->assertJsonCount(ChangeLog::KEEP, 'data');
    }

    public function test_undone_rows_are_picked_up_by_delta_sync(): void
    {
        $paragraph = Paragraph::factory()->for($this->section)->create(['content' => '<div>old</div>']);
        $this->patchJson("/api/v1/paragraphs/{$paragraph->id}", ['content' => '<div>new</div>']);

        $this->travel(2)->hours();
        $since = now()->subHour()->toIso8601String();
        $this->postJson("/api/v1/stories/{$this->story->id}/undo")->assertOk();

        $rows = $this->getJson('/api/v1/sync?since='.urlencode($since))->json('data.paragraphs');

        $this->assertSame([$paragraph->id], array_column($rows, 'id'));
        $this->assertSame('<div>old</div>', $rows[0]['content']);
    }

    public function test_other_users_cannot_undo_or_list_changes(): void
    {
        $foreign = Story::factory()->create();

        $this->postJson("/api/v1/stories/{$foreign->id}/undo")->assertForbidden();
        $this->getJson("/api/v1/stories/{$foreign->id}/changes")->assertForbidden();
    }

    public function test_edits_to_another_users_story_are_not_recorded(): void
    {
        $foreign = Paragraph::factory()->create();

        $this->patchJson("/api/v1/paragraphs/{$foreign->id}", ['content' => '<div>hack</div>'])->assertForbidden();

        $this->assertSame(0, Change::count());
    }
}
