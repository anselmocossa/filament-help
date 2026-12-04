<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;

function helpPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

beforeEach(fn () => signIn());

it('renders the dark panel with the Topics tab (CA-02)', function () {
    $html = $this->get('/admin/products/create')->assertOk()->getContent();

    expect($html)
        ->toContain('Tópicos de ajuda')
        ->toContain('placeholder="Pesquisar tópicos de ajuda"')
        ->toContain('data-help-list')
        ->toContain('data-help-tab-button="topics"')
        ->toContain('data-help-tab-button="learning"')
        ->toContain('data-help-collapse')
        ->toContain('data-help-close')
        ->toContain('data-help-trigger')
        ->not->toContain('Ajuda disponível')
        ->not->toContain('data-help-banner')
        ->not->toContain('Neste ecrã')
        ->not->toContain('Relacionados')
        ->not->toContain('Fonte:')
        ->not->toContain('data-help-start-mode')
        ->not->toContain('data-help-start-tour');
});

it('offers "What is this app?" with the first article of the screen', function () {
    $html = $this->get('/admin/products/create')->getContent();

    expect($html)
        ->toContain('data-help-article')
        ->toContain('O que é este app?')
        ->toContain('/admin/help/produtos/criar-produto.md');
});

it('hides "What is this app?" on a screen with no article', function () {
    $html = $this->get('/admin')->assertOk()->getContent();

    expect($html)
        ->not->toContain('data-help-article')
        ->toContain('data-help-search');
});

it('shows the guided tours of the screen in the Help topics tab, next to its ? topics', function () {
    $html = $this->get('/admin/products/create')->getContent();
    $topics = substr($html, strpos($html, 'data-help-tab="topics"'), strpos($html, 'data-help-tab="learning"') - strpos($html, 'data-help-tab="topics"'));
    $learning = substr($html, strpos($html, 'data-help-tab="learning"'));

    expect($topics)->toContain('Visita guiada')->toContain('data-help-tour-choice="0"')->toContain('Criar o primeiro produto')
        ->and($learning)->not->toContain('data-help-tour-choice');
});

it('lists the articles of the same module in the Learning tab', function () {
    $html = $this->get('/admin/products/create')->getContent();

    expect($html)
        ->toContain('Aprendizagem')
        ->toContain('Controlar o stock')
        ->toContain('mailto:?subject=Controlar%20o%20stock&amp;body=')
        ->toContain('Partilhar por email');
});

it('shows the Learning center and Community buttons only with a URL', function () {
    $html = $this->get('/admin/products/create')->getContent();

    expect($html)->not->toContain('Centro de aprendizagem')->not->toContain('Comunidade');

    helpPlugin()->learningCenterUrl('https://learn.example.com')->communityUrl(fn () => 'https://community.example.com');

    $html = $this->get('/admin/products/create')->getContent();

    expect($html)
        ->toContain('href="https://learn.example.com"')
        ->toContain('Centro de aprendizagem')
        ->toContain('href="https://community.example.com"')
        ->toContain('Comunidade')
        ->toContain('target="_blank"');

    helpPlugin()->learningCenterUrl(null)->communityUrl(null);

    expect($this->get('/admin/products/create')->getContent())->not->toContain('Centro de aprendizagem');
});

it('says there is no help for a screen with none, and still offers the search', function () {
    $html = $this->get('/admin')->assertOk()->getContent();

    expect($html)
        ->toContain('Ainda não há ajuda para este ecrã.')
        ->toContain('data-help-search');
});

it('hands the script the hotspot texts and the tours (CA-03, CA-04)', function () {
    $html = $this->get('/admin/products/create')->getContent();

    preg_match('#<script type="application/json" data-help-payload>(.*?)</script>#s', $html, $matches);
    $payload = json_decode($matches[1], true);

    expect($payload['screen'])->toBe('store.products.create')
        ->and($payload['hotspots']['store.products.form.price']['text'])->toBe('Preço com IVA que o cliente paga.')
        ->and($payload['hotspots']['store.products.form.price']['url'])->toEndWith('/admin/help/produtos/criar-produto.md')
        ->and($payload['tours'][0]['steps'])->toHaveCount(3)
        ->and($payload['labels']['step'])->toBe('Passo :n de :m')
        ->and($payload['labels']['definition'])->toBe('Definição')
        ->and($payload['searchUrl'])->toEndWith('/admin/help-api/search');
});

it('shows the changed text of a .md without clearing any cache (CA-07)', function () {
    $folder = helpFolder(['a.md' => "---\ntitle: Primeiro\nscreens: [store.pages.settings]\n---\n"]);
    helpPlugin()->source(LocalSource::make($folder));

    expect($this->get('/admin/settings')->getContent())->toContain('Primeiro');

    file_put_contents("{$folder}/a.md", "---\ntitle: Segundo\nscreens: [store.pages.settings]\n---\n");
    touch("{$folder}/a.md", time() + 20);

    expect($this->get('/admin/settings')->getContent())->toContain('Segundo')->not->toContain('Primeiro');
});

it('filters articles with visibleUsing and can open them outside the panel', function () {
    helpPlugin()->visibleUsing(fn ($article, $user) => $user !== null);

    expect($this->get('/admin/products')->getContent())->toContain('Margens de lucro');

    helpPlugin()->articleUrl(fn ($article) => 'https://help.example.com/'.$article->path);

    $html = $this->get('/admin/products')->getContent();

    expect($html)
        ->toContain('href="https://help.example.com/produtos/stock.md"')
        ->toContain('rel="noopener"');

    helpPlugin()->visibleUsing(null)->articleUrl(null);
});

it('opens articles on an external help site from a base url, and inside the panel without one', function () {
    helpPlugin()->articleUrl('https://help.example.com/store/');

    expect($this->get('/admin/products')->getContent())
        ->toContain('href="https://help.example.com/store/produtos/stock"');

    helpPlugin()->articleUrl(null);

    expect($this->get('/admin/products')->getContent())
        ->not->toContain('https://help.example.com/store/')
        ->toContain('/admin/help/produtos/stock.md');
});

it('leaves out the dots and the tours when they are switched off', function () {
    helpPlugin()->helpMode(false)->guidedTour(false);

    $html = $this->get('/admin/products/create')->getContent();

    expect($html)->not->toContain('data-help-tour-choice');

    preg_match('#<script type="application/json" data-help-payload>(.*?)</script>#s', $html, $matches);

    expect(json_decode($matches[1], true)['hotspots'])->toBe([]);

    helpPlugin()->helpMode()->guidedTour();
});

it('searches through a route of the plugin', function () {
    $this->getJson('/admin/help-api/search?q=stock')
        ->assertOk()
        ->assertJsonPath('results.0.title', 'Controlar o stock')
        ->assertJsonMissing(['title' => 'Margens de lucro']);

    $this->getJson('/admin/help-api/search?q=')->assertOk()->assertJsonPath('results', []);
});
