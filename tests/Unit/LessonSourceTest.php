<?php

use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Payload;

function lessonMd(string $title, string $video, array $extra = []): string
{
    $header = array_merge(['title' => $title, 'description' => 'Resumo', 'module' => 'Vendas', 'access' => 'public', 'format' => 'lesson', 'video' => $video, 'duration' => '"1:03"'], $extra);

    return "---\n".implode("\n", array_map(fn ($key, $value) => "{$key}: {$value}", array_keys($header), $header))."\n---\n\nCorpo.\n";
}

it('indexes the lessons with their video, duration, module and access', function () {
    $lesson = LocalSource::make(__DIR__.'/../fixtures/help')->lesson('aulas/primeiros-passos/abrir.md');

    expect($lesson)->toBeInstanceOf(Lesson::class)
        ->and($lesson->title)->toBe('Abrir a caixa')
        ->and($lesson->description)->toBe('Escolha a caixa e abra a sessão para começar a vender.')
        ->and($lesson->video)->toBe('primeiros-passos/abrir.mp4')
        ->and($lesson->duration)->toBe('1:03')
        ->and($lesson->module)->toBe('Vendas')
        ->and($lesson->access)->toBe('public');
});

it('keeps lessons out of the articles but opens them as an article', function () {
    $source = LocalSource::make(__DIR__.'/../fixtures/help');

    expect($source->articles()->pluck('path')->all())->not->toContain('aulas/primeiros-passos/abrir.md')
        ->and($source->article('aulas/primeiros-passos/abrir.md'))->toBeInstanceOf(Lesson::class);
});

it('reads a course from meta.json and gives each lesson its place in it', function () {
    $source = LocalSource::make(__DIR__.'/../fixtures/help');
    $lesson = $source->lesson('aulas/primeiros-passos/vender.md');

    expect($lesson->course['title'])->toBe('Primeiros passos')
        ->and(array_column($lesson->course['lessons'], 'path'))->toBe(['aulas/primeiros-passos/abrir.md', 'aulas/primeiros-passos/vender.md'])
        ->and($lesson->course['lessons'][0]['duration'])->toBe('1:03')
        ->and($lesson->position)->toBe(1)
        ->and($lesson->next())->toBeNull()
        ->and($source->lesson('aulas/primeiros-passos/abrir.md')->next()['title'])->toBe('Vender e imprimir');
});

it('follows the pages of meta.json, then adds the lessons it does not list', function () {
    $folder = helpFolder([
        'c/meta.json' => json_encode(['title' => 'Curso', 'pages' => ['segunda', 'primeira']]),
        'c/primeira.md' => lessonMd('Primeira', 'a.mp4'),
        'c/segunda.md' => lessonMd('Segunda', 'b.mp4'),
        'c/extra.md' => lessonMd('Extra', 'c.mp4'),
        'solta.md' => lessonMd('Solta', 'd.mp4'),
    ]);
    $source = LocalSource::make($folder);

    expect($source->lessons()->pluck('title')->all())->toBe(['Segunda', 'Primeira', 'Extra', 'Solta'])
        ->and($source->lesson('solta.md')->course)->toBeNull()
        ->and($source->lesson('c/extra.md')->position)->toBe(2);
});

it('does not take a meta.json without pages for a course', function () {
    $source = LocalSource::make(helpFolder([
        'x/meta.json' => json_encode(['title' => 'Outra coisa']),
        'x/a.md' => lessonMd('A', 'a.mp4'),
    ]));

    expect($source->lesson('x/a.md')->course)->toBeNull()
        ->and($source->errors())->toBe([]);
});

it('reports a bad video path, a missing video field and a page that is not a lesson', function () {
    $source = LocalSource::make(helpFolder([
        'c/meta.json' => json_encode(['title' => 'C', 'pages' => ['a', 'fantasma']]),
        'c/a.md' => lessonMd('A', 'a.mp4'),
        'c/sobe.md' => lessonMd('Sobe', '../../segredo.mp4'),
        'c/absoluto.md' => lessonMd('Abs', '/etc/passwd'),
        'c/sem.md' => "---\ntitle: Sem\nformat: lesson\n---\n",
    ]));

    $messages = collect($source->errors())->pluck('message')->implode("\n");

    expect($source->lessons()->pluck('path')->all())->toBe(['c/a.md'])
        ->and($messages)->toContain('`video` must be a relative path')
        ->and($messages)->toContain('needs a `video`')
        ->and($messages)->toContain('The page [fantasma] is not a lesson');
});

it('shows a lesson on the screens it names and on the screens of its module', function () {
    $source = LocalSource::make(__DIR__.'/../fixtures/help');

    $titles = fn (string $screen): array => Payload::lessonsFor($source, $screen, $source->topicsFor($screen))->pluck('title')->all();

    // store.products.create: the articles are of module Vendas, and "Vender e imprimir" names the screen.
    expect($titles('store.products.create'))->toBe(['Abrir a caixa', 'Vender e imprimir'])
        // store.products.index: module Vendas only.
        ->and($titles('store.products.index'))->toBe(['Abrir a caixa'])
        // A screen with no articles and no lesson naming it.
        ->and($titles('store.pages.settings'))->toBe([]);
});

it('hides a lesson the access rule does not allow', function () {
    $source = LocalSource::make(__DIR__.'/../fixtures/help');

    expect($source->lesson('aulas/restrita/interna.md'))->toBeNull()
        ->and($source->lessons()->pluck('path')->all())->toContain('aulas/restrita/interna.md');

    $source->visibleUsing(fn ($article) => true);

    expect($source->lesson('aulas/restrita/interna.md'))->not->toBeNull();
});

it('does not take the meta.json of a folder of articles for a course', function () {
    $source = LocalSource::make(helpFolder([
        'clientes/meta.json' => json_encode(['title' => 'Clientes', 'pages' => ['gestao', 'so-no-centro', 'subpasta']]),
        'clientes/gestao.md' => "---\ntitle: Gestão\nscreens: [store.customers.index]\n---\nTexto.",
        'clientes/so-no-centro.md' => "---\ntitle: Só no centro\n---\nTexto.",
    ]));

    expect($source->errors())->toBe([]);
});
