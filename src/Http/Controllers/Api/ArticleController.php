<?php

namespace Filament\Help\Http\Controllers\Api;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Models\LessonProgress;
use Filament\Help\Support\Article;
use Filament\Help\Support\ArticleData;
use Filament\Help\Support\Lesson;
use Filament\Help\Support\Markdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * An article (or a lesson) for a client outside the panel: the HTML of the text, the index, the
 * article before and after, and for a lesson the video and the course. Links to other articles come
 * as `help:{path}`, for the client to open them itself; images on signed URLs.
 */
class ArticleController
{
    public function __invoke(string $path): JsonResponse
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $source = $plugin->getSource();
        $article = $source->article($path);

        abort_if($article === null, 404);

        $lesson = $article instanceof Lesson ? $article : null;
        $rendered = Markdown::render(
            $article->body,
            $article->path,
            fn (string $asset): string => URL::temporarySignedRoute($plugin->apiRouteName('asset'), now()->addHour(), ['path' => $asset]),
            fn (string $target): ?string => ($found = $source->article($target)) ? 'help:'.$found->path : null,
        );

        $course = $lesson ? ArticleData::course($plugin, $lesson) : null;
        $tree = ArticleData::tree($source);
        $neighbours = $lesson ? $this->courseNeighbours($course['lessons'], $lesson) : $tree->neighbours($article->path);
        $plain = fn (?array $node): ?array => $node === null ? null : ['path' => $node['path'], 'title' => $node['title']];

        return response()->json([
            'path' => $article->path,
            'title' => $article->title,
            'description' => $article->description,
            'module' => $article->module,
            'notice' => $article->notice,
            'public' => $article->isPublic(),
            'meta' => ArticleData::meta($article, $source),
            'productName' => $plugin->getProductName(),
            ...$plugin->articleLink($article),
            'markdownUrl' => $article->isPublic() ? route($plugin->apiRouteName('markdown'), ['path' => $article->path]) : null,
            'html' => (string) $rendered['html'],
            'toc' => $rendered['toc'],
            'tree' => $lesson ? [] : ArticleData::plainNodes($tree->branch($article->path)),
            'previous' => $plain($neighbours['previous']),
            'next' => $plain($neighbours['next']),
            'lesson' => $lesson ? $this->lesson($plugin, $lesson, $course) : null,
        ]);
    }

    /**
     * @param  array{lessons: Collection<int, Lesson>, progress: array<string, array{percentage: int, seen: bool}>, state: array{percentage: int, seen: bool}, next: ?Lesson}  $course
     * @return array<string, mixed>
     */
    protected function lesson(FilamentHelpPlugin $plugin, Lesson $lesson, array $course): array
    {
        $items = $course['lessons']->map(fn (Lesson $item): array => [
            'path' => $item->path,
            'title' => $item->title,
            'duration' => $item->duration,
            'current' => $item->path === $lesson->path,
            'seen' => $course['progress'][$item->path]['seen'] ?? false,
        ])->all();

        return [
            'video' => $plugin->videoLink($lesson),
            'poster' => $plugin->posterLink($lesson),
            'duration' => $lesson->duration,
            'state' => $course['state'],
            'course' => $lesson->course === null ? null : ['title' => $lesson->course['title']],
            'items' => $items,
            'seenCount' => count(array_filter($items, fn (array $item): bool => $item['seen'])),
            'next' => $course['next'] ? ['path' => $course['next']->path, 'title' => $course['next']->title] : null,
            'threshold' => LessonProgress::SEEN_THRESHOLD,
        ];
    }

    /**
     * @param  Collection<int, Lesson>  $lessons
     * @return array{previous: ?array{path: string, title: string}, next: ?array{path: string, title: string}}
     */
    protected function courseNeighbours($lessons, Article $lesson): array
    {
        $position = $lessons->search(fn (Lesson $item): bool => $item->path === $lesson->path);
        $at = fn (int $i): ?array => ($item = $lessons->get($i)) ? ['path' => $item->path, 'title' => $item->title] : null;

        return $position === false
            ? ['previous' => null, 'next' => null]
            : ['previous' => $position > 0 ? $at($position - 1) : null, 'next' => $at($position + 1)];
    }
}
