<?php

use Filament\Facades\Filament;
use Filament\Help\Commands\SyncCommand;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

function syncZip(array $files): string
{
    $file = tempnam(sys_get_temp_dir(), 'fh-zip-');
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::OVERWRITE);

    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();

    return (string) file_get_contents($file);
}

function syncPlugin(string $folder): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)
        ->source(LocalSource::make($folder))
        ->syncFrom('https://help.test/api/conteudo/store', 'segredo');
}

afterEach(function () {
    Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)
        ->source(LocalSource::make(__DIR__.'/../fixtures/help'))
        ->syncFrom(null);
});

it('downloads the help and swaps the folder of the source', function () {
    $folder = sys_get_temp_dir().'/fh-sync-'.uniqid();
    File::ensureDirectoryExists($folder);
    file_put_contents($folder.'/velho.md', "---\ntitle: Velho\n---\n");

    Http::fake(['help.test/*' => Http::response(syncZip([
        'pos/sessoes.md' => "---\ntitle: Sessões\nscreens: [store.products.index]\n---\n\nTexto.",
        'imagens/a.png' => 'png',
        'pos/meta.json' => '{"title":"POS"}',
    ]), 200, ['Content-Type' => 'application/zip'])]);

    $plugin = syncPlugin($folder);

    $this->artisan('help:sync')->expectsOutputToContain('3 files')->assertExitCode(0);

    expect(file_exists($folder.'/pos/sessoes.md'))->toBeTrue()
        ->and(file_exists($folder.'/velho.md'))->toBeFalse()
        ->and(is_dir($folder.'.new'))->toBeFalse()
        ->and(is_dir($folder.'.old'))->toBeFalse()
        ->and($plugin->getSource()->topicsFor('store.products.index')->pluck('title')->all())->toContain('Sessões');

    Http::assertSent(fn (Request $r): bool => $r->hasHeader('Authorization', 'Bearer segredo'));
    File::deleteDirectory($folder);
});

it('keeps the current folder when the site fails or sends nothing', function () {
    $folder = sys_get_temp_dir().'/fh-sync-'.uniqid();
    File::ensureDirectoryExists($folder);
    file_put_contents($folder.'/fica.md', "---\ntitle: Fica\n---\n");
    syncPlugin($folder);

    Http::fake(['help.test/*' => Http::sequence()
        ->push('no', 500)
        ->push(syncZip(['virus.php' => '<?php']), 200)]);

    $this->artisan('help:sync')->assertExitCode(1);
    $this->artisan('help:sync')->expectsOutputToContain('no articles')->assertExitCode(1);

    expect(file_exists($folder.'/fica.md'))->toBeTrue();
    File::deleteDirectory($folder);
});

it('accepts only safe paths and help extensions', function (string $name, bool $ok) {
    expect(SyncCommand::safe($name))->toBe($ok);
})->with([
    ['pos/a.md', true],
    ['imagens/x.png', true],
    ['meta.json', true],
    ['../fora.md', false],
    ['/etc/passwd.md', false],
    ['a/../../b.md', false],
    ['script.php', false],
    ['c:/x.md', false],
]);

it('downloads the help of the API source too, from its own address', function () {
    $panelFolder = sys_get_temp_dir().'/fh-sync-'.uniqid();
    $apiFolder = sys_get_temp_dir().'/fh-sync-api-'.uniqid();

    Http::fake([
        'help.test/api/conteudo/store' => Http::response(syncZip(['pos/sessoes.md' => "---\ntitle: Sessões\n---\n"]), 200, ['Content-Type' => 'application/zip']),
        'help.test/api/conteudo/store-pos-desktop' => Http::response(syncZip([
            'caixa/caixa.md' => "---\ntitle: Caixa\n---\n",
            'index.md' => "---\ntitle: Programa\n---\n",
        ]), 200, ['Content-Type' => 'application/zip']),
    ]);

    syncPlugin($panelFolder)
        ->apiSource(LocalSource::make($apiFolder))
        ->apiSyncFrom('https://help.test/api/conteudo/store-pos-desktop', 'segredo');

    try {
        $this->artisan('help:sync')
            ->expectsOutputToContain('1 files')
            ->expectsOutputToContain('2 files')
            ->assertExitCode(0);
    } finally {
        Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->apiSource(null)->apiSyncFrom(null);
    }

    expect(file_exists($panelFolder.'/pos/sessoes.md'))->toBeTrue()
        ->and(file_exists($apiFolder.'/caixa/caixa.md'))->toBeTrue()
        ->and(file_exists($panelFolder.'/caixa/caixa.md'))->toBeFalse();

    File::deleteDirectory($panelFolder);
    File::deleteDirectory($apiFolder);
});
