<?php

namespace App\Http\Controllers;

use App\Exceptions\ChangeException;
use App\Models\Story;
use App\Services\ChangeLog;
use Illuminate\Http\RedirectResponse;

class ChangeController extends Controller
{
    public function __construct(private ChangeLog $changes) {}

    public function undo(Story $story): RedirectResponse
    {
        $this->authorize('update', $story);

        try {
            $change = $this->changes->undo($story);
        } catch (ChangeException $e) {
            return $this->back($story)->with('error', $e->getMessage());
        }

        return $this->back($story)
            ->with('success', "Undone: {$change->summary}.")
            ->with('redo', ['story_id' => $story->id, 'summary' => $change->summary]);
    }

    public function redo(Story $story): RedirectResponse
    {
        $this->authorize('update', $story);

        try {
            $change = $this->changes->redo($story);
        } catch (ChangeException $e) {
            return $this->back($story)->with('error', $e->getMessage());
        }

        return $this->back($story)
            ->with('success', "Redone: {$change->summary}.")
            ->with('undo', ['story_id' => $story->id, 'summary' => $change->summary]);
    }

    private function back(Story $story): RedirectResponse
    {
        $story->refresh();

        return $story->trashed()
            ? redirect()->route('stories.index')
            : redirect()->back(fallback: route('stories.show', $story));
    }
}
