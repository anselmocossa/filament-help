<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Sources\LocalSource;

function helpPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

beforeEach(fn () => signIn());

it('lists the topics of the screen in the side panel (CA-02)', function () {
    $html = $this->get('/admin/products/create')->assertOk()->getContent();

    expect($html)
        ->toContain('Tópicos de ajuda')
        ->toContain('Neste ecrã')
        ->toContain('Criar um produto')
        ->toContain('Como registar um produto novo com nome, preço e stock.')
        ->toContain('Ler o artigo completo')
        ->toContain('Ajuda disponível')
        ->toContain('Visita guiada')
        ->toContain('Pesquisar na ajuda')
        ->toContain('Fonte: Ficheiros de ajuda')
        ->not->toContain('Controlar o stock</summary>');
});

it('lists related articles of the same module', function () {
    $html = $this->get('/admin/products/create')->getContent();

    expect($html)->toContain('Relacionados')
        ->and($html)->toContain('Controlar o stock');
});

it('says there is no help for a screen with none, and still offers the search', function () {
    $html = $this->get('/admin')->assertOk()->getContent();

    expect($html)
        ->toContain('Ainda não há ajuda para este ecrã.')
        ->toContain('data-help-search')
        ->not->toContain('data-help-start-mode')
        ->not->toContain('data-help-start-tour');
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

it('leaves out the dots and the tours when they are switched off', function () {
    helpPlugin()->helpMode(false)->guidedTour(false);

    $html = $this->get('/admin/products/create')->getContent();

    expect($html)->not->toContain('data-help-start-mode')->not->toContain('data-help-start-tour');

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
