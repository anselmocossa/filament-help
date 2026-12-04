<?php

namespace Filament\Help\Support;

use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Filament\Panel;
use Illuminate\Support\Collection;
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
            'articles' => self::items($plugin, self::learning($source, $topics)),
            'config' => [
                'screen' => $screen,
                'fallbackLabel' => Str::headline(Str::afterLast($screen, '.')),
                'searchUrl' => $panel instanceof Panel ? $panel->route('help-api.search') : null,
                'hotspots' => self::hotspots($plugin, $source, $hotspots),
                'tours' => $tours->map(fn (Tour $tour): array => $tour->toArray())->values()->all(),
                'labels' => __('filament-help::help.js'),
            ],
        ];
    }

    /**
     * @param  Collection<int, Article>  $articles
     * @return array<int, array{title: string, description: string, url: string, external: bool}>
     */
    public static function items(FilamentHelpPlugin $plugin, Collection $articles): array
    {
        return $articles->map(fn (Article $article): array => [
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
            $modules = $topics->pluck('modulo')->filter()->unique()->all();
            $paths = $topics->pluck('path')->all();

            if ($modules !== []) {
                $others = $source->articles()
                    ->filter(fn (Article $article): bool => in_array($article->modulo, $modules, true)
                        && ! in_array($article->path, $paths, true)
                        && $source->canSee($article));
            }
        }

        return $topics->concat($others)->values();
    }

    /**
     * @param  array<string, string>  $texts
     * @return array<string, array{text: string, url: string|null, external: bool}>
     */
    protected static function hotspots(FilamentHelpPlugin $plugin, mixed $source, array $texts): array
    {
        $hotspots = [];

        foreach ($texts as $tag => $text) {
            $article = $source instanceof InspectableSource ? $source->articleForHotspot($tag) : null;
            $link = $article ? $plugin->articleLink($article) : null;

            $hotspots[$tag] = ['text' => $text, 'url' => $link['url'] ?? null, 'external' => $link['external'] ?? false];
        }

        return $hotspots;
    }
}
