<?php

namespace Filament\Help;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Help\Contracts\HelpSource;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\Http\Controllers\AssetController;
use Filament\Help\Http\Controllers\MarkdownController;
use Filament\Help\Http\Controllers\ProgressController;
use Filament\Help\Http\Controllers\RecordLoginController;
use Filament\Help\Http\Controllers\SearchController;
use Filament\Help\Http\Controllers\VideoController;
use Filament\Help\Http\Controllers\VoteController;
use Filament\Help\Pages\HelpArticle;
use Filament\Help\Sources\LocalSource;
use Filament\Help\Support\Article;
use Filament\Help\Support\HelpRequest;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Payload;
use Filament\Help\Support\Screens;
use Filament\Help\Support\Tagger;
use Filament\Pages\Page;
use Filament\Pages\SimplePage;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentColor;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Help inside the panel, from .md files: a ? button that opens a dark side panel
 * (help topics and learning), ? dots on fields, columns and actions, and guided tours.
 *
 *     ->plugin(
 *         FilamentHelpPlugin::make()
 *             ->product('store')
 *             ->source(LocalSource::make(base_path('docs/help')))
 *     )
 */
class FilamentHelpPlugin implements Plugin
{
    public const ID = 'filament-help';

    protected ?string $product = null;

    protected ?string $panelId = null;

    protected ?HelpSource $source = null;

    protected ?string $productName = null;

    protected string|Closure|null $articleUrl = null;

    protected string $videoDisk = 'lessons';

    protected string|Closure|null $videoUrl = null;

    protected ?Closure $visibleUsing = null;

    protected string|Closure|null $learningCenterUrl = null;

    protected string|Closure|null $communityUrl = null;

    protected bool $hasHelpMode = true;

    protected bool $hasGuidedTour = true;

    protected bool $hasManifest = true;

    protected string|Closure|null $syncUrl = null;

    protected string|Closure|null $syncToken = null;

    protected ?string $apiPrefix = null;

    protected ?HelpSource $apiSource = null;

    protected ?string $apiProductName = null;

    protected string|Closure|null $apiSyncUrl = null;

    protected string|Closure|null $apiSyncToken = null;

    /** @var array<int, string> */
    protected array $apiMiddleware = [];

    /** @var string|array<int, string>|null */
    protected string|array|null $color = null;

    /** @var string|array<int, string>|null */
    protected string|array|null $hotspotColor = null;

    /** @var string|array<int, string>|null */
    protected string|array|null $panelColor = null;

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

    /**
     * The name of the product in the breadcrumb of the article page ("Home > Store > ..."). Defaults to the
     * product slug written as a title.
     */
    public function productName(?string $name): static
    {
        $this->productName = $name;

        return $this;
    }

    public function getProductName(): string
    {
        if ($this->apiProductName !== null && $this->apiSource !== null && HelpRequest::isApi()) {
            return $this->apiProductName;
        }

        return $this->productName ?? Str::headline($this->getProduct());
    }

