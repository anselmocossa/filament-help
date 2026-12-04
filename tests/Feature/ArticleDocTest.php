<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\Vote;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\Markdown;
use Filament\Help\Support\Tree;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

const PRODUCT = 'produtos/criar-produto.md';
const STOCK = 'produtos/stock.md';
const PAID = 'produtos/precos-conta.md';

function docPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

/**
 * The HTML of an article page, with the Livewire markers and the blank space of Blade taken out.
 */
function page(string $path): string
{
    $html = test()->get('/admin/help/'.$path)->assertOk()->getContent();

    return preg_replace(['/<!--\[if [A-Z]+\]><!\[endif\]-->/', '/\s+/', '/\s+>/'], ['', ' ', '>'], $html);
}

beforeEach(fn () => signIn());

afterEach(fn () => docPlugin()->visibleUsing(null)->articleUrl(null)->productName(null));

// Breadcrumb

it('shows the breadcrumb: Home, product, folder (from meta.json), article', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('aria-label="Migalhas"')
        ->toContain('Início')
        ->toContain('Store')
        ->toContain('Produtos e stock')
        ->toMatch('#aria-current="page" class="is-last">Criar um produto</span>#');
});

it('links the folder crumb to the first page inside it and the home crumb to the panel', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('<a href="http://localhost/admin" wire:navigate>Início</a>')
        ->toContain('<a href="http://localhost/admin/help/'.STOCK.'" wire:navigate>Produtos e stock</a>');
});

it('names the product in the crumb with productName()', function () {
    docPlugin()->productName('Loja TED');

    expect(page(PRODUCT))->toContain('Loja TED');
});

it('does not repeat the heading of the panel: the title is the one h1 of the page', function () {
    $html = page(PRODUCT);

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('<h1 class="fi-help-title">Criar um produto</h1>');
});

// Index tree

it('shows the index of the folder of the article, in the order of its meta.json, with the current one marked', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('aria-label="Índice do Store"')
        ->toContain('id="fi-help-index"')
        ->toContain('data-help-folder data-open="true"')
        ->toMatch('#aria-current="page"[^>]*>Criar um produto</a>#')
        ->and(strpos($html, 'Controlar o stock'))->toBeLessThan(strpos($html, 'class="fi-help-tree-link is-current'));
});

it('leaves out of the index what the user may not see', function () {
    expect(page(PRODUCT))->not->toContain('Margens de lucro');
});

it('shows a closed arrow target and the collapse buttons of the two columns', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('data-help-column="index"')
        ->toContain('data-help-column="aside"')
        ->toContain('aria-label="Fechar o índice"')
        ->toContain('aria-label="Fechar «Nesta página»"')
        ->toContain('data-index="open"')
        ->toContain('data-aside="open"');
});

it('opens an external article of the index outside the panel (articleUrl)', function () {
    docPlugin()->articleUrl('https://help.example.com/store');

    expect(page(PRODUCT))
        ->toContain('href="https://help.example.com/store/produtos/stock" target="_blank" rel="noopener"');
});

it('does not list lessons in the index tree', function () {
    expect(page(PRODUCT))->not->toContain('Abrir a caixa');
});

it('builds the tree from folders, meta.json order, separators, a rest marker and index.md', function () {
    $folder = helpFolder([
        'meta.json' => json_encode(['pages' => ['intro', '---Módulos---', 'loja', '...']]),
        'intro.md' => "---\ntitle: Introdução\nscreens: [a.b.c]\n---\n",
        'zeta.md' => "---\ntitle: Zeta\nscreens: [a.b.c]\n---\n",
        'alfa.md' => "---\ntitle: Alfa\nscreens: [a.b.c]\n---\n",
        'loja/index.md' => "---\ntitle: A Loja\nscreens: [a.b.c]\n---\n",
        'loja/meta.json' => json_encode(['title' => 'Loja e vendas', 'pages' => ['venda', 'devolucao']]),
        'loja/devolucao.md' => "---\ntitle: Devolução\nscreens: [a.b.c]\n---\n",
        'loja/venda.md' => "---\ntitle: Venda\nscreens: [a.b.c]\n---\n",
        'sem-titulo/pagina.md' => "---\ntitle: Página\nscreens: [a.b.c]\n---\n",
    ]);
    $source = LocalSource::make($folder);
    $tree = Tree::make($source->articles(), $source->folders());

    $titles = array_map(fn (array $node): string => $node['title'], $tree->nodes);

    expect($titles)->toBe(['Introdução', 'Módulos', 'Loja e vendas', 'Alfa', 'Sem titulo', 'Zeta']);

    $loja = $tree->nodes[2];

    expect($loja['type'])->toBe('folder')
        ->and($loja['index']['title'])->toBe('A Loja')
        ->and(array_column($loja['children'], 'title'))->toBe(['Venda', 'Devolução']);

    // The folder page comes before what is inside it, in the reading order.
    expect(array_column($tree->pages(), 'title'))->toBe(['Introdução', 'A Loja', 'Venda', 'Devolução', 'Alfa', 'Página', 'Zeta']);
});

