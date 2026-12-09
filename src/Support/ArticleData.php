<?php

namespace Filament\Help\Support;

use Filament\Help\Contracts\HelpSource;
use Filament\Help\Contracts\InspectableSource;
use Filament\Help\FilamentHelpPlugin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What the page of an article (and of a lesson) shows besides the text: the index, the line under
 * the title and the course of a lesson. The page of the panel and the API read it from here.
 */
class ArticleData
{
    /**
     * The index tree of the source: the articles the user may see, by folder.
     */
    public static function tree(HelpSource $source): Tree
    {
        if (! $source instanceof InspectableSource) {
            return new Tree;
        }

        return Tree::make(
            $source->articles()->filter(fn (Article $article): bool => $source->canSee($article))->values(),
            $source->folders(),
        );
    }

    /**
     * The line under the title: "Updated on 21/07/2026 · Module · every role".
     */
    public static function meta(Article $article, ?HelpSource $source = null): string
    {
        $parts = [];

        if ($article->updated !== null) {
            $parts[] = __('filament-help::help.article.updated', ['date' => self::formatDate($article->updated)]);
        }

        if (filled($article->module)) {
            $parts[] = self::moduleName($article, $source);
        }

        $parts[] = $article->roles !== [] ? implode(', ', $article->roles) : __('filament-help::help.article.all_roles');

        return implode(' · ', $parts);
    }

    /**
     * A module written as the name of its folder ("restauracao") shows the title of that folder's
     * `meta.json` ("Restauração"); any other module shows as written.
     */
    public static function moduleName(Article $article, ?HelpSource $source = null): string
    {
        $module = (string) $article->module;

        if (! $source instanceof InspectableSource) {
            return $module;
        }

        $folders = $source->folders();

        for ($folder = dirname($article->path); $folder !== '.' && $folder !== ''; $folder = dirname($folder)) {
            if (basename($folder) === $module && filled($folders[$folder]['title'] ?? null)) {
                return (string) $folders[$folder]['title'];
            }
        }

        return $module;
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
     * The course of a lesson in order (only the lessons the user may see), what the user has
     * watched of each, the state of this lesson and the next one.
     *
     * @return array{lessons: Collection<int, Lesson>, progress: array<string, array{percentage: int, seen: bool}>, state: array{percentage: int, seen: bool}, next: ?Lesson}
     */
    public static function course(FilamentHelpPlugin $plugin, Lesson $lesson): array
    {
        $source = $plugin->getSource();

        $lessons = collect($lesson->course['lessons'] ?? [])
            ->map(fn (array $item): ?Lesson => $source instanceof InspectableSource ? $source->lesson($item['path']) : null)
            ->filter()
            ->values();

        $progress = Payload::progress($lessons->pluck('path')->push($lesson->path)->unique()->values()->all());
        $position = $lessons->search(fn (Lesson $item): bool => $item->path === $lesson->path);

        return [
            'lessons' => $lessons,
            'progress' => $progress,
            'state' => $progress[$lesson->path] ?? ['percentage' => 0, 'seen' => false],
            'next' => $position === false ? null : $lessons->get($position + 1),
        ];
    }

    /**
     * Tree nodes without the Article objects in them, for JSON.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<int, array<string, mixed>>
     */
    public static function plainNodes(array $nodes): array
    {
        return array_map(function (array $node): array {
            if ($node['type'] !== 'folder') {
                return array_intersect_key($node, array_flip(['type', 'title', 'path']));
            }

            return [
                'type' => 'folder',
                'title' => $node['title'],
                'path' => $node['path'],
                'index' => $node['index'] === null ? null : array_intersect_key($node['index'], array_flip(['type', 'title', 'path'])),
                'children' => self::plainNodes($node['children']),
            ];
        }, $nodes);
    }
}
