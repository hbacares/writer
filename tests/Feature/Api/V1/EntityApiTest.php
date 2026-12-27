<?php

namespace Tests\Feature\Api\V1;

use App\Models\Chapter;
use App\Models\Character;
use App\Models\Location;
use App\Models\Paragraph;
use App\Models\Reference;
use App\Models\Section;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EntityApiTest extends TestCase
{
    use RefreshDatabase;

    private Story $story;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->story = Story::factory()->for($user)->create();
    }

    public function test_characters_locations_and_references_can_be_created_and_listed(): void
    {
        $this->postJson("/api/v1/stories/{$this->story->id}/characters", ['name' => 'Anna'])
            ->assertCreated()->assertJsonPath('data.name', 'Anna')->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/v1/stories/{$this->story->id}/locations", ['name' => 'Paris'])->assertCreated();
        $this->postJson("/api/v1/stories/{$this->story->id}/references", ['title' => 'Wiki', 'url' => 'https://example.com'])
            ->assertCreated()->assertJsonPath('data.url', 'https://example.com');

        $this->getJson("/api/v1/stories/{$this->story->id}/characters")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/stories/{$this->story->id}/references")->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_name_is_required(): void
    {
        $this->postJson("/api/v1/stories/{$this->story->id}/characters", [])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson("/api/v1/stories/{$this->story->id}/references", [])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_image_upload_and_removal(): void
    {
        Storage::fake('public');

        $id = $this->postJson("/api/v1/stories/{$this->story->id}/characters", [
            'name' => 'Anna',
            'image' => UploadedFile::fake()->image('anna.jpg'),
        ])->assertCreated()->json('data.id');

        $path = Character::find($id)->image;
        Storage::disk('public')->assertExists($path);

        $this->patchJson("/api/v1/characters/{$id}", ['remove_image' => true])
            ->assertOk()->assertJsonPath('data.image_url', null);
        Storage::disk('public')->assertExists($path);
    }

    public function test_confirm_and_reject_ai_created_items(): void
    {
        $character = Character::factory()->aiCreated()->for($this->story)->create();
        $location = Location::factory()->aiCreated()->for($this->story)->create();

        $this->postJson("/api/v1/characters/{$character->id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/v1/locations/{$location->id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->getJson("/api/v1/stories/{$this->story->id}/locations?status=rejected")->assertJsonCount(1, 'data');
    }

    public function test_converting_moves_paragraph_links_to_the_new_entity(): void
    {
        $section = Section::factory()->for(Chapter::factory()->for($this->story))->create();
        $paragraph = Paragraph::factory()->for($section)->create(['updated_at' => now()->subDay()]);
        $character = Character::factory()->for($this->story)->create(['name' => 'Eiffel']);
        $paragraph->characters()->attach($character);

        $response = $this->postJson("/api/v1/characters/{$character->id}/convert-to-location")
            ->assertCreated()
            ->assertJsonPath('data.name', 'Eiffel')
            ->assertJsonPath('replaced.id', $character->id)
            ->assertJsonPath('data.paragraph_ids', [$paragraph->id]);

        $this->assertSoftDeleted($character);
        $this->assertTrue($paragraph->fresh()->updated_at->isToday());
        $this->assertTrue(Location::whereKey($response->json('data.id'))->exists());

        $this->postJson("/api/v1/locations/{$response->json('data.id')}/convert-to-location")->assertNotFound();
    }

    public function test_other_users_entities_are_forbidden(): void
    {
        $foreign = Reference::factory()->create();

        $this->getJson("/api/v1/references/{$foreign->id}")->assertForbidden();
        $this->deleteJson("/api/v1/references/{$foreign->id}")->assertForbidden();
    }
}
