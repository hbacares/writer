<?php

namespace App\Services;

use App\Models\Character;
use App\Models\Location;
use App\Models\Reference;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds every paragraph a character, location or reference is linked to,
 * in reading order, with its Chapter -> Section -> Paragraph # position.
 */
class EntityUsage
{
    private const PIVOTS = [
        Character::class => ['character_paragraph', 'character_id'],
        Location::class => ['location_paragraph', 'location_id'],
        Reference::class => ['paragraph_reference', 'reference_id'],
    ];

    /**
     * @return Collection<int, array{paragraph_id: int, paragraph_number: int, paragraph_order: int, section_id: int, section_title: string, section_order: int, chapter_id: int, chapter_title: string, chapter_order: int, excerpt: string}>
     */
    public function for(Character|Location|Reference $entity): Collection
    {
        [$pivot, $column] = self::PIVOTS[$entity::class];

        $rows = DB::table($pivot)
            ->join('paragraphs', 'paragraphs.id', '=', "{$pivot}.paragraph_id")
            ->join('sections', 'sections.id', '=', 'paragraphs.section_id')
            ->join('chapters', 'chapters.id', '=', 'sections.chapter_id')
            ->where("{$pivot}.{$column}", $entity->id)
            ->whereNull('paragraphs.deleted_at')
            ->whereNull('sections.deleted_at')
            ->whereNull('chapters.deleted_at')
            ->orderBy('chapters.order')
            ->orderBy('sections.order')
            ->orderBy('paragraphs.order')
            ->select([
                'paragraphs.id as paragraph_id',
                'paragraphs.order as paragraph_order',
                'paragraphs.content',
                'sections.id as section_id',
                'sections.title as section_title',
                'sections.order as section_order',
                'chapters.id as chapter_id',
                'chapters.title as chapter_title',
                'chapters.order as chapter_order',
            ])
            ->get();

        return $rows->map(fn ($row): array => [
            'paragraph_id' => $row->paragraph_id,
            'paragraph_number' => $this->positionInSection($row->section_id, $row->paragraph_order),
            'paragraph_order' => $row->paragraph_order,
            'section_id' => $row->section_id,
            'section_title' => $row->section_title,
            'section_order' => $row->section_order,
            'chapter_id' => $row->chapter_id,
            'chapter_title' => $row->chapter_title,
            'chapter_order' => $row->chapter_order,
            'excerpt' => Str::limit(trim(html_entity_decode(strip_tags((string) $row->content))), 160),
        ])->values();
    }

    /**
     * 1-based position among the section's live paragraphs.
     */
    private function positionInSection(int $sectionId, int $order): int
    {
        return DB::table('paragraphs')
            ->where('section_id', $sectionId)
            ->whereNull('deleted_at')
            ->where('order', '<', $order)
            ->count() + 1;
    }
}
