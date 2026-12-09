<?php

use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Models\Vote;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Tests\Support\TestUser;
use Illuminate\Support\Facades\Route;

// FilamentHelpPlugin::api() in the test panel: prefix api/help, middleware api + auth.

function helpApiUser(): TestUser
{
    $user = TestUser::query()->create(['name' => 'Rosa Nhantumbo', 'email' => fake()->unique()->safeEmail()]);

    test()->actingAs($user);

    return $user;
}

it('asks who the person is on every route but the signed ones', function (string $method, string $uri) {
    $this->json($method, '/api/help'.$uri)->assertUnauthorized();
})->with([
    ['GET', '/context?screen=store.products.create'],
    ['GET', '/article/produtos/stock.md'],
    ['GET', '/search?q=stock'],
    ['GET', '/progress'],
    ['POST', '/progress'],
    ['POST', '/votes'],
    ['GET', '/markdown/produtos/stock.md'],
]);

it('gives the help of a screen: dots with the article they come from, tours, lessons and articles', function () {
    helpApiUser();

    $data = $this->getJson('/api/help/context?screen=store.products.create')->assertOk()->json();

    expect($data['screen'])->toBe('store.products.create')
        ->and($data['product'])->toBe('store')
        ->and($data['fallbackLabel'])->toBe('Create')
        ->and($data['article'])->toMatchArray(['path' => 'produtos/criar-produto.md', 'title' => 'Criar um produto', 'external' => false])
        ->and($data['article']['url'])->toStartWith('http://localhost/')
        ->and($data['hotspots']['store.products.form.price'])->toMatchArray(['text' => 'Preço com IVA que o cliente paga.', 'path' => 'produtos/criar-produto.md'])
        ->and($data['tours'][0])->toMatchArray(['path' => 'visitas/criar-primeiro-produto.md', 'title' => 'Criar o primeiro produto'])
        ->and($data['tours'][0]['steps'])->toHaveCount(3)
        ->and(collect($data['lessons'])->pluck('path')->all())->toBe(['aulas/primeiros-passos/abrir.md', 'aulas/primeiros-passos/vender.md'])
        ->and($data['lessons'][0])->toMatchArray(['duration' => '1:03', 'seen' => false, 'percentage' => 0])
        ->and(collect($data['articles'])->pluck('path')->all())->toContain('produtos/criar-produto.md');
});

it('gives the absolute link of an article that opens on another site', function () {
    helpApiUser();
    $plugin = Filament\Facades\Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
    $plugin->articleUrl(fn ($article): string => '/ajuda/'.$article->path);

    try {
        $data = $this->getJson('/api/help/context?screen=store.products.create')->assertOk()->json();
    } finally {
        $plugin->articleUrl(null);
    }

    expect($data['article'])->toMatchArray(['url' => 'http://localhost/ajuda/produtos/criar-produto.md', 'external' => true]);
});

it('refuses a screen that is missing or not a screen name', function (string $query) {
    helpApiUser();

    $this->getJson('/api/help/context'.$query)->assertUnprocessable();
})->with(['', '?screen=', '?screen=<script>']);

it('gives an article as HTML, with links to other articles as help: and images on signed URLs', function () {
    helpApiUser();

    $data = $this->getJson('/api/help/article/produtos/criar-produto.md')->assertOk()->json();

    expect($data)->toMatchArray(['path' => 'produtos/criar-produto.md', 'title' => 'Criar um produto', 'module' => 'Vendas', 'public' => true, 'productName' => 'Store', 'lesson' => null])
        ->and($data['meta'])->toContain('01/12/2026')
        ->and($data['html'])->toContain('href="help:produtos/stock.md#contar-o-stock"')
        ->and($data['html'])->not->toContain('javascript:')
        ->and(collect($data['toc'])->pluck('text')->all())->toContain('Preencher o nome')
        ->and($data['tree'][0])->toMatchArray(['type' => 'folder', 'title' => 'Produtos e stock'])
        ->and(collect($data['tree'][0]['children'])->pluck('path')->all())->toBe(['produtos/stock.md', 'produtos/criar-produto.md'])
        ->and($data['tree'][0]['children'][0])->not->toHaveKey('article')
        ->and($data['previous'])->toBe(['path' => 'produtos/stock.md', 'title' => 'Controlar o stock'])
        ->and($data['markdownUrl'])->toBe('http://localhost/api/help/markdown/produtos/criar-produto.md');

    preg_match('/<img src="([^"]+)"/', $data['html'], $image);

    expect($image[1] ?? '')->toStartWith('http://localhost/api/help/asset/produtos/img/pixel.png?expires=');

    // The image opens without the token (an <img> sends none), only on the signed URL.
    $this->app['auth']->forgetGuards();
    $this->get(html_entity_decode($image[1]))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/api/help/asset/produtos/img/pixel.png')->assertForbidden();
});

it('gives no article the person may not see, nor one that does not exist', function (string $path) {
    helpApiUser();

    $this->getJson('/api/help/article/'.$path)->assertNotFound();
})->with(['interno.md', 'produtos/precos-conta.md', 'nao-existe.md', '../secret.txt']);

