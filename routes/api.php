<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChangeController;
use App\Http\Controllers\Api\V1\ChapterController;
use App\Http\Controllers\Api\V1\EntityController;
use App\Http\Controllers\Api\V1\ParagraphController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ScratchpadController;
use App\Http\Controllers\Api\V1\SectionController;
use App\Http\Controllers\Api\V1\StoryController;
use App\Http\Controllers\Api\V1\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'throttle:api', 'record.change'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        Route::get('me', [ProfileController::class, 'show'])->name('me.show');
        Route::patch('me', [ProfileController::class, 'update'])->name('me.update');
        Route::put('me/password', [ProfileController::class, 'updatePassword'])->name('me.password');
        Route::delete('me', [ProfileController::class, 'destroy'])->name('me.destroy');

        Route::get('sync', SyncController::class)->name('sync');

        Route::apiResource('stories', StoryController::class);
        Route::post('stories/{story}/reorder-chapters', [StoryController::class, 'reorderChapters'])->name('stories.reorder-chapters');
        Route::get('stories/{story}/export/pdf', [StoryController::class, 'exportPdf'])->name('stories.export-pdf');
        Route::get('stories/{story}/export/docx', [StoryController::class, 'exportDocx'])->name('stories.export-docx');

        Route::get('stories/{story}/changes', [ChangeController::class, 'index'])->withTrashed()->name('stories.changes');
        Route::post('stories/{story}/undo', [ChangeController::class, 'undo'])->withTrashed()->name('stories.undo');
        Route::post('stories/{story}/redo', [ChangeController::class, 'redo'])->withTrashed()->name('stories.redo');

        Route::apiResource('stories.chapters', ChapterController::class)->shallow();
        Route::post('chapters/{chapter}/reorder-sections', [ChapterController::class, 'reorderSections'])->name('chapters.reorder-sections');

        Route::apiResource('chapters.sections', SectionController::class)->shallow();
        Route::post('sections/{section}/reorder-paragraphs', [SectionController::class, 'reorderParagraphs'])->name('sections.reorder-paragraphs');

        Route::apiResource('sections.paragraphs', ParagraphController::class)->shallow();
        Route::post('paragraphs/{paragraph}/merge-with-previous', [ParagraphController::class, 'mergeWithPrevious'])->name('paragraphs.merge-with-previous');
        Route::post('paragraphs/{paragraph}/analyze', [ParagraphController::class, 'analyze'])->name('paragraphs.analyze');
        Route::post('paragraphs/{paragraph}/ai-suggestions', [ParagraphController::class, 'aiSuggestions'])->name('paragraphs.ai-suggestions');

        Route::apiResource('stories.scratchpads', ScratchpadController::class)->shallow();
        Route::post('scratchpads/{scratchpad}/move', [ScratchpadController::class, 'moveToSection'])->name('scratchpads.move');

        foreach (['character' => 'characters', 'location' => 'locations', 'reference' => 'references'] as $entity => $plural) {
            Route::get("stories/{story}/{$plural}", [EntityController::class, 'index'])->defaults('entity', $entity)->name("stories.{$plural}.index");
            Route::post("stories/{story}/{$plural}", [EntityController::class, 'store'])->defaults('entity', $entity)->name("stories.{$plural}.store");
            Route::get("{$plural}/{id}", [EntityController::class, 'show'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.show");
            Route::get("{$plural}/{id}/usage", [EntityController::class, 'usage'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.usage");
            Route::match(['put', 'patch'], "{$plural}/{id}", [EntityController::class, 'update'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.update");
            Route::delete("{$plural}/{id}", [EntityController::class, 'destroy'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.destroy");
            Route::post("{$plural}/{id}/confirm", [EntityController::class, 'confirm'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.confirm");
            Route::post("{$plural}/{id}/reject", [EntityController::class, 'reject'])->defaults('entity', $entity)->whereNumber('id')->name("{$plural}.reject");
            Route::post("{$plural}/{id}/convert-to-{target}", [EntityController::class, 'convert'])->defaults('entity', $entity)->whereNumber('id')->whereIn('target', array_values(array_diff(['character', 'location', 'reference'], [$entity])))->name("{$plural}.convert");
        }
    });
});
