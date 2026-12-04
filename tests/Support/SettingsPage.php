<?php

namespace Filament\Help\Tests\Support;

use Filament\Pages\Page;

class SettingsPage extends Page
{
    protected static ?string $slug = 'settings';

    protected string $view = 'filament-panels::pages.page';
}
