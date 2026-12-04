<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Manifest;
use Filament\Help\Tests\Support\Product;

function useHelpFolder(array $files): void
{
    Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->source(LocalSource::make(helpFolder($files)));
}

function useFixtureFolder(): void
{
    Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->source(LocalSource::make(__DIR__.'/../fixtures/help'));
}

afterEach(fn () => useFixtureFolder());

it('passes with warnings for the fixture folder', function () {
    $this->artisan('help:check')
        ->expectsOutputToContain('0 error(s)')
        ->assertExitCode(0);
});

it('fails with a screen that does not exist (CA-06)', function () {
    useHelpFolder(['a.md' => "---\ntitle: A\nscreens: [store.products.edit, store.products.voar]\n---\n"]);

    $this->artisan('help:check')
        ->expectsOutputToContain('the screen [store.products.voar] does not exist')
        ->assertExitCode(1);
});

it('fails with a tour for a screen that does not exist', function () {
    useHelpFolder(['t.md' => "---\ntipo: visita\ntitle: T\nscreen: store.nada.index\nsteps:\n  - target: store.nada.form.x\n    title: X\n    text: Y\n---\n"]);

    $this->artisan('help:check')->expectsOutputToContain('store.nada.index')->assertExitCode(1);
});

it('fails with the same tag with text in two files (CA-06)', function () {
    useHelpFolder([
        'a.md' => "---\nscreens: [store.products.edit]\nhotspots:\n  store.products.form.name: Um\n---\n",
        'b.md' => "---\nscreens: [store.products.edit]\nhotspots:\n  store.products.form.name: Dois\n---\n",
    ]);

    $this->artisan('help:check')
        ->expectsOutputToContain('has text in more than one file: a.md, b.md')
        ->assertExitCode(1);
});

it('fails with invalid YAML', function () {
    useHelpFolder(['a.md' => "---\nscreens: [store.products.edit\n---\n"]);

    $this->artisan('help:check')->expectsOutputToContain('a.md: YAML')->assertExitCode(1);
});

it('only warns about tags that are not in the manifest and screens with no help', function () {
    signIn();
    $product = Product::create(['name' => 'Arroz']);
    $this->get("/admin/products/{$product->id}/edit")->assertOk();

    useHelpFolder(['a.md' => "---\nscreens: [store.products.edit]\nhotspots:\n  store.products.form.nao-existe: Texto\n---\n"]);

    $this->artisan('help:check')
        ->expectsOutputToContain('the hotspot [store.products.form.nao-existe] is not in the manifest')
        ->expectsOutputToContain('The screen [store.products.index] has no help')
        ->assertExitCode(0);
});

it('warns about a missing manifest', function () {
    @unlink(Manifest::path());

    $this->artisan('help:check')->expectsOutputToContain('no manifest')->assertExitCode(0);
});

it('fails for a panel that has no plugin', function () {
    $this->artisan('help:check', ['--panel' => 'plain'])->assertExitCode(1);
});

it('prints the manifest as JSON', function () {
    signIn();
    $product = Product::create(['name' => 'Arroz']);
    $this->get("/admin/products/{$product->id}/edit")->assertOk();

    $this->artisan('help:manifest')
        ->expectsOutputToContain('"store.products.form.name"')
        ->assertExitCode(0);
});
