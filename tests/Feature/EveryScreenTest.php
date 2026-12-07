<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Payload;
use Filament\Help\Support\Screens;
use Filament\Pages\Page;
use Filament\Panel;

/**
 * `screens: ['*']` and `screen: '*'`: the help of what every page shares (the
 * topbar, the navigation), shown where a screen has no help of its own.
 */
function everyScreenFiles(): array
{
    return [
        'navegacao.md' => "---\ntitle: Como navegar\nscreens: ['*']\nhotspots:\n  store.topbar.search: Procura em toda a aplicação.\n  store.topbar.user-menu: Perfil, tema e sair.\n---\nCorpo.\n",
        'produtos/editar.md' => "---\ntitle: Editar um produto\nscreens: [store.products.edit]\nhotspots:\n  store.products.form.price: Preço com IVA.\n---\nCorpo.\n",
        'visitas/navegacao.md' => "---\ntype: tour\ntitle: Conhecer a aplicação\nscreen: '*'\nsteps:\n  - target: store.topbar.search\n    text: Pesquisa\n---\n",
        'visitas/editar.md' => "---\ntype: tour\ntitle: Editar o primeiro produto\nscreen: store.products.edit\nsteps:\n  - target: store.products.form.price\n    text: Preço\n---\n",
    ];
}

function useEveryScreenFolder(): LocalSource
{
    $source = LocalSource::make(helpFolder(everyScreenFiles()));
    Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->source($source);

    return $source;
}

afterEach(fn () => Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->source(LocalSource::make(__DIR__.'/../fixtures/help')));

it('gives a screen with no article the articles meant for every screen', function () {
    $source = useEveryScreenFolder();

    expect($source->topicsFor('store.customers.create')->pluck('title')->all())->toBe(['Como navegar'])
        ->and($source->topicsFor('store.products.edit')->pluck('title')->all())->toBe(['Editar um produto']);
});

it('applies the hotspots of an article for every screen on every screen, after those of the screen', function () {
    $source = useEveryScreenFolder();

    expect($source->hotspotsFor('store.customers.create'))
        ->toHaveKey('store.topbar.search', 'Procura em toda a aplicação.')
        ->and(array_keys($source->hotspotsFor('store.products.edit')))
        ->toBe(['store.products.form.price', 'store.topbar.search', 'store.topbar.user-menu']);
});

it('offers the tour for every screen after the tours of the screen', function () {
    $source = useEveryScreenFolder();

    expect($source->toursFor('store.products.edit')->pluck('title')->all())->toBe(['Editar o primeiro produto', 'Conhecer a aplicação'])
        ->and($source->toursFor('store.customers.index')->pluck('title')->all())->toBe(['Conhecer a aplicação']);
});

it('closes the Learning list of a screen with its own help with the article for every screen', function () {
    $source = useEveryScreenFolder();

    expect(Payload::learning($source, $source->topicsFor('store.products.edit'))->pluck('title')->all())
        ->toBe(['Editar um produto', 'Como navegar'])
        ->and(Payload::learning($source, $source->topicsFor('store.customers.create'))->pluck('title')->all())
        ->toBe(['Como navegar']);
});

it('accepts * as a screen and stops warning about screens with no help', function () {
    useEveryScreenFolder();

    $this->artisan('help:check')
        ->expectsOutputToContain('0 error(s)')
        ->doesntExpectOutputToContain('has no help')
        ->doesntExpectOutputToContain('store.topbar.search')
        ->assertExitCode(0);
});

it('tags the help button and hands the script the product for the topbar tags', function () {
    signIn();
    useEveryScreenFolder();

    $html = $this->get('/admin/settings')->assertOk()->getContent();

    preg_match('#<script type="application/json" data-help-payload>(.*?)</script>#s', $html, $matches);
    $payload = json_decode($matches[1], true);

    expect($html)->toContain('data-help="store.topbar.help"')
        ->and($payload['product'])->toBe('store')
        ->and($payload['hotspots'])->toHaveKey('store.topbar.search')
        ->and(collect($payload['tours'])->pluck('title')->all())->toContain('Conhecer a aplicação');
});

it('names the topbar tags of a product', function () {
    expect(Screens::topbarTags('store'))->toBe([
        'store.topbar.search', 'store.topbar.notifications', 'store.topbar.user-menu', 'store.topbar.sidebar', 'store.topbar.help',
    ]);
});

it('names a page at the root of the panel home', function () {
    $page = new class extends Page
    {
        public static function getSlug(?Panel $panel = null): string
        {
            return '';
        }
    };

    expect(Screens::forPage($page::class, 'store'))->toBe('store.pages.home');
});
