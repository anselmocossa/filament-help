<?php

namespace Filament\Help\Pages;

use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Support\Article;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Markdown;
use Filament\Help\Support\Payload;
use Filament\Help\Support\Tree;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * An article of the help, inside the panel: /{panel}/help/{path}.
 */
class HelpArticle extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'help';

    protected string $view = 'filament-help::pages.article';

    public string $path = '';

    /**
     * The path has slashes (`products/create.md`), so the route takes the rest
     * of the URL. The signature is open so it fits Filament 4 and 5.
     */
    public static function routes(Panel $panel, mixed ...$arguments): void
    {
        Route::get(static::getRoutePath($panel), static::class)
            ->middleware(static::getRouteMiddleware($panel))
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->where('path', '.+')
            ->name(static::getRelativeRouteName($panel));
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/help/{path}';
    }

    public function mount(string $path): void
    {
        $this->path = $path;

        abort_if($this->getArticle() === null, 404);
    }

    public function getArticle(): ?Article
    {
        return $this->plugin()->getSource()->article($this->path);
    }

    public function getLesson(): ?Lesson
    {
        $article = $this->getArticle();

        return $article instanceof Lesson ? $article : null;
    }

    /**
     * What the lesson layout needs: the video URL, the progress of the user, the course in order
     * (only the lessons the user may see) and the next lesson.
     *
     * @return array<string, mixed>
     */
    public function getLessonData(): array
    {
        $plugin = $this->plugin();
        $lesson = $this->getLesson();
        $source = $plugin->getSource();

        $course = collect($lesson->course['lessons'] ?? [])
            ->map(fn (array $item): ?Lesson => $source instanceof InspectableSource ? $source->lesson($item['path']) : null)
            ->filter()
            ->values();

        $paths = $course->pluck('path')->push($lesson->path)->unique()->all();
        $progress = Payload::progress($paths);

        $items = $course->map(fn (Lesson $item): array => [
            'path' => $item->path,
            'title' => $item->title,
            'duration' => $item->duration,
            'current' => $item->path === $lesson->path,
            'seen' => $progress[$item->path]['seen'] ?? false,
            ...$plugin->articleLink($item),
        ])->all();

        $position = $course->search(fn (Lesson $item): bool => $item->path === $lesson->path);
        $next = $position === false ? null : $course->get($position + 1);
        $state = $progress[$lesson->path] ?? ['percentage' => 0, 'seen' => false];

        return [
            'video' => $plugin->videoLink($lesson),
            'state' => $state,
            'course' => $lesson->course === null ? null : ['title' => $lesson->course['title']],
            'items' => $items,
            'seenCount' => count(array_filter($items, fn (array $item): bool => $item['seen'])),
            'next' => $next ? ['title' => $next->title, ...$plugin->articleLink($next)] : null,
            'config' => [
                'path' => $lesson->path,
                'percentage' => $state['percentage'],
                'seen' => $state['seen'],
                'duration' => $lesson->duration,
                'saveUrl' => Filament::getCurrentPanel()->route('help-api.progress.store'),
                'threshold' => LessonProgress::SEEN_THRESHOLD,
                'labels' => [
                    'count' => __('filament-help::help.lesson.count'),
                    'watched' => __('filament-help::help.lesson.watched'),
                ],
            ],
        ];
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getArticle()?->title ?? __('filament-help::help.article.title');
    }

    /**
     * The page draws its own title; the panel's header only shows the breadcrumbs.
     */
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /**
     * The panel's own breadcrumbs (Filament): Home > product > folders > article.
     *
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        $breadcrumbs = [];

        foreach ($this->getCrumbs() as $crumb) {
            if (filled($crumb['url']) && ! $crumb['external']) {
                $breadcrumbs[$crumb['url']] = $crumb['name'];
            } else {
                $breadcrumbs[] = $crumb['name'];
            }
        }

        return $breadcrumbs;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * The index tree of the source: the articles the user may see, by folder.
     */
    public function getTree(): Tree
    {
        $source = $this->plugin()->getSource();

        if (! $source instanceof InspectableSource) {
            return new Tree;
        }

        return Tree::make(
            $source->articles()->filter(fn (Article $article): bool => $source->canSee($article))->values(),
            $source->folders(),
        );
    }

    /**
     * What a tree node links to: the URL and whether it leaves the panel.
     *
     * @param  array<string, mixed>  $node
     * @return array{url: string, external: bool}
     */
    public function nodeLink(array $node): array
    {
        return $this->plugin()->articleLink($node['article']);
    }

    /**
     * Home > product > folders > article (a lesson: Home > product > Lessons > course > lesson). The
     * folders link to their own page or to the first page inside them.
     *
     * @return array<int, array{name: string, url: string, external: bool}>
     */
    public function getCrumbs(): array
    {
        $plugin = $this->plugin();
        $article = $this->getArticle();
        $crumbs = [
            ['name' => __('filament-help::help.article.home'), 'url' => Filament::getUrl(), 'external' => false],
            ['name' => $plugin->getProductName(), 'url' => '', 'external' => false],
        ];

        if ($article instanceof Lesson) {
            $crumbs[] = ['name' => __('filament-help::help.article.lessons'), 'url' => '', 'external' => false];

            if ($article->course !== null) {
                $crumbs[] = ['name' => $article->course['title'], 'url' => '', 'external' => false];
            }
        } else {
            $tree = $this->getTree();
            $folders = $tree->trail($article->path);

            foreach ($folders as $folder) {
                $entry = $tree->entry($folder);
                $link = $entry ? $this->nodeLink($entry) : ['url' => '', 'external' => false];
                $crumbs[] = ['name' => $folder['title'], ...$link];
            }

            if ($folders === [] && filled($article->modulo) && $article->modulo !== 'geral') {
                $crumbs[] = ['name' => $article->modulo, 'url' => '', 'external' => false];
            }
        }

        $crumbs[] = ['name' => $article->title, 'url' => '', 'external' => false];

        return $crumbs;
    }

    /**
     * The line under the title: "Updated on 21/07/2026 · Module · every role".
     */
    public function getMeta(): string
    {
        $article = $this->getArticle();
        $parts = [];

        if ($article->updated !== null) {
            $parts[] = __('filament-help::help.article.updated', ['date' => self::formatDate($article->updated)]);
        }

        if (filled($article->modulo)) {
            $parts[] = $article->modulo;
        }

        $parts[] = $article->funcoes !== [] ? implode(', ', $article->funcoes) : __('filament-help::help.article.all_roles');

        return implode(' · ', $parts);
    }

    public static function formatDate(string $date): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', substr($date, 0, 10))->format('d/m/Y');
        } catch (Throwable) {
            return $date;
        }
    }

    /**
     * The article before and after this one, in the order of the index (a lesson: of the course).
     *
     * @return array{previous: ?array{title: string, url: string, external: bool}, next: ?array{title: string, url: string, external: bool}}
     */
    public function getNeighbours(): array
    {
        $article = $this->getArticle();

        if ($article instanceof Lesson) {
            $items = $this->getLessonData()['items'];
            $position = array_search(true, array_column($items, 'current'), true);
            $at = fn (int $i): ?array => isset($items[$i]) ? ['title' => $items[$i]['title'], 'url' => $items[$i]['url'], 'external' => $items[$i]['external']] : null;

            return $position === false ? ['previous' => null, 'next' => null] : ['previous' => $at($position - 1), 'next' => $at($position + 1)];
        }

        $found = $this->getTree()->neighbours($article->path);
        $map = fn (?array $node): ?array => $node ? ['title' => $node['title'], ...$this->nodeLink($node)] : null;

        return ['previous' => $map($found['previous']), 'next' => $map($found['next'])];
    }

    /**
     * What the script of the page needs.
     *
     * @return array<string, mixed>
     */
    public function getDocConfig(): array
    {
        $panel = Filament::getCurrentPanel();
        $article = $this->getArticle();

        return [
            'path' => $article->path,
            'title' => $article->title,
            'voteUrl' => $panel->route('help-api.votes.store'),
            'markdownUrl' => $article->isPublic() ? $panel->route('help-api.markdown', ['path' => $article->path]) : null,
            'filename' => pathinfo($article->path, PATHINFO_FILENAME) ?: 'article',
            'labels' => __('filament-help::help.doc'),
        ];
    }

    /**
     * @return array{html: Htmlable, toc: array<int, array{id: string, text: string, level: int}>}
     */
    public function getRendered(): array
    {
        $plugin = $this->plugin();
        $source = $plugin->getSource();
        $article = $this->getArticle();
        $panel = Filament::getCurrentPanel();

        return Markdown::render(
            $article->body,
            $article->path,
            fn (string $path): ?string => $panel->route('help-api.asset', ['path' => $path]),
            function (string $path) use ($source, $plugin): ?string {
                $target = $source->article($path);

                return $target ? $plugin->articleLink($target)['url'] : null;
            },
        );
    }

    protected function plugin(): FilamentHelpPlugin
    {
        /** @var FilamentHelpPlugin */
        return Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
    }
}
