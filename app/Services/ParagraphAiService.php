<?php

namespace App\Services;

use App\Models\Paragraph;

class ParagraphAiService
{
    /**
     * Link a paragraph to characters, locations and references.
     *
     * Without an Anthropic API key the manual selections are synced as given.
     * With a key, the AI detection takes precedence and may create new
     * `ai_created` characters and locations for the story.
     *
     * @param  array<int, int>  $manualCharacterIds
     * @param  array<int, int>  $manualLocationIds
     * @param  array<int, int>  $manualReferenceIds
     */
    public function analyze(Paragraph $paragraph, array $manualCharacterIds = [], array $manualLocationIds = [], array $manualReferenceIds = []): void
    {
        if (! config('services.anthropic.api_key')) {
            $paragraph->characters()->sync($manualCharacterIds);
            $paragraph->locations()->sync($manualLocationIds);
            $paragraph->references()->sync($manualReferenceIds);
            $paragraph->touch();

            return;
        }

        $story = $paragraph->section->chapter->story;

        $characters = $story->characters()->notRejected()->get(['id', 'name'])->toArray();
        $locations = $story->locations()->notRejected()->get(['id', 'name'])->toArray();
        $references = $story->references()->notRejected()->get(['id', 'title'])->toArray();

        $anthropic = new AnthropicService;
        $analysis = $anthropic->analyzeContentForReferences(
            strip_tags($paragraph->content),
            $characters,
            $locations,
            $references
        );

        $aiCharacterIds = collect($characters)
            ->whereIn('name', $analysis['mentioned_characters'])
            ->pluck('id')
            ->toArray();

        $aiLocationIds = collect($locations)
            ->whereIn('name', $analysis['mentioned_locations'])
            ->pluck('id')
            ->toArray();

        $aiReferenceIds = collect($references)
            ->whereIn('title', $analysis['mentioned_references'])
            ->pluck('id')
            ->toArray();

        $newCharacterIds = [];
        foreach ($analysis['new_characters'] as $newChar) {
            $character = $story->characters()->create([
                'name' => $newChar['name'],
                'description' => $newChar['description'] ?? '',
                'status' => 'ai_created',
            ]);
            $newCharacterIds[] = $character->id;
        }

        $newLocationIds = [];
        foreach ($analysis['new_locations'] as $newLoc) {
            $location = $story->locations()->create([
                'name' => $newLoc['name'],
                'description' => $newLoc['description'] ?? '',
                'status' => 'ai_created',
            ]);
            $newLocationIds[] = $location->id;
        }

        // AI takes precedence: only AI-detected items are kept, so stale links are removed.
        $paragraph->characters()->sync(array_unique(array_merge($aiCharacterIds, $newCharacterIds)));
        $paragraph->locations()->sync(array_unique(array_merge($aiLocationIds, $newLocationIds)));
        $paragraph->references()->sync($aiReferenceIds);

        $paragraph->touch();
    }

    /**
     * Grammar suggestions for a paragraph using the story's grammar prompt.
     *
     * @return array<string, mixed>
     */
    public function grammarSuggestions(Paragraph $paragraph, string $grammarPrompt): array
    {
        return (new AnthropicService)->getGrammarSuggestions(
            $this->htmlToPlainText($paragraph->content),
            $grammarPrompt
        );
    }

    public function htmlToPlainText(string $html): string
    {
        $html = preg_replace('/>\s+</', '><', $html);

        $text = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/p>/i', "\n\n", $text);
        $text = preg_replace('/<\/div>/i', "\n\n", $text);
        $text = preg_replace('/<\/h[1-6]>/i', "\n\n", $text);

        $text = strip_tags($text);

        $text = preg_replace('/[^\S\n]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        $lines = array_map('trim', explode("\n", $text));

        return trim(implode("\n", $lines));
    }
}
