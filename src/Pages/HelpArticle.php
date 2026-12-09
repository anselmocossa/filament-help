<?php

namespace Filament\Help\Pages;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Support\Article;
use Filament\Help\Support\ArticleData;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Markdown;
use Filament\Help\Support\Tree;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Route;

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
        // Tools that build the page without a route (Shield deriving permissions) have no path.
        if ($this->path === '') {
            return null;
        }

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
        $course = ArticleData::course($plugin, $lesson);
        $progress = $course['progress'];
        $state = $course['state'];
        $next = $course['next'];

        $items = $course['lessons']->map(fn (Lesson $item): array => [
            'path' => $item->path,
            'title' => $item->title,
            'duration' => $item->duration,
            'current' => $item->path === $lesson->path,
            'seen' => $progress[$item->path]['seen'] ?? false,
            ...$plugin->articleLink($item),
        ])->all();

        return [
            'video' => $plugin->videoLink($lesson),
            'poster' => $plugin->posterLink($lesson),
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
     * The page draws its own title and has no panel header: no heading, no breadcrumbs.
     */
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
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
        return ArticleData::tree($this->plugin()->getSource());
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
     * The line under the title: "Updated on 21/07/2026 · Module · every role".
     */
    public function getMeta(): string
    {
        return ArticleData::meta($this->getArticle(), $this->plugin()->getSource());
    }

    public static function formatDate(string $date): string
    {
        return ArticleData::formatDate($date);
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
        $panel = Filament::getCurrentPanel();

        // Outside a request of the panel (a console command, Shield) there may be no current
        // panel, or another one: use the first panel that registers the plugin.
        if (! $panel?->hasPlugin(FilamentHelpPlugin::ID)) {
            $panel = collect(Filament::getPanels())->first(fn (Panel $p): bool => $p->hasPlugin(FilamentHelpPlugin::ID));
        }

        /** @var FilamentHelpPlugin */
        return $panel->getPlugin(FilamentHelpPlugin::ID);
    }
}