it('gives the folder the title of its index.md when there is no meta.json title', function () {
    $folder = helpFolder([
        'caixa/index.md' => "---\ntitle: Abrir a caixa\nscreens: [a.b.c]\n---\n",
        'caixa/fechar.md' => "---\ntitle: Fechar\nscreens: [a.b.c]\n---\n",
    ]);
    $source = LocalSource::make($folder);
    $tree = Tree::make($source->articles(), $source->folders());

    expect($tree->nodes[0]['title'])->toBe('Abrir a caixa')
        ->and(array_column($tree->nodes[0]['children'], 'title'))->toBe(['Fechar']);
});

it('shows only the top folder that holds the article, or only the loose pages for a loose page', function () {
    $folder = helpFolder([
        'solta.md' => "---\ntitle: Solta\nscreens: [a.b.c]\n---\n",
        'a/um.md' => "---\ntitle: Um\nscreens: [a.b.c]\n---\n",
        'b/dois.md' => "---\ntitle: Dois\nscreens: [a.b.c]\n---\n",
    ]);
    $source = LocalSource::make($folder);
    $tree = Tree::make($source->articles(), $source->folders());

    expect(array_column($tree->branch('a/um.md'), 'title'))->toBe(['A'])
        ->and(array_column($tree->branch('solta.md'), 'title'))->toBe(['Solta'])
        ->and($tree->branch('nao/existe.md'))->toBe([])
        ->and(array_column($tree->trail('b/dois.md'), 'title'))->toBe(['B'])
        ->and($tree->trail('solta.md'))->toBe([])
        ->and($tree->neighbours('a/um.md')['next']['title'])->toBe('Dois')
        ->and($tree->neighbours('a/um.md')['previous'])->toBeNull()
        ->and($tree->neighbours('b/dois.md')['previous']['title'])->toBe('Um')
        ->and($tree->neighbours('b/dois.md')['next']['title'])->toBe('Solta')
        ->and($tree->neighbours('solta.md')['next'])->toBeNull();
});

it('does not report a folder meta.json that lists articles as an error', function () {
    $source = LocalSource::make(__DIR__.'/../fixtures/help');

    expect($source->errors())->toBe([])
        ->and($source->folders()['produtos']['title'])->toBe('Produtos e stock');
});

// Title, meta line, notice

it('shows the roles and the account badge of the article', function () {
    docPlugin()->visibleUsing(fn (): bool => true);
    $html = page(PAID);

    expect($html)
        ->toContain('Actualizado a 30/11/2026 · Vendas · Gestor, Vendedor')
        ->toContain('class="fi-help-account">Com conta</span>')
        ->toContain('role="note" class="fi-help-notice"')
        ->toContain('Só para quem tem a conta activa.');
});

it('does not repeat the first heading of the body when it is the title', function () {
    docPlugin()->visibleUsing(fn (): bool => true);

    expect(substr_count(page(PAID), 'Preços por conta</h1>'))->toBe(1)
        ->and(page(PAID))->not->toContain('<h1 id=');
});

it('links the previous and next articles in the order of the index', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('aria-label="Artigo anterior e seguinte"')
        ->toContain('<span class="fi-help-neighbour-label">Anterior</span>')
        ->toContain('<span class="fi-help-neighbour-title">Controlar o stock</span>');
});

