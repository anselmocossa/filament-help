<?php

use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\Frontmatter;
use Filament\Help\Support\SafePath;

function fixtureSource(): LocalSource
{
    return LocalSource::make(__DIR__.'/../fixtures/help');
}

it('lists the articles whose screens include the screen (CA-02)', function () {
    $topics = fixtureSource()->topicsFor('store.products.edit');

    expect($topics->pluck('title')->all())->toBe(['Criar um produto'])
        ->and($topics->first()->description)->toBe('Como registar um produto novo com nome, preço e stock.')
        ->and($topics->first()->updated)->toBe('2026-12-01')
        ->and(fixtureSource()->topicsFor('store.nada.edit'))->toBeEmpty();
});

it('ignores a file with no screens and no hotspots', function () {
    $paths = fixtureSource()->articles()->pluck('path')->all();

    expect($paths)->not->toContain('sem-ajuda.md')
        ->and(fixtureSource()->article('sem-ajuda.md'))->toBeNull();
});

it('gives the hotspot texts of a screen and only those of its scope', function () {
    $hotspots = fixtureSource()->hotspotsFor('store.products.create');

    expect($hotspots)
        ->toHaveKey('store.products.form.price', 'Preço com IVA que o cliente paga.')
        ->toHaveKey('store.products.form.name')
        ->and(fixtureSource()->hotspotsFor('store.customers.create'))->toBeEmpty();
});

it('reads the tours of a screen from files with type: tour', function () {
    $tours = fixtureSource()->toursFor('store.products.create');

    expect($tours)->toHaveCount(1)
        ->and($tours->first()->title)->toBe('Criar o primeiro produto')
        ->and($tours->first()->steps)->toHaveCount(3)
        ->and($tours->first()->steps[0]['target'])->toBe('store.products.form.name')
        ->and(fixtureSource()->toursFor('store.products.index'))->toBeEmpty()
        ->and(fixtureSource()->topicsFor('store.products.create')->pluck('path')->all())->not->toContain('visitas/criar-primeiro-produto.md');
});

it('keeps the always flag of a tour step, off by default', function () {
    $source = LocalSource::make(helpFolder([
        'v.md' => "---\ntype: tour\ntitle: Vender\nscreen: x.pages.pos\nsteps:\n  - target: x.pages.pos.a\n    text: A\n  - target: x.pages.pos.b\n    text: B\n    always: true\n---\n",
    ]));

    $steps = $source->toursFor('x.pages.pos')->first()->steps;

    expect($steps[0]['always'])->toBeFalse()
        ->and($steps[1]['always'])->toBeTrue();
});

it('hides what is not public unless visibleUsing lets it through', function () {
    expect(fixtureSource()->topicsFor('store.products.index')->pluck('path')->all())
        ->toBe(['produtos/stock.md']);

    $seen = [];
    $source = fixtureSource()->visibleUsing(function (Article $article, $user) use (&$seen) {
        $seen[] = $article->access;

        return $article->access !== 'internal' || $user !== null;
    });

    // No signed in user: still hidden.
    expect($source->topicsFor('store.products.index')->pluck('path')->all())->toBe(['produtos/stock.md'])
        ->and($seen)->toContain('internal');

    signIn();
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    expect($source->topicsFor('store.products.index')->pluck('path')->sort()->values()->all())
        ->toBe(['interno.md', 'produtos/stock.md'])
        ->and($source->article('interno.md'))->not->toBeNull();
});

it('hides the hotspots of an article nobody may see', function () {
    $folder = helpFolder(['a.md' => "---\naccess: internal\nhotspots:\n  x.y.form.z: Texto\n---\n"]);

    expect(LocalSource::make($folder)->hotspotsFor('x.y.edit'))->toBeEmpty()
        ->and(LocalSource::make($folder)->visibleUsing(fn () => true)->hotspotsFor('x.y.edit'))->toHaveKey('x.y.form.z');
});

it('finds duplicated tags in two files and invalid YAML', function () {
    $folder = helpFolder([
        'a.md' => "---\nscreens: [x.y.edit]\nhotspots:\n  x.y.form.z: Um\n---\n",
        'b.md' => "---\nscreens: [x.y.edit]\nhotspots:\n  x.y.form.z: Dois\n---\n",
        'c.md' => "---\nscreens: [x.y.edit\n---\n",
        'd.md' => "---\ntype: tour\ntitle: Sem passos\nscreen: x.y.edit\n---\n",
    ]);

    $source = LocalSource::make($folder);

    expect($source->duplicates())->toBe(['x.y.form.z' => ['a.md', 'b.md']])
        ->and(collect($source->errors())->pluck('file')->all())->toContain('c.md', 'd.md')
        ->and($source->hotspotsFor('x.y.edit')['x.y.form.z'])->toBe('Um');
});

it('searches title, description and body, best match first', function () {
    $titles = fixtureSource()->search('stock')->pluck('title')->all();

    expect($titles[0])->toBe('Controlar o stock')
        ->and($titles)->toContain('Criar um produto')
        ->and(fixtureSource()->search('margens'))->toBeEmpty()
        ->and(fixtureSource()->search('contagem por armazém')->pluck('path')->all())->toBe(['produtos/stock.md'])
        ->and(fixtureSource()->search('   '))->toBeEmpty();
});

