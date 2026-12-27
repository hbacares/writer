<?php

namespace App\Observers;

use App\Models\Chapter;

class ChapterObserver
{
    public function deleted(Chapter $chapter): void
    {
        $chapter->story?->updateWordCount();
    }
}
