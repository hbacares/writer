<?php

namespace App\Services;

use App\Exceptions\ChangeException;
use App\Models\Change;
use App\Models\Story;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Records edits as before/after row diffs and replays them backwards (undo) or forwards (redo).
 *
 * Rows are never hard-deleted by the app, so "undo create" soft-deletes the row and "undo delete"
 * clears deleted_at. Every restored row gets a fresh updated_at so sync clients pick the change up.
 */
class ChangeLog
{
    public const KEEP = 50;

    private const IGNORED = ['updated_at'];

    private const LINK_TABLES = [
        'characters' => ['character_paragraph', 'character_id'],
        'locations' => ['location_paragraph', 'location_id'],
        'references' => ['paragraph_reference', 'reference_id'],
    ];

    /**
     * Capture the current state of the rows in scope, keyed "table:id".
     *
     * @return array<string, array<string, mixed>>
     */
    public function snapshot(Story $story, ChangeScope $scope): array
    {
        $rows = [];

        $this->collect($rows, 'stories', DB::table('stories')->where('id', $story->id));

        $chapters = DB::table('chapters')->where('story_id', $story->id);
        $sections = DB::table('sections')->whereIn('chapter_id', DB::table('chapters')->select('id')->where('story_id', $story->id));

        $this->collect($rows, 'chapters', $chapters);
        $this->collect($rows, 'sections', $sections);

        if ($scope->paragraphs !== 'none') {
            $paragraphs = DB::table('paragraphs')->whereIn(
                'section_id',
                $scope->paragraphs === 'all'
                    ? DB::table('sections')->select('id')->whereIn('chapter_id', DB::table('chapters')->select('id')->where('story_id', $story->id))
                    : $scope->paragraphs
            );

            $ids = $this->collect($rows, 'paragraphs', $paragraphs);
            $this->attachLinks($rows, $ids);
        }

        if ($scope->scratchpads) {
            $this->collect($rows, 'scratchpads', DB::table('scratchpads')->where('story_id', $story->id));
        }

        if ($scope->entities) {
            foreach (['characters', 'locations', 'references'] as $table) {
                $this->collect($rows, $table, DB::table($table)->where('story_id', $story->id));
            }
        }

        return $rows;
    }

    /**
     * Store the difference between two snapshots as one undoable change. Returns null if nothing changed.
     *
     * @param  array<string, array<string, mixed>>  $before
     * @param  array<string, array<string, mixed>>  $after
     */
    public function commit(Story $story, User $user, string $action, string $summary, array $before, array $after): ?Change
    {
        $entries = $this->diff($before, $after);

        if ($entries === []) {
            return null;
        }

        return DB::transaction(function () use ($story, $user, $action, $summary, $entries): Change {
            // A new edit discards anything that was undone: history stays linear.
            Change::where('story_id', $story->id)->whereNotNull('undone_at')->delete();

            $change = Change::create([
                'story_id' => $story->id,
                'user_id' => $user->id,
                'action' => $action,
                'summary' => $summary,
                'entries' => $entries,
            ]);

            $cutoff = Change::where('story_id', $story->id)->orderByDesc('id')->skip(self::KEEP)->value('id');

            if ($cutoff) {
                Change::where('story_id', $story->id)->where('id', '<=', $cutoff)->delete();
            }

            return $change;
        });
    }

    public function nextUndo(Story $story): ?Change
    {
        return Change::where('story_id', $story->id)->whereNull('undone_at')->orderByDesc('id')->first();
    }

    public function nextRedo(Story $story): ?Change
    {
        return Change::where('story_id', $story->id)->whereNotNull('undone_at')->orderBy('id')->first();
    }

    public function undo(Story $story, bool $force = false): Change
    {
        $change = $this->nextUndo($story)
            ?? throw ChangeException::nothingToUndo();

        $this->apply($change, undo: true, force: $force);

        return $change;
    }

    public function redo(Story $story, bool $force = false): Change
    {
        $change = $this->nextRedo($story)
            ?? throw ChangeException::nothingToRedo();

        $this->apply($change, undo: false, force: $force);

        return $change;
    }

    /**
     * @param  array<string, array<string, mixed>>  $before
     * @param  array<string, array<string, mixed>>  $after
     * @return array<int, array{table: string, id: int, before: array<string, mixed>|null, after: array<string, mixed>}>
     */
    public function diff(array $before, array $after): array
    {
        $entries = [];

        foreach ($after as $key => $afterRow) {
            [$table, $id] = explode(':', $key);
            $beforeRow = $before[$key] ?? null;

            if ($beforeRow === null) {
                $entries[] = ['table' => $table, 'id' => (int) $id, 'before' => null, 'after' => $afterRow];

                continue;
            }

            $changedBefore = [];
            $changedAfter = [];

            foreach ($afterRow as $column => $value) {
                if (($beforeRow[$column] ?? null) !== $value) {
                    $changedBefore[$column] = $beforeRow[$column] ?? null;
                    $changedAfter[$column] = $value;
                }
            }

            if ($changedAfter !== []) {
                $entries[] = ['table' => $table, 'id' => (int) $id, 'before' => $changedBefore, 'after' => $changedAfter];
            }
        }

        return $entries;
    }

