<?php

namespace App\Observers;

use App\Models\Section;

class SectionObserver
{
    public function deleted(Section $section): void
    {
        $section->chapter?->updateWordCount();
    }
}