// On this page

it('draws "On this page" with every heading level and its id', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('data-help-toc')
        ->toContain('<a href="#preencher-o-nome" data-level="2" data-id="preencher-o-nome">Preencher o nome</a>')
        ->toContain('<a href="#definir-o-preço" data-level="2" data-id="definir-o-preço">Definir o preço</a>');
});

it('gives h2 to h6 ids like github-slugger and lists them in the table of contents', function () {
    $rendered = Markdown::render("# Título\n\n## Como aceder\n\n### Leitura\n\n#### Detalhe\n\n## Como aceder\n\n## Estrutura do relatório\n", 'a.md', fn () => null, fn () => null);

    expect($rendered['toc'])->toBe([
        ['id' => 'como-aceder', 'text' => 'Como aceder', 'level' => 2],
        ['id' => 'leitura', 'text' => 'Leitura', 'level' => 3],
        ['id' => 'detalhe', 'text' => 'Detalhe', 'level' => 4],
        ['id' => 'como-aceder-1', 'text' => 'Como aceder', 'level' => 2],
        ['id' => 'estrutura-do-relatório', 'text' => 'Estrutura do relatório', 'level' => 2],
    ]);
});

it('adds the anchor link and copy button to headings, a scrolling box to tables and a copy button to code', function () {
    $html = (string) Markdown::render("## Dados\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n```php\necho 1;\n```\n", 'a.md', fn () => null, fn () => null)['html'];

    expect($html)
        ->toContain('<h2 id="dados" class="fi-help-heading"><a data-card href="#dados">Dados</a><button type="button" class="fi-help-anchor" data-help-anchor')
        ->toContain('<div class="fi-help-table" tabindex="0"><table>')
        ->toContain('</table></div>')
        ->toContain('<figure class="fi-help-code"><button type="button" class="fi-help-copy" data-help-copy')
        ->toContain('<pre><code class="language-php">echo 1;');
});

it('keeps the body safe: no raw HTML in the decorated output', function () {
    $html = (string) Markdown::render("## <script>alert(1)</script>\n\n<table onclick=\"x()\"><tr><td>x</td></tr></table>\n\n```\n<script>y</script>\n```\n", 'a.md', fn () => null, fn () => null)['html'];

    expect($html)->not->toContain('<script>')->not->toContain('onclick');
});

// Download menu and the .md route

it('draws the toolbar with the three actions and the three download options of the Help centre', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('data-help-act="link"')
        ->toContain('Copiar ligação')
        ->toContain('Partilhar')
        ->toContain('Descarregar')
        ->toContain('Para guardar ou imprimir o artigo.')
        ->toContain('Ficheiro de texto (.md)')
        ->toContain('Para abrir num editor de texto ou dar a um assistente de IA.')
        ->toContain('Copiar o texto')
        ->toContain('Para colar num assistente de IA ou noutro documento.');
});

it('serves the markdown of a public article with its title', function () {
    $response = $this->get('/admin/help-api/markdown/'.PRODUCT)->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/markdown')
        ->and($response->getContent())->toStartWith("# Criar um produto\n\nAbra **Produtos**")
        ->and(substr_count($response->getContent(), '# Criar um produto'))->toBe(1);
});

it('answers 404 for the markdown of an article that is missing, hidden or not public', function (string $path) {
    $this->get('/admin/help-api/markdown/'.$path)->assertNotFound();
})->with(['missing' => 'nao/existe.md', 'hidden' => 'interno.md', 'not public' => PAID]);

it('answers 404 for the markdown of an article that is visible but not public', function () {
    docPlugin()->visibleUsing(fn (): bool => true);

    $this->get('/admin/help-api/markdown/'.PAID)->assertNotFound();

    expect(page(PAID))->not->toContain('data-help-opt="markdown"')->toContain('data-help-opt="pdf"');
});

it('refuses a path that leaves the folder in the markdown route', function () {
    $this->get('/admin/help-api/markdown/..%2Fsecret.md')->assertNotFound();
});

// Was this useful?

