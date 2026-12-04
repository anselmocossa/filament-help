<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\Payload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);

        $query = mb_substr((string) $request->query('q', ''), 0, 100);

        return response()->json([
            'results' => Payload::items($plugin, $plugin->getSource()->search($query)->take(10)),
        ]);
    }
}
