<?php

namespace Filament\Help\Support;

use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Panel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What the help root of a page needs: the articles for the Learning tab and a
 * JSON payload for the script (dots, tours, texts).
 */
class Payload
{
    /**
     * @return array<string, mixed>
     */
    public static function for(FilamentHelpPlugin $plugin, string $screen): array
    {
        $source = $plugin->getSource();
        $topics = $source->topicsFor($screen);
        $hotspots = $plugin->hasHelpMode() ? $source->hotspotsFor($screen) : [];
        $tours = $plugin->hasGuidedTour() ? $source->toursFor($screen) : collect();

        $panel = filament()->getCurrentPanel();
        $first = $topics->first();

        return [
            'screen' => $screen,
            'article' => $first instanceof Article ? $plugin->articleLink($first) : null,
            'learningCenterUrl' => $plugin->getLearningCenterUrl(),
            'communityUrl' => $plugin->getCommunityUrl(),
            'tours' => $tours->map(fn (Tour $tour): array => ['id' => $tour->path, 'title' => $tour->title])->values()->all(),
            'lessons' => self::lessonItems($plugin, self::lessonsFor($source, $screen, $topics)),
            'articles' => self::items($plugin, self::learning($source, $topics)),
            'config' => [
                'screen' => $screen,
                // The browser tags the topbar items with it ({product}.topbar.search...).
                'product' => $plugin->getProduct(),
                'fallbackLabel' => Str::headline(Str::afterLast($screen, '.')),
                'searchUrl' => $panel instanceof Panel ? $panel->route('help-api.search') : null,
                'hotspots' => self::hotspots($plugin, $source, $hotspots),
                'tours' => $tours->map(fn (Tour $tour): array => $tour->toArray())->values()->all(),
                'labels' => __('filament-help::help.js'),
            ],
        ];
    }

    /**
     * The same help for a client outside the panel (`FilamentHelpPlugin::api()`): no HTML around
     * it, the paths of the articles to open them in the client, and absolute links.
     *
     * @return array<string, mixed>
     */
    public static function forApi(FilamentHelpPlugin $plugin, string $screen): array
    {
        $source = $plugin->getSource();
        $topics = $source->topicsFor($screen);
        $hotspots = $plugin->hasHelpMode() ? $source->hotspotsFor($screen) : [];
        $tours = $plugin->hasGuidedTour() ? $source->toursFor($screen) : collect();
        $first = $topics->first();

        return [
            'screen' => $screen,
            'product' => $plugin->getProduct(),
            'productName' => $plugin->getProductName(),
            'fallbackLabel' => Str::headline(Str::afterLast($screen, '.')),
            'article' => $first instanceof Article ? ['path' => $first->path, 'title' => $first->title, ...$plugin->articleLink($first)] : null,
            'learningCenterUrl' => $plugin->getLearningCenterUrl(),
            'communityUrl' => $plugin->getCommunityUrl(),
            'hotspots' => (object) self::hotspots($plugin, $source, $hotspots),
            'tours' => $tours->map(fn (Tour $tour): array => $tour->toArray())->values()->all(),
            'lessons' => self::lessonItems($plugin, self::lessonsFor($source, $screen, $topics)),
            'articles' => self::items($plugin, self::learning($source, $topics)),
        ];
    }

    /**
     * @param  Collection<int, Article>  $articles
     * @return array<int, array{path: string, title: string, description: string, url: string, external: bool}>
     */
    public static function items(FilamentHelpPlugin $plugin, Collection $articles): array
    {
        return $articles->map(fn (Article $article): array => [
            'path' => $article->path,
            'title' => $article->title,
            'description' => $article->description,
            ...$plugin->articleLink($article),
        ])->values()->all();
    }

    /**
     * The articles of the screen and the others of the same module.
     *
     * @param  Collection<int, Article>  $topics
     * @return Collection<int, Article>
     */
    public static function learning(mixed $source, Collection $topics): Collection
    {
        $others = collect();

        if ($source instanceof InspectableSource) {
            $modules = $topics->pluck('module')->filter()->unique()->all();
            $paths = $topics->pluck('path')->all();

            if ($modules !== []) {
                $others = $source->articles()
                    ->filter(fn (Article $article): bool => in_array($article->module, $modules, true)
                        && ! in_array($article->path, $paths, true)
                        && $source->canSee($article));
            }

            // The articles for every screen (how to move around the app) close the list on
            // every screen, also where the screen has an article of its own.
            $taken = [...$paths, ...$others->pluck('path')->all()];
            $others = $others->concat($source->articles()
                ->filter(fn (Article $article): bool => in_array(Screens::EVERY, $article->screens, true)
                    && ! in_array($article->path, $taken, true)
                    && $source->canSee($article)));
        }

        return $topics->concat($others)->values();
    }

    /**
     * The lessons that name the screen, and those of the same module as the articles of the screen,
     * in course order.
     *
     * @param  Collection<int, Article>  $topics
     * @return Collection<int, Lesson>
     */
    public static function lessonsFor(mixed $source, string $screen, Collection $topics): Collection
    {
        if (! $source instanceof InspectableSource) {
            return collect();
        }

        $modules = $topics->pluck('module')->filter()->unique()->all();

        return $source->lessons()
            ->filter(fn (Lesson $lesson): bool => (in_array($screen, $lesson->screens, true) || ($lesson->module !== null && in_array($lesson->module, $modules, true)))
                && $source->canSee($lesson))
            ->values();
    }

    /**
     * @param  Collection<int, Lesson>  $lessons
     * @return array<int, array{path: string, title: string, description: string, url: string, external: bool, duration: ?string, seen: bool, percentage: int}>
     */
    public static function lessonItems(FilamentHelpPlugin $plugin, Collection $lessons): array
    {
        $progress = self::progress($lessons->pluck('path')->all());

        return $lessons->map(fn (Lesson $lesson): array => [
            'path' => $lesson->path,
            'title' => $lesson->title,
            'description' => $lesson->description,
            'duration' => $lesson->duration,
            'seen' => $progress[$lesson->path]['seen'] ?? false,
            'percentage' => $progress[$lesson->path]['percentage'] ?? 0,
            ...$plugin->articleLink($lesson),
        ])->values()->all();
    }

    /**
     * What the current user has watched. Empty until the migration has run.
     *
     * @param  array<int, string>  $paths
     * @return array<string, array{percentage: int, seen: bool}>
     */
    public static function progress(array $paths): array
    {
        if ($paths === [] || ! Schema::hasTable((new LessonProgress)->getTable())) {
            return [];
        }

        return LessonProgress::mapFor(HelpRequest::userId(), $paths);
    }

    /**
     * @param  array<string, string>  $texts
     * @return array<string, array{text: string, path: string|null, url: string|null, external: bool}>
     */
    public static function hotspots(FilamentHelpPlugin $plugin, mixed $source, array $texts): array
    {
        $hotspots = [];

        foreach ($texts as $tag => $text) {
            $article = $source instanceof InspectableSource ? $source->articleForHotspot($tag) : null;
            $link = $article ? $plugin->articleLink($article) : null;

            $hotspots[$tag] = ['text' => $text, 'path' => $article?->path, 'url' => $link['url'] ?? null, 'external' => $link['external'] ?? false];
        }

        return $hotspots;
    }
}
