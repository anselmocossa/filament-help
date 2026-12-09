<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Http\Controllers\Api\ArticleController;
use Filament\Help\Http\Controllers\Api\ContextController;
use Filament\Help\Http\Controllers\AssetController;
use Filament\Help\Http\Controllers\MarkdownController;
use Filament\Help\Http\Controllers\ProgressController;
use Filament\Help\Http\Controllers\SearchController;
use Filament\Help\Http\Controllers\VideoController;
use Filament\Help\Http\Controllers\VoteController;
use Filament\Help\Http\Middleware\UseHelpApi;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

// FilamentHelpPlugin::api(): the help as JSON for clients outside the panel, one set of routes per
// panel that asks for it. Only controllers, so `route:cache` keeps them.
foreach (Filament::getPanels() as $panel) {
    /** @var Panel $panel */
    if (! $panel->hasPlugin(FilamentHelpPlugin::ID)) {
        continue;
    }

    /** @var FilamentHelpPlugin $plugin */
    $plugin = $panel->getPlugin(FilamentHelpPlugin::ID);

    if (! $plugin->hasApi()) {
        continue;
    }

    Route::prefix($plugin->getApiPrefix())
        ->name('filament-help.api.'.$panel->getId().'.')
        ->middleware(UseHelpApi::class.':'.$panel->getId())
        ->group(function () use ($plugin): void {
            Route::middleware($plugin->getApiMiddleware())->group(function (): void {
                Route::get('context', ContextController::class)->name('context');
                Route::get('article/{path}', ArticleController::class)->where('path', '.+')->name('article');
                Route::get('search', SearchController::class)->name('search');
                Route::get('progress', [ProgressController::class, 'show'])->name('progress');
                Route::post('progress', [ProgressController::class, 'store'])->name('progress.store');
                Route::post('votes', [VoteController::class, 'store'])->middleware('throttle:30,1')->name('votes.store');
                Route::get('markdown/{path}', MarkdownController::class)->where('path', '.+')->name('markdown');
            });

            // An <img> or a <video> of the client sends no token: the URL is signed for an hour.
            Route::get('asset/{path}', AssetController::class)->where('path', '.+')->middleware('signed')->name('asset');
            Route::get('video/{path}', VideoController::class)->where('path', '.+')->middleware('signed')->name('video');
        });
}
