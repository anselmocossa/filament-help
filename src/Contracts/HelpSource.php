<?php

namespace Filament\Help\Contracts;

use Filament\Help\Support\Article;
use Filament\Help\Support\Tour;
use Illuminate\Support\Collection;

/**
 * Where the help comes from. 1.0.0 ships LocalSource (a folder of .md files).
 */
interface HelpSource
{
    /**
     * @return Collection<int, Article>
     */
    public function topicsFor(string $screen): Collection;

    /**
     * The short text of each ? dot of a screen.
     *
     * @return array<string, string> tag => text
     */
    public function hotspotsFor(string $screen): array;

    /**
     * @return Collection<int, Tour>
     */
    public function toursFor(string $screen): Collection;

    public function article(string $path): ?Article;

    /**
     * @return Collection<int, Article>
     */
    public function search(string $query): Collection;
}
