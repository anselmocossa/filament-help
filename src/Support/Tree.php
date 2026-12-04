<?php

namespace Filament\Help\Support;

use Illuminate\Support\Collection;

/**
 * The index tree of the article page ("Índice"), from the folder structure of the source and the
 * `meta.json` of each folder (`title` names it, `pages` orders it: `...` is the rest and
 * `---Title---` a separator). The rules are the ones of the TED Help centre.
 *
 * A node is `['type' => 'page', 'title', 'path', 'article']`, `['type' => 'folder', 'title', 'path',
 * 'children', 'index' => ?page node]` or `['type' => 'separator', 'title']`.
 */
class Tree
{
    /**
     * @param  array<int, array<string, mixed>>  $nodes
     */
    public function __construct(public readonly array $nodes = []) {}

    /**
     * @param  Collection<int, Article>  $articles  the articles the user may see
     * @param  array<string, array{title: ?string, pages: ?array<int, string>}>  $folders
     */
    public static function make(Collection $articles, array $folders = []): static
    {
        $byPath = $articles->keyBy('path')->all();

        return new static(self::children($byPath, $folders, '', true));
    }

    /**
     * @param  array<string, Article>  $articles  path => article
     * @param  array<string, array{title: ?string, pages: ?array<int, string>}>  $folders
     * @return array<int, array<string, mixed>>
     */
    protected static function children(array $articles, array $folders, string $directory, bool $root = false): array
    {
        $prefix = $directory === '' ? '' : $directory.'/';
        $pages = [];
        $subfolders = [];

        foreach ($articles as $path => $article) {
            if (! str_starts_with($path, $prefix)) {
                continue;
            }

            $rest = substr($path, strlen($prefix));

            if (str_contains($rest, '/')) {
                $subfolders[explode('/', $rest)[0]] = true;
            } else {
                $pages[preg_replace('/\.md$/i', '', $rest)] = $article;
            }
        }

        $list = $folders[$directory]['pages'] ?? null;
        $nodes = [];
        $used = [];

        $make = function (string $name) use (&$nodes, &$used, $pages, $subfolders, $articles, $folders, $prefix): void {
            if (isset($used[$name])) {
                return;
            }

            if (isset($pages[$name])) {
                $used[$name] = true;
                $nodes[] = self::pageNode($pages[$name]);
            } elseif (isset($subfolders[$name])) {
                $used[$name] = true;
                $nodes[] = self::folderNode($articles, $folders, $prefix.$name, $name);
            }
        };

        $names = array_values(array_unique([...array_keys($pages), ...array_keys($subfolders)]));

        if ($list === null) {
            sort($names);

            foreach ($names as $name) {
                if ($name === 'index' && ! $root) {
                    continue;
                }

                $make((string) $name);
            }

            return $nodes;
        }

        foreach ($list as $item) {
            if ($item === '...') {
                $rest = array_diff($names, array_keys($used), ['index']);
                sort($rest);

                foreach ($rest as $name) {
                    $make((string) $name);
                }
            } elseif (preg_match('/^---(.+)---$/', $item, $matches)) {
                $nodes[] = ['type' => 'separator', 'title' => trim($matches[1])];
            } else {
                $make((string) preg_replace('/\.md$/i', '', $item));
            }
        }

        return $nodes;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function pageNode(Article $article): array
    {
        return ['type' => 'page', 'title' => $article->title, 'path' => $article->path, 'article' => $article];
    }

    /**
     * @param  array<string, Article>  $articles
     * @param  array<string, array{title: ?string, pages: ?array<int, string>}>  $folders
     * @return array<string, mixed>
     */
    protected static function folderNode(array $articles, array $folders, string $directory, string $name): array
    {
        $list = $folders[$directory]['pages'] ?? null;
        $index = $articles["{$directory}/index.md"] ?? null;

        $node = [
            'type' => 'folder',
            'title' => $folders[$directory]['title'] ?? $index?->title ?? ucfirst(str_replace('-', ' ', $name)),
            'path' => $directory,
            'children' => self::children($articles, $folders, $directory),
            'index' => null,
        ];

        // With an index.md (not listed in `pages`) the folder opens that page.
        if ($index !== null && ($list === null || ! in_array('index', $list, true))) {
            $node['index'] = self::pageNode($index);
        }

        return $node;
    }

    public function isEmpty(): bool
    {
        return $this->nodes === [];
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public static function contains(array $node, string $path): bool
    {
        return match ($node['type']) {
            'page' => $node['path'] === $path,
            'folder' => ($node['index']['path'] ?? null) === $path
                || collect($node['children'])->contains(fn (array $child): bool => self::contains($child, $path)),
            default => false,
        };
    }

    /**
     * The part of the index to show: only the top folder the article is in, open; for a loose
     * page, only the loose pages. Nothing for a path that is not in the tree.
     *
     * @return array<int, array<string, mixed>>
     */
    public function branch(string $path): array
    {
        $branch = collect($this->nodes)->first(fn (array $node): bool => $node['type'] === 'folder' && self::contains($node, $path));
        $loose = array_values(array_filter($this->nodes, fn (array $node): bool => $node['type'] === 'page'));

        if ($branch !== null) {
            return [$branch];
        }

        return collect($loose)->contains(fn (array $node): bool => $node['path'] === $path) ? $loose : [];
    }

    /**
     * The folders from the top down to the article, without the folder that is the article itself
     * (for the breadcrumb).
     *
     * @return array<int, array<string, mixed>>
     */
    public function trail(string $path): array
    {
        $search = function (array $nodes, array $above) use (&$search, $path): ?array {
            foreach ($nodes as $node) {
                if ($node['type'] === 'page' && $node['path'] === $path) {
                    return $above;
                }

                if ($node['type'] === 'folder') {
                    if (($node['index']['path'] ?? null) === $path) {
                        return $above;
                    }

                    $found = $search($node['children'], [...$above, $node]);

                    if ($found !== null) {
                        return $found;
                    }
                }
            }

            return null;
        };

        return $search($this->nodes, []) ?? [];
    }

    /**
     * The pages of the tree (or of a folder) in the order of the index.
     *
     * @param  array<int, array<string, mixed>>|null  $nodes
     * @return array<int, array<string, mixed>>
     */
    public function pages(?array $nodes = null): array
    {
        $pages = [];

        foreach ($nodes ?? $this->nodes as $node) {
            if ($node['type'] === 'page') {
                $pages[] = $node;
            } elseif ($node['type'] === 'folder') {
                if ($node['index'] !== null) {
                    $pages[] = $node['index'];
                }

                array_push($pages, ...$this->pages($node['children']));
            }
        }

        return $pages;
    }

    /**
     * Where a folder of the breadcrumb leads: its own page (index.md) or the first page inside it.
     *
     * @param  array<string, mixed>  $folder
     * @return array<string, mixed>|null
     */
    public function entry(array $folder): ?array
    {
        return $folder['index'] ?? ($this->pages($folder['children'])[0] ?? null);
    }

    /**
     * @return array{previous: ?array<string, mixed>, next: ?array<string, mixed>}
     */
    public function neighbours(string $path): array
    {
        $pages = $this->pages();
        $position = array_search($path, array_column($pages, 'path'), true);

        if ($position === false) {
            return ['previous' => null, 'next' => null];
        }

        return ['previous' => $pages[$position - 1] ?? null, 'next' => $pages[$position + 1] ?? null];
    }
}