it('gives a lesson with a signed video, the course and what the person has watched', function () {
    $user = helpApiUser();
    LessonProgress::query()->create(['user_id' => (string) $user->id, 'lesson_path' => 'aulas/primeiros-passos/abrir.md', 'percentage' => 100, 'seen_at' => now()]);

    $data = $this->getJson('/api/help/article/aulas/primeiros-passos/vender.md')->assertOk()->json();
    $lesson = $data['lesson'];

    expect($lesson['video'])->toStartWith('http://localhost/api/help/video/aulas/primeiros-passos/vender.md?expires=')
        ->and($lesson['course'])->toBe(['title' => 'Primeiros passos'])
        ->and(collect($lesson['items'])->map(fn (array $item): array => [$item['path'], $item['current'], $item['seen']])->all())->toBe([
            ['aulas/primeiros-passos/abrir.md', false, true],
            ['aulas/primeiros-passos/vender.md', true, false],
        ])
        ->and($lesson['seenCount'])->toBe(1)
        ->and($lesson['next'])->toBeNull()
        ->and($lesson['threshold'])->toBe(LessonProgress::SEEN_THRESHOLD)
        ->and($data['tree'])->toBe([])
        ->and($data['previous'])->toBe(['path' => 'aulas/primeiros-passos/abrir.md', 'title' => 'Abrir a caixa']);

    $this->app['auth']->forgetGuards();
    $this->get($lesson['video'])->assertOk()->assertHeader('Content-Type', 'video/mp4');
});

it('keeps the progress of the person, only going up', function () {
    helpApiUser();
    $path = 'aulas/primeiros-passos/abrir.md';

    $this->postJson('/api/help/progress', ['path' => $path, 'percentage' => 60])->assertOk()->assertExactJson(['percentage' => 60, 'seen' => false]);
    $this->postJson('/api/help/progress', ['path' => $path, 'percentage' => 30])->assertOk()->assertExactJson(['percentage' => 60, 'seen' => false]);
    $this->postJson('/api/help/progress', ['path' => $path, 'percentage' => 95])->assertOk()->assertExactJson(['percentage' => 95, 'seen' => true]);

    expect($this->getJson('/api/help/progress')->assertOk()->json('progress'))->toBe([$path => ['percentage' => 95, 'seen' => true]]);

    // Another person starts from nothing.
    helpApiUser();
    expect($this->getJson('/api/help/progress')->json('progress'))->toBe([]);
});

it('records the vote of the person and replaces it when the person votes again', function () {
    $user = helpApiUser();

    $this->postJson('/api/help/votes', ['path' => 'produtos/stock.md', 'useful' => true])->assertOk();
    $this->postJson('/api/help/votes', ['path' => 'produtos/stock.md', 'useful' => false, 'comment' => 'Falta o inventário.'])->assertOk();

    expect(Vote::query()->count())->toBe(1)
        ->and(Vote::query()->first())->user_id->toBe((string) $user->id)->useful->toBeFalse()->comment->toBe('Falta o inventário.');
});

it('searches and gives the path of each result', function () {
    helpApiUser();

    $results = $this->getJson('/api/help/search?q=stock')->assertOk()->json('results');

    expect(collect($results)->pluck('path')->all())->toContain('produtos/stock.md')
        ->and($results[0]['url'])->toStartWith('http://localhost/');
});

it('gives the markdown of a public article only', function () {
    helpApiUser();

    $this->get('/api/help/markdown/produtos/stock.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=utf-8');
    $this->get('/api/help/markdown/interno.md')->assertNotFound();
});

it('registers only controllers, so route:cache keeps them, and only for the panel that asks', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'filament-help.api.'));

    expect($routes->map(fn ($route): string => $route->getName())->sort()->values()->all())->toBe([
        'filament-help.api.admin.article',
        'filament-help.api.admin.asset',
        'filament-help.api.admin.context',
        'filament-help.api.admin.markdown',
        'filament-help.api.admin.progress',
        'filament-help.api.admin.progress.store',
        'filament-help.api.admin.search',
        'filament-help.api.admin.video',
        'filament-help.api.admin.votes.store',
    ]);

    $routes->each(fn ($route) => $route->prepareForSerialization());
});

it('leaves the links of the panel as they were', function () {
    $user = TestUser::query()->create(['name' => 'Rosa Nhantumbo', 'email' => fake()->unique()->safeEmail()]);
    $this->actingAs($user);

    $html = $this->get('/admin/help/aulas/primeiros-passos/abrir.md')->assertOk()->getContent();

    expect($html)->toContain('/admin/help-api/video/aulas/primeiros-passos/abrir.md?expires=')
        ->not->toContain('/api/help/');
});

describe('a help of its own for the API (apiSource)', function () {
    beforeEach(function () {
        Filament\Facades\Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)
            ->apiSource(LocalSource::make(__DIR__.'/../fixtures/help-app'), 'Store POS Desktop');
    });

    afterEach(function () {
        Filament\Facades\Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID)->apiSource(null);
    });

    it('gives the screens, the tree and the search of the app, not the panel', function () {
        helpApiUser();

        $context = $this->getJson('/api/help/context?screen=store.desktop.caixa')->assertOk()->json();
        $article = $this->getJson('/api/help/article/caixa/caixa.md')->assertOk()->json();
        $search = $this->getJson('/api/help/search?q=stock')->assertOk()->json();

        expect($context['article'])->toMatchArray(['path' => 'caixa/caixa.md', 'title' => 'Caixa do programa'])
            ->and($context['hotspots']['store.desktop.caixa.cobrar']['text'])->toBe('Fecha o pedido e cobra.')
            ->and($article['productName'])->toBe('Store POS Desktop')
            ->and($article['meta'])->toContain('Vendas ao balcão')->not->toContain('· caixa ·')
            ->and($article['html'])->toContain('href="help:index.md"')
            ->and(json_encode($article['tree']))->not->toContain('produtos/')
            ->and($search['results'])->toBe([]);

        $this->getJson('/api/help/article/produtos/criar-produto.md')->assertNotFound();
    });

    it('leaves the panel with its own help', function () {
        $plugin = Filament\Facades\Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);

        expect($plugin->getSource()->article('produtos/criar-produto.md'))->not->toBeNull()
            ->and($plugin->getSource()->article('caixa/caixa.md'))->toBeNull()
            ->and($plugin->getProductName())->toBe('Store');
    });
});
