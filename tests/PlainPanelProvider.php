<?php

namespace Filament\Help\Tests;

use Filament\Help\Tests\Support\Resources\Products\ProductResource;
use Filament\Panel;
use Filament\PanelProvider;

/**
 * A panel without the plugin: it must get no help markup at all.
 */
class PlainPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('plain')
            ->path('plain')
            ->resources([ProductResource::class]);
    }
}