    public function source(HelpSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    /**
     * The help of this panel. A request of the API reads the API's own source, when it has one
     * (`apiSource()`).
     */
    public function getSource(): HelpSource
    {
        if ($this->apiSource !== null && HelpRequest::isApi()) {
            return $this->visible($this->apiSource);
        }

        $this->source ??= LocalSource::make(resource_path('help'));

        return $this->visible($this->source);
    }

    protected function visible(HelpSource $source): HelpSource
    {
        if ($this->visibleUsing !== null && $source instanceof InspectableSource) {
            $source->visibleUsing($this->visibleUsing);
        }

        return $source;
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
     * Where `help:sync` downloads the help of this panel from: a zip of the `.md` files and their images,
     * unpacked into the folder of the LocalSource. The token, when given, goes as a Bearer header.
     */
    public function syncFrom(string|Closure|null $url, string|Closure|null $token = null): static
    {
        $this->syncUrl = $url;
        $this->syncToken = $token;

        return $this;
    }

    public function getSyncUrl(): ?string
    {
        $url = $this->syncUrl instanceof Closure ? ($this->syncUrl)() : $this->syncUrl;

        return filled($url) ? (string) $url : null;
    }

    public function getSyncToken(): ?string
    {
        $token = $this->syncToken instanceof Closure ? ($this->syncToken)() : $this->syncToken;

        return filled($token) ? (string) $token : null;
    }

    /**
     * The help as JSON, for a client that is not a page of the panel (a desktop or mobile app):
     * the help of a screen, the articles and lessons, search, progress and votes. The routes are
     * `{prefix}/context`, `{prefix}/article/{path}` and the others, named `filament-help.api.{panel}.*`;
     * the middleware must authenticate the person (a Sanctum token, for example). The images and
     * videos go on signed URLs of the same prefix, because an `<img>` or a `<video>` sends no token.
     *
     * @param  array<int, string>  $middleware
     */
    public function api(string $prefix = 'api/help', array $middleware = ['api', 'auth:sanctum']): static
    {
        $this->apiPrefix = trim($prefix, '/');
        $this->apiMiddleware = $middleware;

        return $this;
    }

    /**
     * The help the API serves, when it is not the panel's: a desktop or mobile app whose screens are
     * not the panel's reads articles of its own, with its own tree, search and product name. Without it
     * the API serves the panel's source.
     */
    public function apiSource(?HelpSource $source, ?string $productName = null): static
    {
        $this->apiSource = $source;
        $this->apiProductName = $productName;

        return $this;
    }

    public function getApiSource(): ?HelpSource
    {
        return $this->apiSource === null ? null : $this->visible($this->apiSource);
    }

    /**
     * Where `help:sync` downloads the help of the API source from, like `syncFrom()` for the panel.
     */
    public function apiSyncFrom(string|Closure|null $url, string|Closure|null $token = null): static
    {
        $this->apiSyncUrl = $url;
        $this->apiSyncToken = $token;

        return $this;
    }

    public function getApiSyncUrl(): ?string
    {
        $url = $this->apiSyncUrl instanceof Closure ? ($this->apiSyncUrl)() : $this->apiSyncUrl;

        return filled($url) ? (string) $url : null;
    }

    public function getApiSyncToken(): ?string
    {
        $token = $this->apiSyncToken instanceof Closure ? ($this->apiSyncToken)() : $this->apiSyncToken;

        return filled($token) ? (string) $token : null;
    }

    public function hasApi(): bool
    {
        return filled($this->apiPrefix);
    }

    public function getApiPrefix(): ?string
    {
        return $this->apiPrefix;
    }

    /**
     * @return array<int, string>
     */
    public function getApiMiddleware(): array
    {
        return $this->apiMiddleware;
    }

    public function apiRouteName(string $name): string
    {
        return "filament-help.api.{$this->panelId}.{$name}";
    }

    /**
     * The filesystem disk with the lesson videos: the `video` of a lesson is a path on it.
     */
    public function videoDisk(string $disk = 'lessons'): static
    {
        $this->videoDisk = $disk;

        return $this;
    }

    public function getVideoDisk(): string
    {
        return $this->videoDisk;
    }

    /**
     * Where a lesson video is played from. Optional: without it the plugin serves the file from the
     * video disk on a temporary signed route of the panel.
     *
     * A string is a base URL (a CDN): the `video` path of the lesson is added to it. A Closure
     * receives the Lesson and returns the full URL, or null to use the signed route.
     *
     * @param  string|Closure(Lesson): ?string|null  $url
     */
    public function videoUrl(string|Closure|null $url): static
    {
        $this->videoUrl = $url;

        return $this;
    }

    /**
     * The URL the player of a lesson loads the video from.
     */
    public function videoLink(Lesson $lesson): ?string
    {
        if ($lesson->video === null) {
            return null;
        }

        $custom = match (true) {
            $this->videoUrl instanceof Closure => ($this->videoUrl)($lesson),
            is_string($this->videoUrl) && filled($this->videoUrl) => rtrim($this->videoUrl, '/').'/'.implode('/', array_map('rawurlencode', explode('/', $lesson->video))),
            default => null,
        };

        if (filled($custom)) {
            return (string) $custom;
        }

        return $this->signedVideoRoute(['path' => $lesson->path]);
    }

    public function posterLink(Lesson $lesson): ?string
    {
        $poster = $lesson->posterPath();

        if ($poster === null || ! Storage::disk($this->getVideoDisk())->exists($poster)) {
            return null;
        }

        return $this->signedVideoRoute(['path' => $lesson->path, 'poster' => 1]);
    }

    /**
     * The video route signed for an hour: relative in the panel, absolute for a client of the API.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function signedVideoRoute(array $parameters): string
    {
        $api = HelpRequest::isApi();

        return URL::temporarySignedRoute(
            $api ? $this->apiRouteName('video') : 'filament.'.$this->panelId.'.help-api.video',
            now()->addHour(),
            $parameters,
            absolute: $api,
        );
    }

    /**
     * Who may see an article. Without it only `access: public` articles show.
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
     * The colour of the help: buttons, the selected topic, the callout header, the tour and the
     * badges. Defaults to "success". Takes the name of a panel colour ("primary", "info"), a Filament
     * palette (Color::Blue), the name of one ("blue") or a CSS colour ("#0f766e", "rgb(...)").
     *
     * @param  string|array<int, string>|null  $color
     */
    public function color(string|array|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /**
     * The colour of the ? dots on fields, columns and actions. Defaults to color().
     *
     * @param  string|array<int, string>|null  $color
     */
    public function hotspotColor(string|array|null $color): static
    {
        $this->hotspotColor = $color;

        return $this;
    }

    /**
     * The background of the dark help panel and of the callout (shades 700 to 950 of the colour).
     * Defaults to "gray".
     *
     * @param  string|array<int, string>|null  $color
     */
    public function panelColor(string|array|null $color): static
    {
        $this->panelColor = $color;

        return $this;
    }

    /**
     * The CSS variables of the colours set on the plugin: only those that were changed.
     *
     * @return array<string, string>
     */
    public function getColorVariables(): array
    {
        $all = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
        $variables = [];

        foreach ([
            'accent' => [$this->color, $all],
            'dot' => [$this->hotspotColor, $all],
            'panel' => [$this->panelColor, [700, 800, 900, 950]],
        ] as $set => [$color, $shades]) {
            if (blank($color)) {
                continue;
            }

            foreach ($this->shades($color, $shades) as $shade => $value) {
                $variables["--fh-{$set}-{$shade}"] = $value;
            }
        }

        return $variables;
    }

    /**
     * @param  string|array<int, string>  $color
     * @param  array<int, int>  $shades
     * @return array<int, string>
     */
    protected function shades(string|array $color, array $shades): array
    {
        if (is_string($color) && FilamentColor::getColor($color) !== null) {
            return collect($shades)->mapWithKeys(fn (int $shade): array => [$shade => "var(--{$color}-{$shade})"])->all();
        }

        if (is_string($color) && preg_match('/^[a-z]+$/i', $color) && defined(Color::class.'::'.Str::ucfirst($color))) {
            $color = constant(Color::class.'::'.Str::ucfirst($color));
        }

        if (is_string($color)) {
            $color = Color::generatePalette($color);
        }

        return collect($shades)->mapWithKeys(function (int $shade) use ($color): array {
            $value = (string) ($color[$shade] ?? throw new InvalidArgumentException("The colour has no shade {$shade}."));

            if (preg_match('/[;{}<>]/', $value)) {
                throw new InvalidArgumentException('Invalid colour value.');
            }

            return [$shade => $value];
        })->all();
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
            // A client of the API is not on the panel: a relative URL would mean nothing there.
            return ['url' => HelpRequest::isApi() ? url($custom) : $custom, 'external' => true];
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
            Route::get('help-api/video/{path}', VideoController::class)->where('path', '.+')->middleware('signed:relative')->name('help-api.video');
            Route::get('help-api/progress', [ProgressController::class, 'show'])->name('help-api.progress');
            Route::post('help-api/progress', [ProgressController::class, 'store'])->name('help-api.progress.store');
            Route::post('help-api/votes', [VoteController::class, 'store'])->middleware('throttle:30,1')->name('help-api.votes.store');
            Route::get('help-api/markdown/{path}', MarkdownController::class)->where('path', '.+')->name('help-api.markdown');
        });

        // help:record signs its browser in here (signed, one use, never in production).
        $panel->routes(function (Panel $panel): void {
            Route::get('help-api/record-login/{user}', RecordLoginController::class)->name('help-api.record-login');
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

        $variables = collect($this->getColorVariables())
            ->map(fn (string $value, string $name): string => "{$name}: {$value};")
            ->implode(' ');

        return new HtmlString(
            '<link rel="stylesheet" href="'.e($css).'" data-navigate-track />'
            .'<script src="'.e($js).'" data-navigate-track defer></script>'
            .(filled($variables) ? '<style data-filament-help-colors>:root { '.$variables.' }</style>' : '')
        );
    }

    protected function renderButton(): HtmlString
    {
        // Not tied to the screen: the topbar is a Livewire component and can
        // render again on a request that has no page route.
        if (! Filament::auth()->check()) {
            return new HtmlString('');
        }

        return new HtmlString(view('filament-help::button', ['tag' => $this->getProduct().'.topbar.help'])->render());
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
