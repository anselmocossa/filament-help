<?php

namespace Filament\Help\Sources;

use Closure;
use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\Frontmatter;
use Filament\Help\Support\SafePath;
use Filament\Help\Support\Tour;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Reads a folder of .md files. The index (screen => articles, tag => text,
 * screen => tours) is cached with plain arrays and rebuilt when any file of
 * the folder changes, is added or is removed.
 */
class LocalSource implements InspectableSource
{
    protected ?string $name = null;

    protected ?Closure $visibleUsing = null;

    public function __construct(protected string $path) {}

    public static function make(string $path): static
    {
        return new static($path);
    }

    public function name(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): string
    {
        return $this->name ?? __('filament-help::help.source.local');
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @param  Closure(Article, mixed): bool | null  $callback
     */
    public function visibleUsing(?Closure $callback): static
    {
        $this->visibleUsing = $callback;

        return $this;
    }

    public function canSee(Article $article): bool
    {
        if ($this->visibleUsing === null) {
            return $article->isPublic();
        }

        return (bool) ($this->visibleUsing)($article, $this->user());
    }

    public function topicsFor(string $screen): Collection
    {
        return $this->visible(
            collect($this->index()['articles'])
                ->filter(fn (array $article): bool => in_array($screen, $article['screens'], true))
                ->map(fn (array $article): Article => Article::fromArray($article))
        )->values();
    }

    public function hotspotsFor(string $screen): array
    {
        $scope = self::scopeOf($screen);
        $index = $this->index();
        $texts = [];

        foreach ($index['hotspots'] as $tag => $hotspot) {
            $article = $index['articles'][$hotspot['article']] ?? null;

            if ($article === null) {
                continue;
            }

            $applies = in_array($screen, $article['screens'], true) || str_starts_with($tag, $scope.'.');

            if ($applies && $this->canSee(Article::fromArray($article))) {
                $texts[$tag] = $hotspot['text'];
            }
        }

        return $texts;
    }

    public function toursFor(string $screen): Collection
    {
        return collect($this->index()['tours'])
            ->filter(fn (array $tour): bool => $tour['screen'] === $screen)
            ->map(fn (array $tour): Tour => Tour::fromArray($tour))
            ->filter(fn (Tour $tour): bool => $this->tourVisible($tour))
            ->values();
    }

    public function article(string $path): ?Article
    {
        $path = SafePath::clean($path);
        $data = $path === null ? null : ($this->index()['articles'][$path] ?? null);

        if ($data === null) {
            return null;
        }

        $article = Article::fromArray($data);

        return $this->canSee($article) ? $article : null;
    }

    public function search(string $query): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        return $this->visible(
            collect($this->index()['articles'])
                ->map(fn (array $article): Article => Article::fromArray($article))
        )
            ->map(function (Article $article) use ($query): array {
                $score = match (true) {
                    mb_stripos($article->title, $query) !== false => 3,
                    mb_stripos($article->description, $query) !== false => 2,
                    mb_stripos($article->body, $query) !== false => 1,
                    default => 0,
                };

                return ['article' => $article, 'score' => $score];
            })
            ->filter(fn (array $hit): bool => $hit['score'] > 0)
            ->sortByDesc('score')
            ->map(fn (array $hit): Article => $hit['article'])
            ->values();
    }

    public function articles(): Collection
    {
        return collect($this->index()['articles'])
            ->map(fn (array $article): Article => Article::fromArray($article))
            ->values();
    }

    public function tours(): Collection
    {
        return collect($this->index()['tours'])
            ->map(fn (array $tour): Tour => Tour::fromArray($tour))
            ->values();
    }

    public function errors(): array
    {
        return $this->index()['errors'];
    }

    public function duplicates(): array
    {
        return $this->index()['duplicates'];
    }

    public function articleForHotspot(string $tag): ?Article
    {
        $index = $this->index();
        $path = $index['hotspots'][$tag]['article'] ?? null;
        $data = $path === null ? null : ($index['articles'][$path] ?? null);

        if ($data === null) {
            return null;
        }

        $article = Article::fromArray($data);

        return $this->canSee($article) ? $article : null;
    }

    public function assetPath(string $path): ?string
    {
        return SafePath::file($this->path, $path);
    }

    /**
     * The scope of a screen: `store.products.edit` and `store.products.index`
     * share `store.products`; a loose page is its own scope.
     */
    public static function scopeOf(string $screen): string
    {
        $segments = explode('.', $screen);

        if (count($segments) < 2 || (count($segments) >= 3 && $segments[count($segments) - 2] === 'pages')) {
            return $screen;
        }

        array_pop($segments);

        return implode('.', $segments);
    }

    /**
     * @param  Collection<int|string, Article>  $articles
     * @return Collection<int|string, Article>
     */
    protected function visible(Collection $articles): Collection
    {
        return $articles->filter(fn (Article $article): bool => $this->canSee($article));
    }

    protected function tourVisible(Tour $tour): bool
    {
        // A tour is as visible as an article with the same access.
        return $this->canSee(new Article(path: $tour->path, title: $tour->title, acesso: $tour->acesso));
    }

    protected function user(): mixed
    {
        try {
            return Filament::getCurrentPanel() ? Filament::auth()->user() : auth()->user();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{articles: array<string, array<string, mixed>>, tours: array<string, array<string, mixed>>, hotspots: array<string, array{text: string, article: string}>, duplicates: array<string, array<int, string>>, errors: array<int, array{file: string, message: string}>}
     */
    protected function index(): array
    {
        $signature = $this->signature();
        $key = 'filament-help:index:'.md5($this->path);
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['signature'] ?? null) === $signature) {
            return $cached['index'];
        }

        $index = $this->build();

        Cache::forever($key, ['signature' => $signature, 'index' => $index]);

        return $index;
    }

