<?php

namespace Filament\Help\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Help\FilamentHelpPlugin;
use Filament\Help\Support\Markdown;
use Illuminate\Http\Response;

/**
 * The text of a public article as markdown: the ".md file" and "Copy the text" of the Download menu.
 */
class MarkdownController
{
    public function __invoke(string $path): Response
    {
        /** @var FilamentHelpPlugin $plugin */
        $plugin = Filament::getCurrentPanel()->getPlugin(FilamentHelpPlugin::ID);
        $article = $plugin->getSource()->article($path);

        abort_if($article === null || ! $article->isPublic(), 404);

        return response('# '.$article->title."\n\n".trim(Markdown::withoutTitle($article->body))."\n", 200, ['Content-Type' => 'text/markdown; charset=utf-8']);
    }
}
