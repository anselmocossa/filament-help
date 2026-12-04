<?php

namespace Filament\Help;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Help\Contracts\HelpSource;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\Http\Controllers\AssetController;
use Filament\Help\Http\Controllers\SearchController;
use Filament\Help\Pages\HelpArticle;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\Payload;
use Filament\Help\Support\Screens;
use Filament\Help\Support\Tagger;
use Filament\Pages\Page;
use Filament\Pages\SimplePage;
use Filament\Panel;
use Filament\Support\Facades\FilamentAsset;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

/**
 * Help inside the panel, from .md files: a ? button that opens a dark side panel
 * (help topics and learning), ? dots on fields, columns and actions, and guided tours.
 *
 *     ->plugin(
 *         FilamentHelpPlugin::make()
 *             ->product('store')
 *             ->source(LocalSource::make(base_path('docs/ajuda/store')))
 *     )
 */
class FilamentHelpPlugin implements Plugin
{
    public const ID = 'filament-help';

    protected ?string $product = null;

    protected ?string $panelId = null;

    protected ?HelpSource $source = null;

    protected string|Closure|null $articleUrl = null;

    protected ?Closure $visibleUsing = null;

    protected string|Closure|null $learningCenterUrl = null;

    protected string|Closure|null $communityUrl = null;

    protected bool $hasHelpMode = true;

    protected bool $hasGuidedTour = true;

    protected bool $hasManifest = true;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return static::ID;
    }

    /**
     * The first part of every screen and tag: `store` in `store.products.edit`.
     * Defaults to the id of the panel.
     */
    public function product(string $product): static
    {
        $this->product = $product;

        return $this;
    }

    public function getProduct(): string
    {
        return $this->product ?? $this->panelId ?? 'app';
    }

    public function source(HelpSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getSource(): HelpSource
    {
        $this->source ??= LocalSource::make(resource_path('help'));

        if ($this->visibleUsing !== null && $this->source instanceof InspectableSource) {
            $this->source->visibleUsing($this->visibleUsing);
        }

        return $this->source;
    }

    /**
     * Where an article opens. Optional: without it (or when it gives null) the article opens in the
     * plugin's own page inside the panel.
     *
     * A string is the base of an external help site: the article path without ".md" is added to it
     * ("https://help.example.com/store" + "clientes/registar-cliente.md" gives
     * "https://help.example.com/store/clientes/registar-cliente"). A Closure receives the Article
     * and returns the full URL, or null to keep that article inside the panel.
     *
     * @param  string|Closure(Article): ?string|null  $url
     */
    public function articleUrl(string|Closure|null $url): static
    {
        $this->articleUrl = $url;

        return $this;
    }

    /**
     * Who may see an article. Without it only `acesso: publico` articles show.
     *
     * @param  Closure(Article, mixed): bool | null  $callback
     */
    public function visibleUsing(?Closure $callback): static
    {
        $this->visibleUsing = $callback;

        return $this;
    }

    /**
     * The "Learning center" button of the Learning tab. Null hides it.
     */
    public function learningCenterUrl(string|Closure|null $url): static
    {
        $this->learningCenterUrl = $url;

        return $this;
    }

    public function getLearningCenterUrl(): ?string
    {
        $url = value($this->learningCenterUrl);

        return filled($url) ? (string) $url : null;
    }

    /**
     * The "Community" button of the Learning tab. Null hides it.
     */
    public function communityUrl(string|Closure|null $url): static
    {
        $this->communityUrl = $url;

        return $this;
    }

    public function getCommunityUrl(): ?string
    {
        $url = value($this->communityUrl);

        return filled($url) ? (string) $url : null;
    }

    /**
     * The ? dots on fields, columns and actions, shown while the panel is open.
     */
    public function helpMode(bool $condition = true): static
    {
        $this->hasHelpMode = $condition;

        return $this;
    }

    public function hasHelpMode(): bool
    {
        return $this->hasHelpMode;
    }

    public function guidedTour(bool $condition = true): static
    {
        $this->hasGuidedTour = $condition;

        return $this;
    }

    public function hasGuidedTour(): bool
    {
        return $this->hasGuidedTour;
    }

    /**
     * Record the tags the panel draws, for help:check and help:manifest.
     */
    public function manifest(bool $condition = true): static
    {
        $this->hasManifest = $condition;

        return $this;
    }

    public function hasManifest(): bool
    {
        return $this->hasManifest;
    }

    /**
     * The URL of an article, and whether it leaves the panel.
     *
     * @return array{url: string, external: bool}
     */
    public function articleLink(Article $article): array
    {
        $custom = match (true) {
            $this->articleUrl instanceof Closure => ($this->articleUrl)($article),
            is_string($this->articleUrl) && filled($this->articleUrl) => rtrim($this->articleUrl, '/').'/'.ltrim(preg_replace('/\.md$/', '', $article->path), '/'),
            default => null,
        };

        if (filled($custom)) {
            return ['url' => $custom, 'external' => true];
        }

        return [
            'url' => HelpArticle::getUrl(['path' => $article->path], panel: $this->panelId),
            'external' => false,
        ];
    }

    public function getPanelId(): ?string
    {
        return $this->panelId;
    }

    public function register(Panel $panel): void
    {
        $this->panelId = $panel->getId();

        $panel->pages([HelpArticle::class]);

        $panel->authenticatedRoutes(function (Panel $panel): void {
            Route::get('help-api/search', SearchController::class)->name('help-api.search');
            Route::get('help-api/asset/{path}', AssetController::class)->where('path', '.+')->name('help-api.asset');
        });

        $panel->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => $this->renderHead());
        $panel->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): HtmlString => $this->renderButton());
        $panel->renderHook(PanelsRenderHook::BODY_END, fn (): HtmlString => $this->renderRoot());
    }

    public function boot(Panel $panel): void
    {
        Tagger::install();
    }

    protected function renderHead(): HtmlString
    {
        $css = FilamentAsset::getStyleHref('filament-help', FilamentHelpServiceProvider::PACKAGE);
        $js = FilamentAsset::getScriptSrc('filament-help', FilamentHelpServiceProvider::PACKAGE);

        return new HtmlString(
            '<link rel="stylesheet" href="'.e($css).'" data-navigate-track />'
            .'<script src="'.e($js).'" data-navigate-track defer></script>'
        );
    }

    protected function renderButton(): HtmlString
    {
        // Not tied to the screen: the topbar is a Livewire component and can
        // render again on a request that has no page route.
        if (! Filament::auth()->check()) {
            return new HtmlString('');
        }

        return new HtmlString(view('filament-help::button')->render());
    }

    protected function renderRoot(): HtmlString
    {
        $screen = $this->currentScreen();

        if ($screen === null) {
            return new HtmlString('');
        }

        return new HtmlString(view('filament-help::root', Payload::for($this, $screen))->render());
    }

    /**
     * The screen of the page being rendered, from its route. Null on pages
     * with no screen to speak of: the login, simple pages, a guest.
     */
    public function currentScreen(): ?string
    {
        $panel = Filament::getCurrentPanel();

        if ($panel === null || ! Filament::auth()->check()) {
            return null;
        }

        // A full-page Livewire component: `uses` is `Page@__invoke`.
        $route = request()->route();
        $uses = $route?->getAction('controller') ?? $route?->getAction('uses');
        $uses = is_string($uses) ? strstr($uses, '@', true) ?: $uses : null;

        if (! is_string($uses) || ! is_subclass_of($uses, Page::class) || is_subclass_of($uses, SimplePage::class)) {
            return null;
        }

        return Screens::forPage($uses, $this->getProduct());
    }
}
