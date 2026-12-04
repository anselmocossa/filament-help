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

        // The page shows the title on its own: a first `# Title` of the body would repeat it.
        $first = $document->firstChild();

        if ($first instanceof Heading && $first->getLevel() === 1) {
            $first->detach();
        }

        foreach ($document->iterator() as $node) {
            if ($node instanceof Image) {
                $node->setUrl(self::rewrite($node->getUrl(), $path, $assetUrl));
            } elseif ($node instanceof Link) {
                $node->setUrl(self::rewriteLink($node->getUrl(), $path, $articleUrl));
            } elseif ($node instanceof Heading) {
                $text = trim(StringContainerHelper::getChildText($node));
                $id = self::identifier($text, $used);

                $node->data->set('attributes/id', $id);
                $toc[] = ['id' => $id, 'text' => $text, 'level' => $node->getLevel()];
            }
        }

        $html = (string) (new HtmlRenderer($environment))->renderDocument($document);

        return [
            'html' => new HtmlString(self::decorate($html)),
            'toc' => $toc,
        ];
    }

    /**
     * The markdown without its first `# Title` line, which the page shows on its own.
     */
    public static function withoutTitle(string $markdown): string
    {
        return preg_replace('/\A\s*#[ \t]+[^\n]*\n?/', '', $markdown, 1) ?? $markdown;
    }

    /**
     * The id of a heading, as `github-slugger` makes it (the TED Help centre uses it, so an anchor in a
     * shared .md file works in both): lowercase, letters, numbers, `_` and `-` only, spaces as hyphens,
     * repeated ones get -1, -2.
     *
     * @param  array<string, int>  $used
     */
    public static function identifier(string $text, array &$used): string
    {
        $base = str_replace(' ', '-', preg_replace('/[^\p{L}\p{M}\p{N}\p{Pc}\- ]/u', '', mb_strtolower($text)) ?? '');
        $slug = $base;

        while (array_key_exists($slug, $used)) {
            $used[$base] = ($used[$base] ?? 0) + 1;
            $slug = $base.'-'.$used[$base];
        }

        $used[$slug] = 0;

        return $slug;
    }

    /**
     * The pieces of the Help centre around the plain HTML: a link and a copy button on every heading,
     * tables in a scrolling box, code in a block with a copy button. Only tags the renderer made
     * (the text of the file is escaped), so there is no raw HTML here.
     */
    protected static function decorate(string $html): string
    {
        $link = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m11 6 1.5-1.5a5 5 0 0 1 8.415 3.51A5 5 0 0 1 19.5 11.5L18 13"/><path d="m13 18-1.5 1.5a5 5 0 0 1-8.415-3.51A5 5 0 0 1 4.5 12.5L6 11"/><path d="m9 15 6-6"/></svg>';
        $check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
        $clipboard = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>';

        $html = preg_replace_callback(
            '#<h([2-6]) id="([^"]*)">(.*?)</h\1>#su',
            fn (array $m): string => '<h'.$m[1].' id="'.$m[2].'" class="fi-help-heading"><a data-card href="#'.$m[2].'">'.$m[3].'</a>'
                .'<button type="button" class="fi-help-anchor" data-help-anchor aria-live="polite" title="'.e(__('filament-help::help.article.copy_anchor')).'">'
                .'<span data-help-icon="idle">'.$link.'</span><span data-help-icon="done" hidden>'.$check.'</span>'
                .'<span class="fi-help-sr">'.e(__('filament-help::help.article.copy_anchor')).'</span></button></h'.$m[1].'>',
            $html,
        ) ?? $html;

        $html = str_replace(['<table>', '</table>'], ['<div class="fi-help-table" tabindex="0"><table>', '</table></div>'], $html);

        return preg_replace_callback(
            '#<pre>(.*?)</pre>#su',
            fn (array $m): string => '<figure class="fi-help-code"><button type="button" class="fi-help-copy" data-help-copy aria-live="polite" title="'.e(__('filament-help::help.article.copy_code')).'">'
                .'<span data-help-icon="idle">'.$clipboard.'</span><span data-help-icon="done" hidden>'.$check.'</span>'
                .'<span class="fi-help-sr">'.e(__('filament-help::help.article.copy_code')).'</span></button>'
                .'<div class="fi-help-code-view" role="region" tabindex="0"><pre>'.$m[1].'</pre></div></figure>',
            $html,
        ) ?? $html;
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
