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

class SyncApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    public function test_initial_sync_returns_all_live_rows_and_no_deleted_ones(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $section = Section::factory()->for(Chapter::factory()->for($story))->create();
        $paragraph = Paragraph::factory()->for($section)->create();
        $character = Character::factory()->for($story)->create();
        $paragraph->characters()->attach($character);
        Character::factory()->for($story)->create()->delete();
        Story::factory()->create();

        $response = $this->getJson('/api/v1/sync')->assertOk();

        $response->assertJsonCount(1, 'data.stories')
            ->assertJsonCount(1, 'data.chapters')
            ->assertJsonCount(1, 'data.sections')
            ->assertJsonCount(1, 'data.paragraphs')
            ->assertJsonCount(1, 'data.characters')
            ->assertJsonPath('data.paragraphs.0.character_ids', [$character->id]);
        $this->assertNotNull($response->json('server_time'));
    }

    public function test_delta_sync_returns_changed_and_deleted_rows_only(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $chapter = Chapter::factory()->for($story)->create();
        $section = Section::factory()->for($chapter)->create();
        $untouched = Paragraph::factory()->for($section)->create();
        $edited = Paragraph::factory()->for($section)->create();
        $removed = Paragraph::factory()->for($section)->create();

        $this->travel(2)->hours();
        $since = now()->subHour()->toIso8601String();

        $edited->update(['content' => '<div>edited</div>']);
        $removed->delete();

        $ids = collect($this->getJson('/api/v1/sync?since='.urlencode($since))->assertOk()->json('data.paragraphs'));

        $this->assertEqualsCanonicalizing([$edited->id, $removed->id], $ids->pluck('id')->all());
        $this->assertNotNull($ids->firstWhere('id', $removed->id)['deleted_at']);
        $this->assertNull($ids->firstWhere('id', $edited->id)['deleted_at']);
        $this->assertNotContains($untouched->id, $ids->pluck('id')->all());
    }

    public function test_deleting_a_story_appears_in_delta_sync_for_every_level(): void
    {
        $story = Story::factory()->for($this->user)->create();
        $section = Section::factory()->for(Chapter::factory()->for($story))->create();
        Paragraph::factory()->for($section)->create();

        $this->travel(2)->hours();
        $since = now()->subHour()->toIso8601String();
        $story->delete();

        $data = $this->getJson('/api/v1/sync?since='.urlencode($since))->assertOk()->json('data');

        foreach (['stories', 'chapters', 'sections', 'paragraphs'] as $type) {
            $this->assertCount(1, $data[$type], $type);
            $this->assertNotNull($data[$type][0]['deleted_at'], $type);
        }
    }

    public function test_story_ids_filter_limits_the_payload(): void
    {
        $keep = Story::factory()->for($this->user)->create();
        Story::factory()->for($this->user)->create();

        $this->getJson('/api/v1/sync?story_ids[]='.$keep->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.stories')
            ->assertJsonPath('data.stories.0.id', $keep->id);
    }
}