    /**
     * What changes when a file is edited, added or removed: the newest
     * modification time, the number of files and their total size.
     */
    protected function signature(): string
    {
        $latest = 0;
        $count = 0;
        $size = 0;

        foreach ($this->files() as $file) {
            $latest = max($latest, $file->getMTime());
            $size += $file->getSize();
            $count++;
        }

        return "{$latest}:{$count}:{$size}";
    }

    /**
     * @return array<int, SplFileInfo>
     */
    protected function files(): array
    {
        if (! is_dir($this->path)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->path, RecursiveDirectoryIterator::SKIP_DOTS | RecursiveDirectoryIterator::FOLLOW_SYMLINKS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
                $files[] = $file;
            }
        }

        usort($files, fn (SplFileInfo $a, SplFileInfo $b): int => strcmp($a->getPathname(), $b->getPathname()));

        return $files;
    }

    /**
     * @return array{articles: array<string, array<string, mixed>>, tours: array<string, array<string, mixed>>, hotspots: array<string, array{text: string, article: string}>, duplicates: array<string, array<int, string>>, errors: array<int, array{file: string, message: string}>}
     */
    protected function build(): array
    {
        $root = rtrim(str_replace('\\', '/', (string) realpath($this->path)), '/');
        $index = ['articles' => [], 'tours' => [], 'hotspots' => [], 'duplicates' => [], 'errors' => []];
        $definitions = [];

        foreach ($this->files() as $file) {
            $path = ltrim(Str::after(str_replace('\\', '/', (string) $file->getRealPath()), $root), '/');

            try {
                [$meta, $body] = Frontmatter::parse((string) file_get_contents($file->getPathname()));
            } catch (Throwable $e) {
                $index['errors'][] = ['file' => $path, 'message' => 'YAML: '.$e->getMessage()];

                continue;
            }

            if (($meta['tipo'] ?? null) === 'visita') {
                $this->addTour($index, $path, $meta);

                continue;
            }

            $screens = $this->strings($meta['screens'] ?? []);
            $hotspots = $this->hotspots($meta['hotspots'] ?? []);

            // Without screens or hotspots the file is for the help centre only.
            if ($screens === [] && $hotspots === []) {
                continue;
            }

            $index['articles'][$path] = (new Article(
                path: $path,
                title: $this->title($meta, $body, $path),
                description: is_scalar($meta['description'] ?? null) ? trim((string) $meta['description']) : '',
                body: $body,
                modulo: is_scalar($meta['modulo'] ?? null) ? (string) $meta['modulo'] : null,
                acesso: is_scalar($meta['acesso'] ?? null) ? (string) $meta['acesso'] : 'publico',
                updated: Frontmatter::date($meta['actualizado'] ?? $meta['updated'] ?? null),
                screens: $screens,
                hotspots: $hotspots,
            ))->toArray();

            foreach ($hotspots as $tag => $text) {
                $definitions[$tag][] = $path;

                if (! isset($index['hotspots'][$tag])) {
                    $index['hotspots'][$tag] = ['text' => $text, 'article' => $path];
                }
            }
        }

        foreach ($definitions as $tag => $paths) {
            if (count($paths) > 1) {
                $index['duplicates'][$tag] = $paths;
            }
        }

        return $index;
    }

    /**
     * @param  array<string, mixed>  $index
     * @param  array<string, mixed>  $meta
     */
    protected function addTour(array &$index, string $path, array $meta): void
    {
        $screen = is_scalar($meta['screen'] ?? null) ? trim((string) $meta['screen']) : '';
        $steps = [];

        foreach (is_array($meta['steps'] ?? null) ? $meta['steps'] : [] as $step) {
            if (! is_array($step) || ! is_scalar($step['target'] ?? null)) {
                continue;
            }

            $steps[] = [
                'target' => (string) $step['target'],
                'title' => is_scalar($step['title'] ?? null) ? (string) $step['title'] : '',
                'text' => is_scalar($step['text'] ?? null) ? trim((string) $step['text']) : '',
            ];
        }

        if ($screen === '' || $steps === []) {
            $index['errors'][] = ['file' => $path, 'message' => 'A tour needs `screen` and at least one step with a `target`.'];

            return;
        }

        $index['tours'][$path] = (new Tour(
            path: $path,
            title: is_scalar($meta['title'] ?? null) ? (string) $meta['title'] : Str::headline(pathinfo($path, PATHINFO_FILENAME)),
            screen: $screen,
            steps: $steps,
            acesso: is_scalar($meta['acesso'] ?? null) ? (string) $meta['acesso'] : 'publico',
        ))->toArray();
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function title(array $meta, string $body, string $path): string
    {
        if (is_scalar($meta['title'] ?? null) && trim((string) $meta['title']) !== '') {
            return trim((string) $meta['title']);
        }

        if (preg_match('/^#\s+(.+)$/m', $body, $matches)) {
            return trim($matches[1]);
        }

        return Str::headline(pathinfo($path, PATHINFO_FILENAME));
    }

    /**
     * @return array<int, string>
     */
    protected function strings(mixed $value): array
    {
        $value = is_string($value) ? [$value] : $value;

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
            $value,
        ), fn (string $item): bool => $item !== ''));
    }

    /**
     * @return array<string, string>
     */
    protected function hotspots(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $hotspots = [];

        foreach ($value as $tag => $text) {
            if (is_string($tag) && is_scalar($text) && trim((string) $text) !== '') {
                $hotspots[trim($tag)] = trim((string) $text);
            }
        }

        return $hotspots;
    }
}
