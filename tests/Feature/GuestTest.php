<?php

it('gives a guest neither the article, the images nor the search', function (string $url) {
    expect(test()->get($url)->getStatusCode())->toBeIn([302, 401, 403]);
})->with([
    '/admin/help/produtos/criar-produto.md',
    '/admin/help-api/asset/produtos/img/pixel.png',
    '/admin/help-api/search?q=stock',
]);
