<?php

namespace Filament\Help\Contracts;

use Closure;
use Filament\Help\Support\Article;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Tour;
use Illuminate\Support\Collection;

/**
 * What help:check, the related list and the image route need from a source
 * beyond HelpSource: every file it knows, its problems and its images.
 */
interface InspectableSource extends HelpSource
{
    /**
     * A name for the footer of the topics panel.
     */
    public function getName(): string;

    /**
     * Every indexed article, whoever may see it.
     *
     * @return Collection<int, Article>
     */
    public function articles(): Collection;

    /**
     * Every video lesson, whoever may see it, in course order.
     *
     * @return Collection<int, Lesson>
     */
    public function lessons(): Collection;

    public function lesson(string $path): ?Lesson;

    /**
     * @return Collection<int, Tour>
     */
    public function tours(): Collection;

    /**
     * Files that could not be read: [['file' => ..., 'message' => ...]].
     *
     * @return array<int, array{file: string, message: string}>
     */
    public function errors(): array;

    /**
     * Tags with text in more than one file: tag => [file, file, ...].
     *
     * @return array<string, array<int, string>>
     */
    public function duplicates(): array;

    /**
     * The `meta.json` of each folder, for the index tree: folder => ['title' => ?, 'pages' => ?]. The
     * root folder is ''. `pages` is the order of the folder (`...` is the rest, `---Title---` a separator).
     *
     * @return array<string, array{title: ?string, pages: ?array<int, string>}>
     */
    public function folders(): array;

    /**
     * The article that gives the text of a hotspot.
     */
    public function articleForHotspot(string $tag): ?Article;

    public function canSee(Article $article): bool;

    /**
     * The real path of an image or file next to the articles, only when it
     * sits inside the folder of the source.
     */
    public function assetPath(string $path): ?string;

    public function visibleUsing(?Closure $callback): static;
}
