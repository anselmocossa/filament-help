<?php

namespace Filament\Help\Pages;

use Filament\Facades\Filament;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\Article;
use Filament\Help\Support\Markdown;
use Filament\Pages\Page;
use Filament\Panel;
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
        return $this->plugin()->getSource()->article($this->path);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getArticle()?->title ?? __('filament-help::help.article.title');
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $article = $this->getArticle();

        return array_filter([
            Filament::getUrl() => __('filament-help::help.article.help'),
            '' => $article?->modulo,
        ]);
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

    /**
     * @return array<int, Article>
     */
    public function getRelated(): array
    {
        $article = $this->getArticle();
        $source = $this->plugin()->getSource();

        if ($article === null || $article->modulo === null || ! $source instanceof InspectableSource) {
            return [];
        }

        return $source->articles()
            ->filter(fn (Article $other): bool => $other->modulo === $article->modulo
                && $other->path !== $article->path
                && $source->canSee($other))
            ->values()
            ->all();
    }

    public function linkTo(Article $article): string
    {
        return $this->plugin()->articleLink($article)['url'];
    }

    protected function plugin(): FilamentHelpPlugin
    {
        /** @var FilamentHelpPlugin */
        return Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
    }
}