    private function apply(Change $change, bool $undo, bool $force): void
    {
        DB::transaction(function () use ($change, $undo, $force): void {
            $entries = $change->entries;

            if (! $force) {
                $conflicts = $this->conflicts($entries, $undo);

                if ($conflicts !== []) {
                    throw ChangeException::changedSince($undo ? 'undo' : 'redo', $conflicts);
                }
            }

            $now = now();

            foreach ($entries as $entry) {
                $target = $undo ? $entry['before'] : $entry['after'];

                if ($target === null) {
                    DB::table($entry['table'])->where('id', $entry['id'])->update(['deleted_at' => $now, 'updated_at' => $now]);

                    continue;
                }

                $links = Arr::pull($target, '__links');

                DB::table($entry['table'])->where('id', $entry['id'])->update([...$target, 'updated_at' => $now]);

                if ($links !== null) {
                    $this->replaceLinks($entry['id'], $links, $now);
                }
            }

            $change->update(['undone_at' => $undo ? $now : null]);
        });
    }

    /**
     * Rows whose current values no longer match the state this change left behind.
     *
     * @param  array<int, array{table: string, id: int, before: array<string, mixed>|null, after: array<string, mixed>}>  $entries
     * @return array<int, array{table: string, id: int}>
     */
    private function conflicts(array $entries, bool $undo): array
    {
        $current = $this->currentRows($entries);
        $conflicts = [];

        foreach ($entries as $entry) {
            $row = $current[$entry['table'].':'.$entry['id']] ?? null;

            if ($row === null) {
                $conflicts[] = ['table' => $entry['table'], 'id' => $entry['id']];

                continue;
            }

            if (! $undo && $entry['before'] === null) {
                $matches = $row['deleted_at'] !== null;
            } else {
                $expected = $undo ? $entry['after'] : $entry['before'];
                $matches = collect($expected)->every(fn ($value, $column) => ($row[$column] ?? null) === $value);
            }

            if (! $matches) {
                $conflicts[] = ['table' => $entry['table'], 'id' => $entry['id']];
            }
        }

        return $conflicts;
    }

    /**
     * @param  array<int, array{table: string, id: int}>  $entries
     * @return array<string, array<string, mixed>>
     */
    private function currentRows(array $entries): array
    {
        $rows = [];

        foreach (collect($entries)->groupBy('table') as $table => $group) {
            foreach ($group->pluck('id')->chunk(500) as $ids) {
                $query = DB::table($table)->whereIn('id', $ids->all());
                $found = $this->collect($rows, $table, $query);

                if ($table === 'paragraphs') {
                    $this->attachLinks($rows, $found);
                }
            }
        }

        return $rows;
    }

    /**
     * Load rows into $rows and return their ids.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<int, int>
     */
    private function collect(array &$rows, string $table, $query): array
    {
        $ids = [];

        foreach ($query->get() as $row) {
            $attributes = Arr::except((array) $row, self::IGNORED);
            $rows[$table.':'.$row->id] = $attributes;
            $ids[] = $row->id;
        }

        return $ids;
    }

    /**
     * Add each paragraph's entity links (raw pivot rows, so soft-deleted entities are included).
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @param  array<int, int>  $paragraphIds
     */
    private function attachLinks(array &$rows, array $paragraphIds): void
    {
        $links = [];

        foreach (self::LINK_TABLES as $name => [$pivot, $column]) {
            foreach (array_chunk($paragraphIds, 500) as $chunk) {
                foreach (DB::table($pivot)->whereIn('paragraph_id', $chunk)->get(['paragraph_id', $column]) as $link) {
                    $links[$link->paragraph_id][$name][] = $link->{$column};
                }
            }
        }

        foreach ($paragraphIds as $id) {
            $entry = [];

            foreach (array_keys(self::LINK_TABLES) as $name) {
                $ids = $links[$id][$name] ?? [];
                sort($ids);
                $entry[$name] = $ids;
            }

            $rows['paragraphs:'.$id]['__links'] = $entry;
        }
    }

    /**
     * @param  array<string, array<int, int>>  $links
     */
    private function replaceLinks(int $paragraphId, array $links, $now): void
    {
        foreach (self::LINK_TABLES as $name => [$pivot, $column]) {
            DB::table($pivot)->where('paragraph_id', $paragraphId)->delete();

            $rows = array_map(
                fn (int $id) => ['paragraph_id' => $paragraphId, $column => $id, 'created_at' => $now, 'updated_at' => $now],
                $links[$name] ?? []
            );

            if ($rows !== []) {
                DB::table($pivot)->insert($rows);
            }
        }
    }
}
