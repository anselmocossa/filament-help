<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\Vote;
use Filament\Help\Support\HelpRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Was this useful?" of the article page. The panel routes are authenticated, so the voter is the
 * user of the panel.
 */
class VoteController
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'useful' => ['required', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $article = $plugin->getSource()->article($data['path']);

        if ($article === null) {
            return response()->json(['message' => __('filament-help::help.article.unknown'), 'errors' => ['path' => [__('filament-help::help.article.unknown')]]], 422);
        }

        Vote::query()->updateOrCreate(
            ['user_id' => (string) HelpRequest::userId(), 'article_path' => $article->path],
            ['useful' => $data['useful'], 'comment' => $data['comment'] ?? null],
        );

        return response()->json(['ok' => true]);
    }
}
