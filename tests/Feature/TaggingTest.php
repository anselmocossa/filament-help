<?php

use Filament\Facades\Filament;
use Filament\Help\Support\Manifest;
use Filament\Help\Support\Screens;
use Filament\Help\Tests\Support\Product;
use Filament\Help\Tests\Support\Resources\Products\Pages\EditProduct;
use Filament\Help\Tests\Support\Resources\Products\ProductResource;
use Filament\Help\Tests\Support\ReviewsRelationManager;

beforeEach(function () {
    signIn();
    $this->product = Product::create(['name' => 'Arroz', 'price' => 10, 'stock' => 3]);
});

function pageHtml(string $url): string
{
    return test()->get($url)->assertOk()->getContent();
}

it('stamps the screen and the form fields of an edit page (CA-01)', function () {
    $html = pageHtml("/admin/products/{$this->product->id}/edit");

    expect($html)
        ->toContain('data-help-screen="store.products.edit"')
        ->toContain('data-help="store.products.form.name"')
        ->toContain('data-help="store.products.form.price"')
        ->toContain('data-help="store.products.actions.save"')
        ->toContain('data-help="store.products.actions.delete"');
});

it('stamps the columns and the actions of a list page', function () {
    $html = pageHtml('/admin/products');

    expect($html)
        ->toContain('data-help-screen="store.products.index"')
        ->toContain('data-help="store.products.table.name"')
        ->toContain('data-help="store.products.table.stock"')
        ->toContain('data-help="store.products.actions.qrcode"')
        ->toContain('data-help="store.products.actions.create"');
});

it('stamps the entries of an infolist', function () {
    $html = pageHtml("/admin/products/{$this->product->id}");

    expect($html)
        ->toContain('data-help-screen="store.products.view"')
        ->toContain('data-help="store.products.infolist.name"');
});

it('names loose pages store.pages.{slug}', function () {
    expect(pageHtml('/admin'))->toContain('data-help-screen="store.pages.dashboard"')
        ->and(pageHtml('/admin/settings'))->toContain('data-help-screen="store.pages.settings"');
});

it('lets ->help() fix the name of a component and ->help(false) take it out', function () {
    $html = pageHtml("/admin/products/{$this->product->id}/edit");

    expect($html)
        ->toContain('data-help="store.products.form.code"')
        ->not->toContain('store.products.form.sku')
        ->not->toContain('store.products.form.internal_note');
});

it('gives a panel without the plugin no markup at all', function () {
    Filament::setCurrentPanel(Filament::getPanel('plain'));

    $html = test()->get("/plain/products/{$this->product->id}/edit")->assertOk()->getContent();

    expect($html)
        ->not->toContain('data-help')
        ->not->toContain('fi-help-trigger');
});

it('renders the ? button with an aria-label and the assets', function () {
    $html = pageHtml('/admin');

    expect($html)
        ->toContain('fi-help-trigger')
        ->toContain('data-help-trigger')
        ->toContain('aria-label="Ajuda"')
        ->toContain('filament-help');
});

it('scopes the components of a relation manager by the relation', function () {
    $manager = new ReviewsRelationManager;
    $manager->pageClass = EditProduct::class;

    expect(Screens::scopeFor($manager, 'store'))->toBe('store.products.reviews')
        ->and(Screens::scopeFor(new EditProduct, 'store'))->toBe('store.products')
        ->and(Screens::forPage(EditProduct::class, 'store'))->toBe('store.products.edit')
        ->and(Screens::all(Filament::getPanel('admin'), 'store'))->toContain(
            'store.products.index', 'store.products.create', 'store.products.view', 'store.products.edit',
            'store.pages.dashboard', 'store.pages.settings',
        )->not->toContain('store.pages.help');
});

it('turns the slash of a resource slug into a dot', function () {
    $resource = new class extends ProductResource
    {
        protected static ?string $slug = 'shop/products';
    };

    expect(Screens::resourceScope($resource::class, 'store'))->toBe('store.shop.products');
});

it('writes the tags it drew to the manifest, only when they change', function () {
    pageHtml("/admin/products/{$this->product->id}/edit");

    $path = Manifest::path();
    expect($path)->toBeFile();

    $data = json_decode(file_get_contents($path), true);
    expect($data['tags'])->toHaveKeys(['store.products.form.name', 'store.products.form.price', 'store.products.actions.save']);

    touch($path, time() - 100);
    clearstatcache();
    $mtime = filemtime($path);
    pageHtml("/admin/products/{$this->product->id}/edit");
    clearstatcache();

    expect(filemtime($path))->toBe($mtime);
});
