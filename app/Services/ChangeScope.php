<?php

namespace App\Services;

/**
 * Which parts of a story a change might touch, and therefore which rows are snapshotted.
 *
 * The story row, its chapters and its sections are always included (they carry titles, order
 * and word counts). Everything else is opt-in to keep snapshots small.
 */
class ChangeScope
{
    /**
     * @param  'none'|'all'|array<int, int>  $paragraphs  Which paragraphs to snapshot: none, all, or those in the given section ids.
     */
    public function __construct(
        public string|array $paragraphs = 'none',
        public bool $scratchpads = false,
        public bool $entities = false,
    ) {}
}
