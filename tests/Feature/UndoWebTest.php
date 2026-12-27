<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Paragraph;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UndoWebTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Story $story;

    private Paragraph $paragraph;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.anthropic.api_key' => null]);

        $this->user = User::factory()->create();
        $this->story = Story::factory()->for($this->user)->create();
        $section = Section::factory()->for(Chapter::factory()->for($this->story))->create();
        $this->paragraph = Paragraph::factory()->for($section)->create(['content' => '<div>original</div>']);
    }

    public function test_web_edit_flashes_an_undo_option_and_can_be_undone(): void
    {
        $this->actingAs($this->user)
            ->put(route('paragraphs.update', $this->paragraph), ['content' => '<div>changed</div>'])
            ->assertRedirect()
            ->assertSessionHas('undo.story_id', $this->story->id);

        $this->actingAs($this->user)
            ->post(route('stories.undo', $this->story))
            ->assertRedirect()
            ->assertSessionHas('redo.story_id', $this->story->id);

        $this->assertSame('<div>original</div>', $this->paragraph->fresh()->content);

        $this->actingAs($this->user)->post(route('stories.redo', $this->story))->assertRedirect();
        $this->assertSame('<div>changed</div>', $this->paragraph->fresh()->content);
    }

    public function test_deleting_a_story_in_the_web_app_can_be_undone(): void
    {
        $this->actingAs($this->user)
            ->delete(route('stories.destroy', $this->story))
            ->assertRedirect(route('stories.index'))
            ->assertSessionHas('undo.summary');

        $this->actingAs($this->user)->post(route('stories.undo', $this->story))->assertRedirect(route('stories.show', $this->story));

        $this->assertNotSoftDeleted($this->story);
        $this->assertNotSoftDeleted($this->paragraph);
    }

    public function test_story_page_shows_undo_state(): void
    {
        $this->actingAs($this->user)->get(route('stories.show', $this->story))
            ->assertOk()->assertSee('Nothing to undo');

        $this->actingAs($this->user)->put(route('paragraphs.update', $this->paragraph), ['content' => '<div>changed</div>']);

        $this->actingAs($this->user)->get(route('stories.show', $this->story))
            ->assertOk()->assertSee('Undo: Edited paragraph');
    }

    public function test_undo_is_forbidden_for_other_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('stories.undo', $this->story))
            ->assertForbidden();
    }
}