it('draws the card with Yes and No and the follow-up of No', function () {
    $html = page(PRODUCT);

    expect($html)
        ->toContain('Foi útil?')
        ->toContain('data-help-vote-value="1">Sim</button>')
        ->toContain('data-help-vote-value="0">Não</button>')
        ->toContain('O que faltou? (opcional, só a equipa da ajuda lê)')
        ->toContain('Obrigado. Ainda bem que ajudou.')
        ->toContain('Obrigado. Vamos melhorar este artigo.');
});

it('has its own votes table', function () {
    expect(Schema::hasColumns('filament_help_votes', ['id', 'user_id', 'article_path', 'useful', 'comment', 'created_at', 'updated_at']))->toBeTrue();
});

it('records the vote of the user of the panel and replaces it when the user votes again', function () {
    $user = Auth::user();
    $url = '/admin/help-api/votes';

    $this->postJson($url, ['path' => PRODUCT, 'useful' => false])->assertOk()->assertJson(['ok' => true]);

    expect(Vote::count())->toBe(1)
        ->and(Vote::first()->useful)->toBeFalse()
        ->and(Vote::first()->user_id)->toBe((string) $user->id)
        ->and(Vote::first()->article_path)->toBe(PRODUCT)
        ->and(Vote::first()->comment)->toBeNull();

    $this->postJson($url, ['path' => PRODUCT, 'useful' => false, 'comment' => 'Faltou um exemplo.'])->assertOk();

    expect(Vote::count())->toBe(1)->and(Vote::first()->comment)->toBe('Faltou um exemplo.');

    $this->postJson($url, ['path' => STOCK, 'useful' => true])->assertOk();

    expect(Vote::count())->toBe(2);
});

it('keeps the votes of each user apart', function () {
    $this->postJson('/admin/help-api/votes', ['path' => PRODUCT, 'useful' => true])->assertOk();

    signIn();
    $this->postJson('/admin/help-api/votes', ['path' => PRODUCT, 'useful' => false])->assertOk();

    expect(Vote::count())->toBe(2);
});

it('refuses a vote for an article that does not exist or that the user may not see', function (string $path) {
    $this->postJson('/admin/help-api/votes', ['path' => $path, 'useful' => true])->assertStatus(422);

    expect(Vote::count())->toBe(0);
})->with(['missing' => 'nao/existe.md', 'hidden' => 'interno.md', 'outside the folder' => '../secret.md']);

it('validates the vote', function (array $payload) {
    $this->postJson('/admin/help-api/votes', $payload)->assertStatus(422);
})->with([
    'no path' => [['useful' => true]],
    'no useful' => [['path' => PRODUCT]],
    'comment too long' => [['path' => PRODUCT, 'useful' => false, 'comment' => str_repeat('a', 1001)]],
]);

it('does not take votes from a guest', function () {
    Auth::guard('web')->logout();

    $this->postJson('/admin/help-api/votes', ['path' => PRODUCT, 'useful' => true])->assertUnauthorized();

    expect(Vote::count())->toBe(0);
});

// Lesson in the same layout

it('puts the lesson in the same layout: crumbs, no index, the course path on the right', function () {
    $html = $this->get('/admin/help/aulas/primeiros-passos/abrir.md')->assertOk()->getContent();

    expect($html)
        ->toContain('data-help-doc')
        ->toContain('data-lesson')
        ->toContain('data-index="none"')
        ->toContain('Aulas')
        ->toContain('Primeiros passos')
        ->toContain('Aula 1 de 2')
        ->toContain('class="fi-help-title fi-help-title-lesson"')
        ->toContain('aria-label="Fechar o percurso"')
        ->toContain('data-help-path')
        ->toContain('aria-label="Aula anterior e seguinte"')
        ->not->toContain('id="fi-help-index"')
        ->not->toContain('data-help-act="link"')
        ->not->toContain('data-help-vote');
});

// Article class

it('reads funcoes and aviso from the header', function () {
    docPlugin()->visibleUsing(fn (): bool => true);
    $article = docPlugin()->getSource()->article(PAID);

    expect($article)->toBeInstanceOf(Article::class)->and($article->funcoes)->toBe(['Gestor', 'Vendedor'])->and($article->aviso)->toBe('Só para quem tem a conta activa.');
});
