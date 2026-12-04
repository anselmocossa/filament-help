<?php

namespace Filament\Help\Support;

use Closure;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * Markdown to HTML with no raw HTML (it is stripped) and no unsafe links.
 * Relative images and links to other .md files are rewritten to the routes
 * of the plugin, and only for paths that stay inside the folder of the source.
 */
class Markdown
{
    /**
     * @param  Closure(string): ?string  $assetUrl  relative clean path of an image => its URL
     * @param  Closure(string): ?string  $articleUrl  relative clean path of a .md file => its URL
     * @return array{html: HtmlString, toc: array<int, array{id: string, text: string, level: int}>}
     */
    public static function render(string $markdown, string $path, Closure $assetUrl, Closure $articleUrl): array
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        $document = (new MarkdownParser($environment))->parse($markdown);
        $toc = [];
        $used = [];

        foreach ($document->iterator() as $node) {
            if ($node instanceof Image) {
                $node->setUrl(self::rewrite($node->getUrl(), $path, $assetUrl));
            } elseif ($node instanceof Link) {
                $node->setUrl(self::rewriteLink($node->getUrl(), $path, $articleUrl));
            } elseif ($node instanceof Heading && in_array($node->getLevel(), [2, 3], true)) {
                $text = trim(StringContainerHelper::getChildText($node));
                $id = Str::slug($text) ?: 'section';
                $base = $id;

                for ($i = 2; in_array($id, $used, true); $i++) {
                    $id = "{$base}-{$i}";
                }

                $used[] = $id;
                $node->data->set('attributes/id', $id);
                $toc[] = ['id' => $id, 'text' => $text, 'level' => $node->getLevel()];
            }
        }

        return [
            'html' => new HtmlString((string) (new HtmlRenderer($environment))->renderDocument($document)),
            'toc' => $toc,
        ];
    }

    protected static function rewrite(string $url, string $from, Closure $assetUrl): string
    {
        if (self::isExternal($url)) {
            return $url;
        }

        $resolved = SafePath::resolve($from, $url);

        // A path that leaves the folder gets no URL at all.
        return $resolved === null ? '' : ($assetUrl($resolved) ?? '');
    }

    protected static function rewriteLink(string $url, string $from, Closure $articleUrl): string
    {
        if (self::isExternal($url) || str_starts_with($url, '#')) {
            return $url;
        }

        $anchor = str_contains($url, '#') ? '#'.Str::after($url, '#') : '';
        $resolved = SafePath::resolve($from, $url);

        if ($resolved === null || ! str_ends_with(strtolower($resolved), '.md')) {
            return '';
        }

        $target = $articleUrl($resolved);

        return $target === null ? '' : $target.$anchor;
    }

    protected static function isExternal(string $url): bool
    {
        return (bool) preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $url);
    }
}