it('picks up a changed, added and removed file with no cache to clear (CA-07)', function () {
    $folder = helpFolder(['a.md' => "---\ntitle: Antes\nscreens: [x.y.edit]\n---\n"]);
    $source = LocalSource::make($folder);

    expect($source->topicsFor('x.y.edit')->pluck('title')->all())->toBe(['Antes']);

    file_put_contents("{$folder}/a.md", "---\ntitle: Depois\nscreens: [x.y.edit]\n---\n");
    touch("{$folder}/a.md", time() + 10);

    expect($source->topicsFor('x.y.edit')->pluck('title')->all())->toBe(['Depois']);

    file_put_contents("{$folder}/b.md", "---\ntitle: Novo\nscreens: [x.y.edit]\n---\n");

    expect($source->topicsFor('x.y.edit')->pluck('title')->sort()->values()->all())->toBe(['Depois', 'Novo']);

    unlink("{$folder}/b.md");

    expect($source->topicsFor('x.y.edit')->pluck('title')->all())->toBe(['Depois']);
});

it('does not read the files again while nothing changes', function () {
    $folder = helpFolder(['a.md' => "---\ntitle: A\nscreens: [x.y.edit]\n---\n"]);
    $source = LocalSource::make($folder);
    $source->topicsFor('x.y.edit');

    $key = 'filament-help:index:v5:'.md5($folder);
    $cached = cache()->get($key);
    cache()->put($key, ['signature' => $cached['signature'], 'index' => array_replace($cached['index'], ['articles' => []])]);

    // The cache is trusted while the signature of the folder is the same.
    expect($source->topicsFor('x.y.edit'))->toBeEmpty();
});

it('cleans paths and refuses to leave the folder', function () {
    expect(SafePath::clean('a/b.md'))->toBe('a/b.md')
        ->and(SafePath::clean('a//./b.md'))->toBe('a/b.md')
        ->and(SafePath::clean('../a.md'))->toBeNull()
        ->and(SafePath::clean('a/../../b.md'))->toBeNull()
        ->and(SafePath::clean('/etc/passwd'))->toBeNull()
        ->and(SafePath::clean('a\\b.md'))->toBeNull()
        ->and(SafePath::clean("a\0b"))->toBeNull()
        ->and(SafePath::resolve('a/b.md', 'img/x.png'))->toBe('a/img/x.png')
        ->and(SafePath::resolve('a/b.md', '../x.png'))->toBe('x.png')
        ->and(SafePath::resolve('a/b.md', '../../x.png'))->toBeNull()
        ->and(SafePath::resolve('a/b.md', 'https://x.com/a.png'))->toBeNull()
        ->and(fixtureSource()->assetPath('produtos/img/pixel.png'))->toBeFile()
        ->and(fixtureSource()->assetPath('../secret.png'))->toBeNull()
        ->and(fixtureSource()->assetPath('produtos/../../secret.png'))->toBeNull();
});

it('does not follow a symlink out of the folder', function () {
    $folder = helpFolder(['a.md' => "---\nscreens: [x.y.edit]\n---\n"]);
    symlink(__DIR__.'/../fixtures/secret.png', "{$folder}/link.png");

    expect(LocalSource::make($folder)->assetPath('link.png'))->toBeNull();
});

it('still reads the Portuguese header of older help folders', function () {
    $folder = helpFolder([
        'a.md' => "---\ntitle: A\nmodulo: Vendas\nacesso: conta\nactualizado: 2026-01-02\nfuncoes: [Gestor]\naviso: Cuidado\nscreens: [x.y.index]\n---\nTexto\n",
        't.md' => "---\ntipo: visita\ntitle: T\nscreen: x.y.index\nsteps:\n  - target: x.y.form.z\n    text: Z\n---\n",
    ]);

    $source = LocalSource::make($folder)->visibleUsing(fn (): bool => true);
    $article = $source->article('a.md');

    expect($article->module)->toBe('Vendas')
        ->and($article->access)->toBe('account')
        ->and($article->updated)->toBe('2026-01-02')
        ->and($article->roles)->toBe(['Gestor'])
        ->and($article->notice)->toBe('Cuidado')
        ->and($source->toursFor('x.y.index'))->toHaveCount(1);
});

it('prefers the English key when a header has both', function () {
    expect(Frontmatter::normalize(['acesso' => 'conta', 'access' => 'public', 'formato' => 'aula']))
        ->toBe(['access' => 'public', 'format' => 'lesson']);
});

it('keeps a file without screens or hotspots out, unless every article is asked for', function () {
    $folder = __DIR__.'/../fixtures/help-app';

    expect(LocalSource::make($folder)->article('definicoes.md'))->toBeNull()
        ->and(LocalSource::make($folder)->everyArticle()->article('definicoes.md')?->title)->toBe('Definições do programa');
});
