<?php

namespace Filament\Help;

use Filament\Help\Commands\CheckCommand;
use Filament\Help\Commands\ManifestCommand;
use Filament\Help\Commands\RecordCommand;
use Filament\Help\Commands\SyncCommand;
use Filament\Help\Support\Manifest;
use Filament\Help\Support\Tagger;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentHelpServiceProvider extends PackageServiceProvider
{
    public const PACKAGE = 'anselmocossa/filament-help';

    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-help')
            ->hasViews()
            ->hasTranslations()
            ->hasMigrations(['create_filament_help_lesson_progress_table', 'create_filament_help_votes_table'])
            ->runsMigrations()
            ->hasRoute('api')
            ->hasCommands([CheckCommand::class, ManifestCommand::class, RecordCommand::class, SyncCommand::class]);
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(Manifest::class);
    }

    public function packageBooted(): void
    {
        // loadedOnRequest(): only a panel that uses the plugin links them
        // (see FilamentHelpPlugin::renderHead()).
        FilamentAsset::register([
            Css::make('filament-help', __DIR__.'/../resources/css/filament-help.css')->loadedOnRequest(),
            Js::make('filament-help', __DIR__.'/../resources/js/filament-help.js')->loadedOnRequest(),
        ], static::PACKAGE);

        // ->help('id') and ->help(false) on fields, columns, actions and entries.
        Tagger::macros();
    }
}
