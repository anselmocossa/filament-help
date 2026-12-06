<?php

beforeEach(fn () => signIn());

it('renders the markdown, the title, the meta line and the table of contents', function () {
    $html = $this->get('/admin/help/produtos/criar-produto.md')->assertOk()->getContent();

    expect($html)
        ->toContain('Criar um produto')
        ->toContain('Actualizado a 01/12/2026 · Vendas · todas as funções')
        ->toContain('<h2 id="preencher-o-nome" class="fi-help-heading"><a data-card href="#preencher-o-nome">Preencher o nome</a>')
        ->toContain('href="#definir-o-preço"')
        ->toContain('Nesta página')
        ->toContain('Controlar o stock');
});

it('shows an article inside the panel with its images (CA-05)', function () {
    $html = $this->get('/admin/help/produtos/criar-produto.md')->assertOk()->getContent();

    expect($html)->toContain('src="http://localhost/admin/help-api/asset/produtos/img/pixel.png"');

    $this->get('/admin/help-api/asset/produtos/img/pixel.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('links to other articles by their path, anchor included', function () {
    expect($this->get('/admin/help/produtos/criar-produto.md')->getContent())
        ->toContain('href="http://localhost/admin/help/produtos/stock.md#contar-o-stock"');
});

it('strips raw HTML and unsafe links from the markdown', function () {
    $html = $this->get('/admin/help/produtos/criar-produto.md')->assertOk()->getContent();

    expect($html)
        ->not->toContain("<script>alert('x')</script>")
        ->not->toContain('javascript:');
});

it('answers 404 for a missing, hidden or ignored article', function (string $url) {
    $this->get($url)->assertNotFound();
})->with([
    'missing' => '/admin/help/nao-existe.md',
    'hidden by access' => '/admin/help/interno.md',
    'ignored (no screens or hotspots)' => '/admin/help/sem-ajuda.md',
    'dot dot in the path' => '/admin/help/produtos/..%2F..%2Fsecret.md',
    'dot dot first' => '/admin/help/..%2Fsecret.md',
]);

it('refuses to serve a file outside the folder or one that is not an image (CA-05)', function (string $url) {
    $this->get($url)->assertNotFound();
})->with([
    'dot dot' => '/admin/help-api/asset/..%2Fsecret.png',
    'dot dot deep' => '/admin/help-api/asset/produtos%2F..%2F..%2Fsecret.png',
    'dot dot literal' => '/admin/help-api/asset/produtos/../../secret.png',
    'not an image' => '/admin/help-api/asset/produtos/criar-produto.md',
    'missing' => '/admin/help-api/asset/produtos/img/nada.png',
]);
