<?php

namespace App\Http\Middleware;

use App\Models\Story;
use App\Services\ChangeLog;
use App\Services\ChangeScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Wraps every content-mutating web and API route: snapshots the affected rows before and after
 * the request and stores the difference as an undoable change. Requests that change nothing
 * (validation errors, no-ops) record nothing.
 */
class RecordStoryChange
{
    private const SINGULAR = [
        'stories' => 'story',
        'chapters' => 'chapter',
        'sections' => 'section',
        'paragraphs' => 'paragraph',
        'scratchpads' => 'scratchpad',
        'characters' => 'character',
        'locations' => 'location',
        'references' => 'reference',
    ];

    private const ENTITIES = ['character', 'location', 'reference'];

    public function __construct(private ChangeLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $spec = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE']) ? $this->describe($request) : null;
        $story = $spec ? $this->resolveStory($request, $spec) : null;

        if (! $user || ! $story || $story->user_id !== $user->id) {
            return $next($request);
        }

        $scope = $this->scope($request, $spec);
        $before = $this->log->snapshot($story, $scope);

        $response = $next($request);

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $after = $this->log->snapshot($story, $scope);
        $summary = $this->summary($spec, $this->subjectRow($request, $spec, $before, $after));

        $change = $this->log->commit($story, $user, $spec['name'], $summary, $before, $after);

        if ($change && $request->hasSession()) {
            $request->session()->flash('undo', ['story_id' => $story->id, 'summary' => $summary]);
        }

        return $response;
    }

    /**
     * @return array{name: string, type: string, verb: string, parent: string|null}|null
     */
    private function describe(Request $request): ?array
    {
        $name = Str::after((string) $request->route()?->getName(), 'api.v1.');

        $stores = '#^(stories|chapters|sections)\.(chapters|sections|paragraphs|scratchpads|characters|locations|references)\.store$#';
        $others = '#^(stories|chapters|sections|paragraphs|scratchpads|characters|locations|references)\.(update|destroy|confirm|reject|convert|convert-to-\w+|reorder-chapters|reorder-sections|reorder-paragraphs|update-grammar-prompt|merge-with-previous|analyze|move)$#';

        if (preg_match($stores, $name, $m)) {
            return ['name' => $name, 'type' => self::SINGULAR[$m[2]], 'verb' => 'store', 'parent' => self::SINGULAR[$m[1]]];
        }

        if (preg_match($others, $name, $m)) {
            return ['name' => $name, 'type' => self::SINGULAR[$m[1]], 'verb' => $m[2], 'parent' => null];
        }

        return null;
    }

    /**
     * @param  array{name: string, type: string, verb: string, parent: string|null}  $spec
     */
    private function resolveStory(Request $request, array $spec): ?Story
    {
        $type = $spec['parent'] ?? $spec['type'];
        $id = $this->routeId($request, $type);

        if (! $id) {
            return null;
        }

        $storyId = match ($type) {
            'story' => $id,
            'chapter' => DB::table('chapters')->where('id', $id)->value('story_id'),
            'section' => DB::table('sections')->join('chapters', 'chapters.id', '=', 'sections.chapter_id')
                ->where('sections.id', $id)->value('chapters.story_id'),
            'paragraph' => DB::table('paragraphs')->join('sections', 'sections.id', '=', 'paragraphs.section_id')
                ->join('chapters', 'chapters.id', '=', 'sections.chapter_id')
                ->where('paragraphs.id', $id)->value('chapters.story_id'),
            default => DB::table(Str::plural($type))->where('id', $id)->value('story_id'),
        };

        return $storyId ? Story::withTrashed()->find($storyId) : null;
    }

    private function routeId(Request $request, string $type): ?int
    {
        $route = $request->route();
        $value = $route->parameter($type);

        if ($value instanceof Model) {
            return $value->getKey();
        }

        if (is_scalar($value)) {
            return (int) $value;
        }

        if ($route->parameter('entity') === $type && is_scalar($route->parameter('id'))) {
            return (int) $route->parameter('id');
        }

        return null;
    }

    /**
     * @param  array{name: string, type: string, verb: string, parent: string|null}  $spec
     */
    private function scope(Request $request, array $spec): ChangeScope
    {
        $type = $spec['type'];
        $verb = $spec['verb'];
        $id = $this->routeId($request, $spec['parent'] ?? $type);
        $destructive = $verb === 'destroy';

        if ($type === 'story') {
            return $destructive ? new ChangeScope('all', true, true) : new ChangeScope;
        }

        if ($type === 'chapter') {
            return new ChangeScope($destructive || $verb === 'reorder-sections'
                ? DB::table('sections')->where('chapter_id', $id)->pluck('id')->all()
                : 'none');
        }

        if ($type === 'section') {
            $touchesParagraphs = $destructive || $verb === 'reorder-paragraphs';

            return new ChangeScope($touchesParagraphs ? [$id] : 'none');
        }

        if ($type === 'paragraph') {
            $sectionId = $verb === 'store'
                ? $id
                : DB::table('paragraphs')->where('id', $id)->value('section_id');

            return new ChangeScope([$sectionId], entities: true);
        }

        if ($type === 'scratchpad') {
            $sectionId = $verb === 'move' ? (int) $request->input('section_id') : 0;

            return new ChangeScope($sectionId ? [$sectionId] : 'none', scratchpads: true);
        }

        return new ChangeScope(str_starts_with($verb, 'convert') ? 'all' : 'none', entities: in_array($type, self::ENTITIES));
    }

    /**
     * The full row of the item the request was about, for the summary label.
     *
     * @param  array{name: string, type: string, verb: string, parent: string|null}  $spec
     * @param  array<string, array<string, mixed>>  $before
     * @param  array<string, array<string, mixed>>  $after
     * @return array<string, mixed>|null
     */
    private function subjectRow(Request $request, array $spec, array $before, array $after): ?array
    {
        $table = Str::plural($spec['type']);
        $table = $table === 'storys' ? 'stories' : $table;

        if ($spec['verb'] === 'store') {
            $created = array_keys(array_diff_key($after, $before));
            $key = collect($created)->first(fn (string $key) => str_starts_with($key, $table.':'));

            return $key ? $after[$key] : null;
        }

        $id = $this->routeId($request, $spec['type']);

        return $after["{$table}:{$id}"] ?? $before["{$table}:{$id}"] ?? null;
    }

    /**
     * @param  array{name: string, type: string, verb: string, parent: string|null}  $spec
     * @param  array<string, mixed>|null  $row
     */
    private function summary(array $spec, ?array $row): string
    {
        $type = $spec['type'];
        $verb = $spec['verb'];

        if (str_starts_with($verb, 'reorder-')) {
            return 'Reordered '.Str::after($verb, 'reorder-');
        }

        $label = match (true) {
            $row === null => null,
            $type === 'paragraph' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $row['content']))), 40),
            $type === 'scratchpad' => $row['title'] ?: Str::limit(trim(strip_tags((string) $row['content'])), 40),
            default => $row['title'] ?? $row['name'] ?? null,
        };

        $action = match (true) {
            $verb === 'store' => 'Added',
            $verb === 'update' => 'Edited',
            $verb === 'destroy' => 'Deleted',
            $verb === 'confirm' => 'Confirmed',
            $verb === 'reject' => 'Rejected',
            str_starts_with($verb, 'convert') => 'Converted',
            $verb === 'move' => 'Moved',
            $verb === 'merge-with-previous' => 'Merged',
            $verb === 'analyze' => 'Analyzed',
            default => 'Edited grammar prompt of',
        };

        return trim("{$action} {$type}".($label ? " “{$label}”" : ''));
    }
}
