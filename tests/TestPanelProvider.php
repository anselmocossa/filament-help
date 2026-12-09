<?php

namespace Filament\Help\Tests;

use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Tests\Support\Resources\Products\ProductResource;
use Filament\Help\Tests\Support\SettingsPage;
use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->default()
            ->path('admin')
            ->login()
            ->authMiddleware([Authenticate::class])
            ->resources([ProductResource::class])
            ->pages([Dashboard::class, SettingsPage::class])
            ->plugin(
                FilamentHelpPlugin::make()
                    ->product('store')
                    ->source(LocalSource::make(__DIR__.'/fixtures/help'))
                    ->api(prefix: 'api/help', middleware: ['api', 'auth'])
            );
    }
}
