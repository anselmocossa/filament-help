<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Support\HelpRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a person has watched. The panel routes are authenticated, so the person is the user of the
 * panel; progress is never shared between users.
 */
class ProgressController
{
    public function show(): JsonResponse
    {
        return response()->json(['progress' => (object) LessonProgress::mapFor(HelpRequest::userId())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'percentage' => ['required', 'integer', 'between:0,100'],
            'seen' => ['nullable', 'boolean'],
        ]);

        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();

        abort_unless($source instanceof InspectableSource, 404);

        $lesson = $source->lesson($data['path']);

        abort_if($lesson === null, 404);

        $progress = LessonProgress::query()->firstOrNew([
            'user_id' => (string) HelpRequest::userId(),
            'lesson_path' => $lesson->path,
        ]);

        // It only goes up: the player sends milestones and a slow connection can deliver them out of order.
        $progress->percentage = max((int) $progress->percentage, (int) $data['percentage']);

        if ($progress->seen_at === null && ($progress->percentage >= LessonProgress::SEEN_THRESHOLD || ($data['seen'] ?? false))) {
            $progress->seen_at = now();
        }

        $progress->save();

        return response()->json($progress->toState());
    }
}
