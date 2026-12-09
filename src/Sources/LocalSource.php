<?php

namespace Filament\Help\Sources;

use Closure;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\Frontmatter;
use Filament\Help\Support\HelpRequest;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\SafePath;
use Filament\Help\Support\Screens;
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

    protected bool $everyArticle = false;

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
     * Every `.md` of the folder is an article, with or without screens or hotspots. By default a file
     * without them is for the help centre only; a folder written for one app (the help of a desktop
     * app, for example) wants them all, so that its index and its links reach every page.
     */
    public function everyArticle(bool $condition = true): static
    {
        $this->everyArticle = $condition;

        return $this;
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
        $articles = collect($this->index()['articles']);
        $topics = $this->visible(
            $articles
                ->filter(fn (array $article): bool => in_array($screen, $article['screens'], true))
                ->map(fn (array $article): Article => Article::fromArray($article))
        )->values();

        if ($topics->isNotEmpty()) {
            return $topics;
        }

        // A screen with no article of its own gets the articles meant for every screen.
        return $this->visible(
            $articles
                ->filter(fn (array $article): bool => in_array(Screens::EVERY, $article['screens'], true))
                ->map(fn (array $article): Article => Article::fromArray($article))
        )->values();
    }

    public function hotspotsFor(string $screen): array
    {
        $scope = self::scopeOf($screen);
        $index = $this->index();
        $texts = [];
        $everywhere = [];

        foreach ($index['hotspots'] as $tag => $hotspot) {
            $article = $index['articles'][$hotspot['article']] ?? null;

            if ($article === null || ! $this->canSee(Article::fromArray($article))) {
                continue;
            }

            if (in_array($screen, $article['screens'], true) || str_starts_with($tag, $scope.'.')) {
                $texts[$tag] = $hotspot['text'];
            } elseif (in_array(Screens::EVERY, $article['screens'], true)) {
                $everywhere[$tag] = $hotspot['text'];
            }
        }

        // The components of the screen first, then what every screen shares (the topbar).
        return $texts + $everywhere;
    }

    public function toursFor(string $screen): Collection
    {
        // The tours of the screen first, then those offered on every screen.
        return collect($this->index()['tours'])
            ->filter(fn (array $tour): bool => $tour['screen'] === $screen || $tour['screen'] === Screens::EVERY)
            ->sortBy(fn (array $tour): int => $tour['screen'] === Screens::EVERY ? 1 : 0)
            ->map(fn (array $tour): Tour => Tour::fromArray($tour))
            ->filter(fn (Tour $tour): bool => $this->tourVisible($tour))
            ->values();
    }

    public function article(string $path): ?Article
    {
        $path = SafePath::clean($path);
        $index = $this->index();
        $data = $path === null ? null : ($index['articles'][$path] ?? null);

        if ($data === null) {
            return $this->lesson((string) $path);
        }

        $article = Article::fromArray($data);

        return $this->canSee($article) ? $article : null;
    }

    public function lesson(string $path): ?Lesson
    {
        $path = SafePath::clean($path);
        $data = $path === null ? null : ($this->index()['lessons'][$path] ?? null);

        if ($data === null) {
            return null;
        }

        $lesson = Lesson::fromArray($data);

        return $this->canSee($lesson) ? $lesson : null;
    }

    public function lessons(): Collection
    {
        return collect($this->index()['lessons'])
            ->map(fn (array $lesson): Lesson => Lesson::fromArray($lesson))
            ->sort(fn (Lesson $a, Lesson $b): int => [$a->course['id'] ?? "\u{10FFFF}", $a->position, $a->path] <=> [$b->course['id'] ?? "\u{10FFFF}", $b->position, $b->path])
            ->values();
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

    public function folders(): array
    {
        return $this->index()['folders'] ?? [];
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
        return $this->canSee(new Article(path: $tour->path, title: $tour->title, access: $tour->access));
    }

    protected function user(): mixed
    {
        return HelpRequest::user();
    }

    /**
     * @return array{articles: array<string, array<string, mixed>>, lessons: array<string, array<string, mixed>>, courses: array<string, array<string, mixed>>, folders: array<string, array{title: ?string, pages: ?array<int, string>}>, tours: array<string, array<string, mixed>>, hotspots: array<string, array{text: string, article: string}>, duplicates: array<string, array<int, string>>, errors: array<int, array{file: string, message: string}>}
     */
    protected function index(): array
    {
        $signature = $this->signature();
        $key = 'filament-help:index:v5:'.md5($this->path.($this->everyArticle ? ':every' : ''));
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
            if ($file->isFile() && (strtolower($file->getExtension()) === 'md' || $file->getFilename() === 'meta.json')) {
                $files[] = $file;
            }
        }

        usort($files, fn (SplFileInfo $a, SplFileInfo $b): int => strcmp($a->getPathname(), $b->getPathname()));

        return $files;
    }

    /**
     * @return array{articles: array<string, array<string, mixed>>, lessons: array<string, array<string, mixed>>, courses: array<string, array<string, mixed>>, folders: array<string, array{title: ?string, pages: ?array<int, string>}>, tours: array<string, array<string, mixed>>, hotspots: array<string, array{text: string, article: string}>, duplicates: array<string, array<int, string>>, errors: array<int, array{file: string, message: string}>}
     */
    protected function build(): array
    {
        $root = rtrim(str_replace('\\', '/', (string) realpath($this->path)), '/');
        $index = ['articles' => [], 'lessons' => [], 'courses' => [], 'folders' => [], 'tours' => [], 'hotspots' => [], 'duplicates' => [], 'errors' => []];
        $definitions = [];

        foreach ($this->files() as $file) {
            $path = ltrim(Str::after(str_replace('\\', '/', (string) $file->getRealPath()), $root), '/');

            if ($file->getFilename() === 'meta.json') {
                $this->addCourse($index, $path, (string) file_get_contents($file->getPathname()));

                continue;
            }

            try {
                [$meta, $body] = Frontmatter::parse((string) file_get_contents($file->getPathname()));
                $meta = Frontmatter::normalize($meta);
            } catch (Throwable $e) {
                $index['errors'][] = ['file' => $path, 'message' => 'YAML: '.$e->getMessage()];

                continue;
            }

            if (($meta['type'] ?? null) === 'tour') {
                $this->addTour($index, $path, $meta);

                continue;
            }

            if (($meta['format'] ?? null) === 'lesson') {
                $this->addLesson($index, $path, $meta, $body);

                continue;
            }

            $screens = $this->strings($meta['screens'] ?? []);
            $hotspots = $this->hotspots($meta['hotspots'] ?? []);

            // Without screens or hotspots the file is for the help centre only, unless the folder is all for the app.
            if ($screens === [] && $hotspots === [] && ! $this->everyArticle) {
                continue;
            }

            $index['articles'][$path] = (new Article(
                path: $path,
                title: $this->title($meta, $body, $path),
                description: is_scalar($meta['description'] ?? null) ? trim((string) $meta['description']) : '',
                body: $body,
                module: is_scalar($meta['module'] ?? null) ? (string) $meta['module'] : null,
                access: is_scalar($meta['access'] ?? null) ? (string) $meta['access'] : 'public',
                updated: Frontmatter::date($meta['updated'] ?? null),
                screens: $screens,
                hotspots: $hotspots,
                roles: $this->strings($meta['roles'] ?? []),
                notice: is_scalar($meta['notice'] ?? null) ? trim((string) $meta['notice']) : '',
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

        $this->linkCourses($index);

        return $index;
    }

    /**
     * A lesson is a file with `format: lesson`. It needs no screens: it shows on the screens it names
     * and on the screens whose articles have the same `module`.
     *
     * @param  array<string, mixed>  $index
     * @param  array<string, mixed>  $meta
     */
    protected function addLesson(array &$index, string $path, array $meta, string $body): void
    {
        $video = is_scalar($meta['video'] ?? null) ? trim((string) $meta['video']) : '';

        if ($video === '') {
            $index['errors'][] = ['file' => $path, 'message' => 'A lesson needs a `video` (a path on the video disk).'];

            return;
        }

        $clean = SafePath::clean($video);

        if ($clean === null) {
            $index['errors'][] = ['file' => $path, 'message' => "`video` must be a relative path with no `..`: {$video}"];

            return;
        }

        $duration = $meta['duration'] ?? null;

        $index['lessons'][$path] = (new Lesson(
            path: $path,
            title: $this->title($meta, $body, $path),
            description: is_scalar($meta['description'] ?? null) ? trim((string) $meta['description']) : '',
            body: $body,
            module: is_scalar($meta['module'] ?? null) ? (string) $meta['module'] : null,
            access: is_scalar($meta['access'] ?? null) ? (string) $meta['access'] : 'public',
            updated: Frontmatter::date($meta['updated'] ?? null),
            screens: $this->strings($meta['screens'] ?? []),
            video: $clean,
            duration: is_scalar($duration) && trim((string) $duration) !== '' ? trim((string) $duration) : null,
            roles: $this->strings($meta['roles'] ?? []),
            notice: is_scalar($meta['notice'] ?? null) ? trim((string) $meta['notice']) : '',
        ))->toArray();
    }

    /**
     * A course is a folder with a `meta.json` that has `pages`: the order of its lessons.
     *
     * @param  array<string, mixed>  $index
     */
    protected function addCourse(array &$index, string $path, string $json): void
    {
        $meta = json_decode($json, true);

        // Every valid meta.json also names its folder and orders its articles (the index tree).
        if (is_array($meta)) {
            $folder = dirname($path);
            $index['folders'][$folder === '.' ? '' : $folder] = [
                'title' => is_scalar($meta['title'] ?? null) && trim((string) $meta['title']) !== '' ? trim((string) $meta['title']) : null,
                'pages' => is_array($meta['pages'] ?? null) ? $this->strings($meta['pages']) : null,
            ];
        }

        if (! is_array($meta) || ! is_array($meta['pages'] ?? null)) {
            // A meta.json without `pages` is not a course (it may be for something else).
            if (! is_array($meta)) {
                $index['errors'][] = ['file' => $path, 'message' => 'meta.json is not valid JSON.'];
            }

            return;
        }

        $directory = dirname($path);
        $directory = $directory === '.' ? '' : $directory;

        $index['courses'][$directory] = [
            'id' => $directory,
            'title' => is_scalar($meta['title'] ?? null) && trim((string) $meta['title']) !== '' ? trim((string) $meta['title']) : Str::headline(basename($directory ?: 'course')),
            'description' => is_scalar($meta['description'] ?? null) ? trim((string) $meta['description']) : '',
            'pages' => $this->strings($meta['pages']),
            'file' => $path,
        ];
    }

    /**
     * Gives each lesson its course and position. The pages of `meta.json` come first, in order;
     * the lessons of the folder that it does not list follow, by path.
     *
     * @param  array<string, mixed>  $index
     */
    protected function linkCourses(array &$index): void
    {
        foreach ($index['courses'] as $directory => $course) {
            $inFolder = fn (string $path): bool => (dirname($path) === '.' ? '' : dirname($path)) === $directory;

            // The same meta.json orders the articles of a folder (the index of the article page). It is a
            // course only when the folder holds lessons; otherwise its pages are articles, subfolders or
            // separators, and none of them is an error.
            if (array_filter(array_keys($index['lessons']), $inFolder) === []) {
                continue;
            }

            $paths = [];

            foreach ($course['pages'] as $page) {
                $page = preg_replace('/\.md$/', '', $page);
                $lessonPath = ltrim($directory.'/'.$page, '/').'.md';

                if (isset($index['lessons'][$lessonPath])) {
                    $paths[] = $lessonPath;
                } elseif (! isset($index['articles'][$lessonPath])) {
                    $index['errors'][] = ['file' => $course['file'], 'message' => "The page [{$page}] is not a lesson (`format: lesson`) in this folder."];
                }
            }

            $others = array_filter(
                array_keys($index['lessons']),
                fn (string $path): bool => ! in_array($path, $paths, true) && $inFolder($path),
            );

            $paths = array_values(array_unique([...$paths, ...$others]));

            $summary = array_map(fn (string $path): array => [
                'path' => $path,
                'title' => $index['lessons'][$path]['title'],
                'duration' => $index['lessons'][$path]['duration'],
            ], $paths);

            foreach ($paths as $position => $path) {
                $index['lessons'][$path]['course'] = [
                    'id' => $directory,
                    'title' => $course['title'],
                    'description' => $course['description'],
                    'lessons' => $summary,
                ];
                $index['lessons'][$path]['position'] = $position;
            }
        }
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
                // Shown even when its element is not on the screen (centred, without the highlight).
                'always' => filter_var($step['always'] ?? false, FILTER_VALIDATE_BOOLEAN),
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
            access: is_scalar($meta['access'] ?? null) ? (string) $meta['access'] : 'public',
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
