<?php

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Support\Colors\Color;

function colorPlugin(): FilamentHelpPlugin
{
    return Filament::getPanel('admin')->getPlugin(FilamentHelpPlugin::ID);
}

beforeEach(fn () => signIn());

afterEach(fn () => colorPlugin()->color(null)->hotspotColor(null)->panelColor(null));

it('keeps the default colours without a style tag of its own', function () {
    expect(colorPlugin()->getColorVariables())->toBe([])
        ->and($this->get('/admin/products/create')->getContent())->not->toContain('data-filament-help-colors');
});

it('uses a panel colour by name through its CSS variables', function () {
    colorPlugin()->color('primary');

    expect(colorPlugin()->getColorVariables())
        ->toHaveKey('--fh-accent-600', 'var(--primary-600)')
        ->toHaveKey('--fh-accent-50', 'var(--primary-50)')
        ->not->toHaveKey('--fh-dot-600');
});

it('takes a Filament palette, the name of one and a CSS colour', function () {
    colorPlugin()->color(Color::Blue)->hotspotColor('violet')->panelColor('#1e293b');

    $variables = colorPlugin()->getColorVariables();

    expect($variables['--fh-accent-600'])->toBe(Color::Blue[600])
        ->and($variables['--fh-dot-600'])->toBe(Color::Violet[600])
        ->and($variables)->toHaveKeys(['--fh-panel-700', '--fh-panel-800', '--fh-panel-900', '--fh-panel-950'])
        ->and($variables)->not->toHaveKey('--fh-panel-600')
        ->and($variables['--fh-panel-900'])->toStartWith('oklch(');
});

it('writes the colours in the head of the panel', function () {
    colorPlugin()->color('info')->hotspotColor('danger')->panelColor('gray');

    expect($this->get('/admin/products/create')->getContent())
        ->toContain('<style data-filament-help-colors>')
        ->toContain('--fh-accent-700: var(--info-700);')
        ->toContain('--fh-dot-600: var(--danger-600);')
        ->toContain('--fh-panel-900: var(--gray-900);');
});

it('refuses a value that could break out of the style tag', function () {
    colorPlugin()->color(array_replace(Color::Blue, [600 => 'red; } body { display: none']));

    colorPlugin()->getColorVariables();
})->throws(InvalidArgumentException::class, 'Invalid colour value.');
