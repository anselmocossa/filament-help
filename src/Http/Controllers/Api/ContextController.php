<?php

namespace Filament\Help\Http\Controllers\Api;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\Payload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The help of one screen of a client: the texts of its ? dots, its tours, and the lessons and
 * articles of the Learning tab.
 */
class ContextController
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['screen' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.*-]+$/']]);

        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);

        return response()->json(Payload::forApi($plugin, $data['screen']));
    }
}
